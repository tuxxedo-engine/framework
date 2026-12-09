<?php

/**
 * Tuxxedo Engine
 *
 * This file is part of the Tuxxedo Engine framework and is licensed under
 * the MIT license.
 *
 * Copyright (C) 2026 Kalle Sommer Nielsen <kalle@php.net>
 */

declare(strict_types=1);

namespace Tuxxedo\Model\MetaData\Adapter;

use Tuxxedo\Model\Attribute\Aggregate\RelationAggregate;
use Tuxxedo\Model\Attribute\ColumnInterface;
use Tuxxedo\Model\Attribute\CompositeKey;
use Tuxxedo\Model\Attribute\Filter;
use Tuxxedo\Model\Attribute\Identifier;
use Tuxxedo\Model\Attribute\Index;
use Tuxxedo\Model\Attribute\OnConnection;
use Tuxxedo\Model\Attribute\Relation\BelongsTo;
use Tuxxedo\Model\Attribute\Relation\BelongsToMany;
use Tuxxedo\Model\Attribute\Relation\HasMany;
use Tuxxedo\Model\Attribute\Relation\HasManyThrough;
use Tuxxedo\Model\Attribute\Relation\HasOne;
use Tuxxedo\Model\Attribute\Relation\HasOneThrough;
use Tuxxedo\Model\Attribute\Relation\InversePolymorphicRelationInterface;
use Tuxxedo\Model\Attribute\Relation\MorphMany;
use Tuxxedo\Model\Attribute\Relation\MorphOne;
use Tuxxedo\Model\Attribute\Relation\MorphTo;
use Tuxxedo\Model\Attribute\Relation\MorphToMany;
use Tuxxedo\Model\Attribute\Relation\PolymorphicRelationInterface;
use Tuxxedo\Model\Attribute\Relation\RelationAttributeInterface;
use Tuxxedo\Model\Attribute\Relation\RelationInterface;
use Tuxxedo\Model\Attribute\Relation\RelationKeyNormalizer;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Model\Attribute\Unique;
use Tuxxedo\Model\Behavior\BeforeDeleteBehaviorInterface;
use Tuxxedo\Model\Behavior\BehaviorInterface;
use Tuxxedo\Model\Behavior\SoftDeleteBehaviorInterface;
use Tuxxedo\Model\CascadeAction;
use Tuxxedo\Model\Filter\FilterInterface;
use Tuxxedo\Model\Hydrator\Coercer\CoercerInterface;
use Tuxxedo\Model\MetaData\ModelColumn;
use Tuxxedo\Model\MetaData\ModelColumnInterface;
use Tuxxedo\Model\MetaData\ModelCompositeKey;
use Tuxxedo\Model\MetaData\ModelCompositeKeyInterface;
use Tuxxedo\Model\MetaData\ModelFilter;
use Tuxxedo\Model\MetaData\ModelFilterInterface;
use Tuxxedo\Model\MetaData\ModelIdentifier;
use Tuxxedo\Model\MetaData\ModelIdentifierInterface;
use Tuxxedo\Model\MetaData\ModelMetaData;
use Tuxxedo\Model\MetaData\ModelMetaDataInterface;
use Tuxxedo\Model\MetaData\ModelPrimaryKey;
use Tuxxedo\Model\MetaData\ModelPrimaryKeyInterface;
use Tuxxedo\Model\MetaData\ModelRelation;
use Tuxxedo\Model\MetaData\ModelRelationAggregate;
use Tuxxedo\Model\MetaData\ModelRelationAggregateInterface;
use Tuxxedo\Model\MetaData\ModelRelationInterface;
use Tuxxedo\Model\MetaData\MorphToRelationMetaData;
use Tuxxedo\Model\MetaData\MorphToRelationMetaDataInterface;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Model\Relation;
use Tuxxedo\Model\RelationSubqueryInterface;
use Tuxxedo\Reflection\ClassReflector;
use Tuxxedo\Reflection\PropertyReflectorInterface;
use Tuxxedo\Text\KeyCase;

class ReflectionMetaDataAdapter implements MetaDataAdapterInterface
{
    /**
     * @param class-string $model
     *
     * @throws ModelException
     */
    public function getModel(
        string $model,
    ): ModelMetaDataInterface {
        try {
            $class = new ClassReflector(
                reflector: new \ReflectionClass($model),
            );

            if (
                $class->reflector->isAbstract() ||
                $class->reflector->isTrait() ||
                $class->reflector->isInterface() ||
                $class->reflector->isEnum()
            ) {
                throw new \ReflectionException();
            }
        } catch (\ReflectionException) {
            throw ModelException::fromInvalidModelClass(
                modelClass: $model,
            );
        }

        $primaryKey = null;
        $identifiers = [];
        $columns = $this->getColumns($class, $primaryKey, $identifiers);
        $compositeKey = $this->getCompositeKey($class, $columns);

        if ($compositeKey !== null) {
            foreach ($compositeKey->properties as $compositeKeyProperty) {
                $found = false;

                foreach ($columns as $column) {
                    if ($column->property === $compositeKeyProperty) {
                        $found = true;

                        break;
                    }
                }

                if (!$found) {
                    throw ModelException::fromCompositeKeyReferencesUnknownColumn(
                        modelClass: $class->name,
                        column: $compositeKeyProperty,
                    );
                }
            }
        }

        if ($primaryKey !== null && $compositeKey !== null) {
            throw ModelException::fromContradictoryPrimaryKey(
                modelClass: $class->name,
                property: $primaryKey->property,
            );
        }

        $readonly = $class->reflector->isReadOnly() || \array_any(
            $columns,
            static fn (ModelColumnInterface $column): bool => $column->readonly,
        );

        $behaviors = $this->buildBehaviors($model, $columns);

        $morphToRelations = [];
        $relations = $this->getRelations(
            class: $class,
            columns: $columns,
            sourcePrimaryKey: $primaryKey,
            sourceCompositeKey: $compositeKey,
            morphToRelations: $morphToRelations,
        );

        $aggregates = $this->getAggregates(
            class: $class,
            relations: $relations,
            morphToRelations: $morphToRelations,
        );

        return new ModelMetaData(
            model: $model,
            table: $this->getTable($class),
            key: $primaryKey ?? $compositeKey,
            columns: $columns,
            identifiers: $identifiers,
            readonly: $readonly,
            relations: $relations,
            morphToRelations: $morphToRelations,
            aggregates: $aggregates,
            behaviors: $behaviors,
            uniques: $this->getUniques($class),
            indexes: $this->getIndexes($class),
            connection: $this->getConnection($class),
            filters: $this->getFilters($class),
        );
    }

    private function getConnection(
        ClassReflector $class,
    ): ?string {
        if (!$class->hasAttribute(OnConnection::class)) {
            return null;
        }

        return $class->getAttribute(OnConnection::class)->name;
    }

    /**
     * @param class-string $modelClass
     * @param non-empty-array<ModelColumnInterface> $columns
     * @return array<string, class-string<BehaviorInterface>>
     *
     * @throws ModelException
     */
    private function buildBehaviors(
        string $modelClass,
        array $columns,
    ): array {
        $behaviors = [];
        $softDeleteProperties = [];

        foreach ($columns as $column) {
            $behaviorClass = $column->attribute->behavior;

            if ($behaviorClass === null) {
                continue;
            }

            $behaviors[$column->property] = $behaviorClass;

            if (\is_a($behaviorClass, SoftDeleteBehaviorInterface::class, true)) {
                $softDeleteProperties[] = $column->property;
            }
        }

        if (\sizeof($softDeleteProperties) > 1) {
            throw ModelException::fromMultipleSoftDeleteColumns(
                modelClass: $modelClass,
                properties: $softDeleteProperties,
            );
        }

        return $behaviors;
    }

    /**
     * @param non-empty-array<ModelColumnInterface> $columns
     * @param list<MorphToRelationMetaDataInterface> $morphToRelations
     * @return ModelRelationInterface[]
     *
     * @throws ModelException
     */
    private function getRelations(
        ClassReflector $class,
        array $columns,
        ?ModelPrimaryKeyInterface $sourcePrimaryKey,
        ?ModelCompositeKeyInterface $sourceCompositeKey,
        array &$morphToRelations,
    ): array {
        $relations = [];
        $sourceColumnNames = \array_map(
            static fn (ModelColumnInterface $column): string => $column->column,
            $columns,
        );

        $parentHasSoftDelete = \array_any(
            $columns,
            static fn (ModelColumnInterface $column): bool => $column->attribute->behavior !== null &&
                \is_a($column->attribute->behavior, SoftDeleteBehaviorInterface::class, true),
        );

        foreach ($class->properties() as $property) {
            $columnAttributes = \iterator_to_array($property->getAttributes(ColumnInterface::class));

            if (\sizeof($columnAttributes) !== 0) {
                continue;
            }

            $relationAttributes = \iterator_to_array($property->getAttributes(RelationAttributeInterface::class));
            $relationAttributesCount = \sizeof($relationAttributes);

            if ($relationAttributesCount === 0) {
                continue;
            }

            if ($relationAttributesCount > 1) {
                throw ModelException::fromPropertyMayOnlyHaveOneRelation(
                    modelClass: $class->name,
                    property: $property->name,
                );
            }

            $attribute = $relationAttributes[0];

            if ($attribute instanceof PolymorphicRelationInterface) {
                $this->processPolymorphicRelation(
                    class: $class,
                    property: $property,
                    attribute: $attribute,
                    sourceColumnNames: $sourceColumnNames,
                    sourcePrimaryKey: $sourcePrimaryKey,
                    sourceCompositeKey: $sourceCompositeKey,
                    relations: $relations,
                    morphToRelations: $morphToRelations,
                );

                continue;
            }

            /** @var RelationInterface $attribute */
            $relatedClass = $attribute->related;

            try {
                $relatedReflection = new \ReflectionClass($relatedClass);

                if (
                    $relatedReflection->isAbstract() ||
                    $relatedReflection->isTrait() ||
                    $relatedReflection->isInterface() ||
                    $relatedReflection->isEnum()
                ) {
                    throw new \ReflectionException();
                }
            } catch (\ReflectionException) {
                throw ModelException::fromInvalidRelatedClass(
                    modelClass: $class->name,
                    property: $property->name,
                    relatedClass: $relatedClass,
                );
            }

            if (\sizeof($relatedReflection->getAttributes(Table::class)) === 0) {
                throw ModelException::fromRelatedClassNotAModel(
                    modelClass: $class->name,
                    property: $property->name,
                    relatedClass: $relatedClass,
                );
            }

            $targetColumnNames = $this->getColumnNamesFromReflection($relatedReflection);

            if (\sizeof($targetColumnNames) === 0) {
                throw ModelException::fromHasNoColumns(
                    modelClass: $relatedClass,
                );
            }

            $pivotSourceColumns = null;
            $pivotTargetColumns = null;
            $secondLocalKeyColumns = null;
            $secondKeyColumns = null;

            if ($attribute instanceof HasOneThrough || $attribute instanceof HasManyThrough) {
                $throughClass = $attribute->through;

                try {
                    $throughReflection = new \ReflectionClass($throughClass);

                    if (
                        $throughReflection->isAbstract() ||
                        $throughReflection->isTrait() ||
                        $throughReflection->isInterface() ||
                        $throughReflection->isEnum()
                    ) {
                        throw new \ReflectionException();
                    }
                } catch (\ReflectionException) {
                    throw ModelException::fromInvalidThroughClass(
                        modelClass: $class->name,
                        property: $property->name,
                        throughClass: $throughClass,
                    );
                }

                if (\sizeof($throughReflection->getAttributes(Table::class)) === 0) {
                    throw ModelException::fromThroughClassNotAModel(
                        modelClass: $class->name,
                        property: $property->name,
                        throughClass: $throughClass,
                    );
                }

                $throughColumnNames = $this->getColumnNamesFromReflection($throughReflection);

                if (\sizeof($throughColumnNames) === 0) {
                    throw ModelException::fromHasNoColumns(
                        modelClass: $throughClass,
                    );
                }

                $normalized = $this->validateThroughRelationKeys(
                    modelClass: $class->name,
                    property: $property->name,
                    attribute: $attribute,
                    relatedClass: $relatedClass,
                    throughReflection: $throughReflection,
                    sourceColumnNames: $sourceColumnNames,
                    targetColumnNames: $targetColumnNames,
                    throughColumnNames: $throughColumnNames,
                    sourcePrimaryKey: $sourcePrimaryKey,
                    sourceCompositeKey: $sourceCompositeKey,
                );

                $foreignKeyColumns = $normalized[0];
                $referencedKeyColumns = $normalized[1];
                $secondLocalKeyColumns = $normalized[2];
                $secondKeyColumns = $normalized[3];
            } else {
                $normalized = $this->validateRelationKeys(
                    modelClass: $class->name,
                    property: $property->name,
                    attribute: $attribute,
                    relatedClass: $relatedClass,
                    relatedReflection: $relatedReflection,
                    sourceColumnNames: $sourceColumnNames,
                    targetColumnNames: $targetColumnNames,
                    sourcePrimaryKey: $sourcePrimaryKey,
                    sourceCompositeKey: $sourceCompositeKey,
                );

                $foreignKeyColumns = $normalized[0];
                $referencedKeyColumns = $normalized[1];
                $pivotSourceColumns = $normalized[2];
                $pivotTargetColumns = $normalized[3];
            }

            $this->validateCascadeConfiguration(
                modelClass: $class->name,
                property: $property->name,
                attribute: $attribute,
                relatedClass: $relatedClass,
                relatedReflection: $relatedReflection,
                parentHasSoftDelete: $parentHasSoftDelete,
            );

            $this->validateRelationPropertyType(
                modelClass: $class->name,
                property: $property,
                attribute: $attribute,
            );

            $relations[] = new ModelRelation(
                property: $property->name,
                relatedClass: $relatedClass,
                nullable: $property->isNullable(),
                attribute: $attribute,
                foreignKeyColumns: $foreignKeyColumns,
                referencedKeyColumns: $referencedKeyColumns,
                pivotSourceColumns: $pivotSourceColumns,
                pivotTargetColumns: $pivotTargetColumns,
                pivotTable: $this->pivotTable(
                    modelClass: $class->name,
                    property: $property->name,
                    attribute: $attribute,
                ),
                secondLocalKeyColumns: $secondLocalKeyColumns,
                secondKeyColumns: $secondKeyColumns,
            );
        }

        return $relations;
    }

    /**
     * @param string[] $sourceColumnNames
     * @param list<ModelRelationInterface> $relations
     * @param list<MorphToRelationMetaDataInterface> $morphToRelations
     *
     * @throws ModelException
     */
    private function processPolymorphicRelation(
        ClassReflector $class,
        PropertyReflectorInterface $property,
        PolymorphicRelationInterface $attribute,
        array $sourceColumnNames,
        ?ModelPrimaryKeyInterface $sourcePrimaryKey,
        ?ModelCompositeKeyInterface $sourceCompositeKey,
        array &$relations,
        array &$morphToRelations,
    ): void {
        $this->validatePolymorphicCascadeConfiguration(
            modelClass: $class->name,
            property: $property->name,
            attribute: $attribute,
        );

        if ($attribute instanceof MorphTo) {
            $idColumns = $this->validateMorphToRelation(
                modelClass: $class->name,
                property: $property->name,
                attribute: $attribute,
                sourceColumnNames: $sourceColumnNames,
            );

            $this->validateMorphToPropertyType(
                modelClass: $class->name,
                property: $property,
            );

            $morphToRelations[] = new MorphToRelationMetaData(
                property: $property->name,
                nullable: $property->isNullable(),
                attribute: $attribute,
                typeColumn: $attribute->typeColumn,
                idColumn: $idColumns[0],
                idColumns: $idColumns,
                typeMap: $attribute->typeMap,
            );

            return;
        }

        if (!$attribute instanceof InversePolymorphicRelationInterface) {
            // @codeCoverageIgnoreStart
            throw ModelException::fromUnsupportedRelationType(
                modelClass: $class->name,
                property: $property->name,
                relationClass: $attribute::class,
            );
            // @codeCoverageIgnoreEnd
        }

        $relatedClass = $attribute->related;

        try {
            $relatedReflection = new \ReflectionClass($relatedClass);

            if (
                $relatedReflection->isAbstract() ||
                $relatedReflection->isTrait() ||
                $relatedReflection->isInterface() ||
                $relatedReflection->isEnum()
            ) {
                throw new \ReflectionException();
            }
        } catch (\ReflectionException) {
            throw ModelException::fromInvalidRelatedClass(
                modelClass: $class->name,
                property: $property->name,
                relatedClass: $relatedClass,
            );
        }

        if (\sizeof($relatedReflection->getAttributes(Table::class)) === 0) {
            throw ModelException::fromRelatedClassNotAModel(
                modelClass: $class->name,
                property: $property->name,
                relatedClass: $relatedClass,
            );
        }

        $targetColumnNames = $this->getColumnNamesFromReflection($relatedReflection);

        if (\sizeof($targetColumnNames) === 0) {
            throw ModelException::fromHasNoColumns(
                modelClass: $relatedClass,
            );
        }

        $normalized = $this->validateInverseMorphRelation(
            modelClass: $class->name,
            property: $property->name,
            attribute: $attribute,
            relatedClass: $relatedClass,
            relatedReflection: $relatedReflection,
            sourceColumnNames: $sourceColumnNames,
            targetColumnNames: $targetColumnNames,
            sourcePrimaryKey: $sourcePrimaryKey,
            sourceCompositeKey: $sourceCompositeKey,
        );

        $this->validateInverseMorphPropertyType(
            modelClass: $class->name,
            property: $property,
            attribute: $attribute,
        );

        $foreignKeyColumns = $normalized[0];
        $referencedKeyColumns = $normalized[1];
        $pivotSourceColumns = $normalized[2];
        $pivotTargetColumns = $normalized[3];

        $relations[] = new ModelRelation(
            property: $property->name,
            relatedClass: $relatedClass,
            nullable: $property->isNullable(),
            attribute: $attribute,
            typeColumn: $attribute->typeColumn,
            idColumn: $foreignKeyColumns[0]
                ?? $pivotSourceColumns[0]
                ?? throw ModelException::fromRelationNotFoundOnModel(
                    modelClass: $class->name,
                    property: $property->name,
                ),
            typeMap: $attribute->typeMap,
            foreignKeyColumns: $foreignKeyColumns,
            referencedKeyColumns: $referencedKeyColumns,
            pivotSourceColumns: $pivotSourceColumns,
            pivotTargetColumns: $pivotTargetColumns,
            pivotTable: $this->pivotTable(
                modelClass: $class->name,
                property: $property->name,
                attribute: $attribute,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param string[] $sourceColumnNames
     * @return non-empty-list<string>
     *
     * @throws ModelException
     */
    private function validateMorphToRelation(
        string $modelClass,
        string $property,
        MorphTo $attribute,
        array $sourceColumnNames,
    ): array {
        if (!\in_array($attribute->typeColumn, $sourceColumnNames, true)) {
            throw ModelException::fromRelationKeyReferencesUnknownColumn(
                modelClass: $modelClass,
                property: $property,
                keyKind: 'typeColumn',
                keyValue: $attribute->typeColumn,
                referencedClass: $modelClass,
            );
        }

        $idColumns = RelationKeyNormalizer::toColumns($attribute->idColumn);

        foreach ($idColumns as $idColumn) {
            if (!\in_array($idColumn, $sourceColumnNames, true)) {
                throw ModelException::fromRelationKeyReferencesUnknownColumn(
                    modelClass: $modelClass,
                    property: $property,
                    keyKind: 'idColumn',
                    keyValue: $idColumn,
                    referencedClass: $modelClass,
                );
            }
        }

        if ($attribute->typeMap === null) {
            return $idColumns;
        }

        $expectedArity = \sizeof($idColumns);

        foreach ($attribute->typeMap as $alias => $mappedClass) {
            try {
                $mappedReflection = new \ReflectionClass($mappedClass);

                if (
                    $mappedReflection->isAbstract() ||
                    $mappedReflection->isTrait() ||
                    $mappedReflection->isInterface() ||
                    $mappedReflection->isEnum()
                ) {
                    throw new \ReflectionException();
                }
            } catch (\ReflectionException) {
                throw ModelException::fromMorphTypeMapEntryInvalid(
                    modelClass: $modelClass,
                    property: $property,
                    alias: $alias,
                    mappedClass: $mappedClass,
                );
            }

            if (\sizeof($mappedReflection->getAttributes(Table::class)) === 0) {
                throw ModelException::fromMorphTypeMapEntryNotAModel(
                    modelClass: $modelClass,
                    property: $property,
                    alias: $alias,
                    mappedClass: $mappedClass,
                );
            }

            $mappedPkColumns = $this->resolveTargetKeyColumnsFromReflection($mappedReflection);

            if ($mappedPkColumns === null) {
                // @codeCoverageIgnoreStart
                throw ModelException::fromRelationRequiresPrimaryKey(
                    modelClass: $modelClass,
                    property: $property,
                    side: 'target',
                );
                // @codeCoverageIgnoreEnd
            }

            if (\sizeof($mappedPkColumns) !== $expectedArity) {
                // @codeCoverageIgnoreStart
                throw ModelException::fromRelationForeignKeyArityMismatch(
                    modelClass: $modelClass,
                    property: $property,
                    keyKind: 'idColumn',
                    expected: \sizeof($mappedPkColumns),
                    actual: $expectedArity,
                );
                // @codeCoverageIgnoreEnd
            }
        }

        return $idColumns;
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     * @param \ReflectionClass<object> $relatedReflection
     * @param string[] $sourceColumnNames
     * @param string[] $targetColumnNames
     * @return array{0: non-empty-list<string>|null, 1: non-empty-list<string>|null, 2: non-empty-list<string>|null, 3: non-empty-list<string>|null}
     *
     * @throws ModelException
     */
    private function validateInverseMorphRelation(
        string $modelClass,
        string $property,
        InversePolymorphicRelationInterface $attribute,
        string $relatedClass,
        \ReflectionClass $relatedReflection,
        array $sourceColumnNames,
        array $targetColumnNames,
        ?ModelPrimaryKeyInterface $sourcePrimaryKey,
        ?ModelCompositeKeyInterface $sourceCompositeKey,
    ): array {
        $foreignKeyColumns = null;
        $referencedKeyColumns = null;
        $pivotSourceColumns = null;
        $pivotTargetColumns = null;

        if ($attribute instanceof MorphOne || $attribute instanceof MorphMany) {
            $sourceKeyColumns = $this->resolveSourceKeyColumns($sourcePrimaryKey, $sourceCompositeKey);

            if ($sourceKeyColumns === null) {
                throw ModelException::fromRelationRequiresPrimaryKey(
                    modelClass: $modelClass,
                    property: $property,
                    side: 'source',
                );
            }

            $foreignKeyColumns = RelationKeyNormalizer::toParentOrderedColumns(
                value: $attribute->idColumn,
                parentPkColumns: $sourceKeyColumns,
                modelClass: $modelClass,
                property: $property,
                keyKind: 'idColumn',
            );

            $referencedKeyColumns = RelationKeyNormalizer::toParentOrderedColumnsOrNull(
                value: $attribute->localKey,
                parentPkColumns: $sourceKeyColumns,
                modelClass: $modelClass,
                property: $property,
                keyKind: 'localKey',
            ) ?? $sourceKeyColumns;

            if (!\in_array($attribute->typeColumn, $targetColumnNames, true)) {
                throw ModelException::fromRelationKeyReferencesUnknownColumn(
                    modelClass: $modelClass,
                    property: $property,
                    keyKind: 'typeColumn',
                    keyValue: $attribute->typeColumn,
                    referencedClass: $relatedClass,
                );
            }

            foreach ($foreignKeyColumns as $column) {
                if (!\in_array($column, $targetColumnNames, true)) {
                    throw ModelException::fromRelationKeyReferencesUnknownColumn(
                        modelClass: $modelClass,
                        property: $property,
                        keyKind: 'idColumn',
                        keyValue: $column,
                        referencedClass: $relatedClass,
                    );
                }
            }

            foreach ($referencedKeyColumns as $column) {
                if (!\in_array($column, $sourceColumnNames, true)) {
                    throw ModelException::fromRelationKeyReferencesUnknownColumn(
                        modelClass: $modelClass,
                        property: $property,
                        keyKind: 'localKey',
                        keyValue: $column,
                        referencedClass: $modelClass,
                    );
                }
            }
        }

        if ($attribute instanceof MorphToMany) {
            $sourceKeyColumns = $this->resolveSourceKeyColumns($sourcePrimaryKey, $sourceCompositeKey);

            if ($sourceKeyColumns === null) {
                throw ModelException::fromRelationRequiresPrimaryKey(
                    modelClass: $modelClass,
                    property: $property,
                    side: 'source',
                );
            }

            $targetKeyColumns = $this->resolveTargetKeyColumnsFromReflection($relatedReflection);

            if ($targetKeyColumns === null) {
                // @codeCoverageIgnoreStart
                throw ModelException::fromRelationRequiresPrimaryKey(
                    modelClass: $modelClass,
                    property: $property,
                    side: 'target',
                );
                // @codeCoverageIgnoreEnd
            }

            $pivotSourceColumns = RelationKeyNormalizer::toParentOrderedColumns(
                value: $attribute->idColumn,
                parentPkColumns: $sourceKeyColumns,
                modelClass: $modelClass,
                property: $property,
                keyKind: 'idColumn',
            );

            $pivotTargetColumns = RelationKeyNormalizer::toParentOrderedColumns(
                value: $attribute->foreignKey,
                parentPkColumns: $targetKeyColumns,
                modelClass: $modelClass,
                property: $property,
                keyKind: 'foreignKey',
            );

            $this->validatePivotClass(
                modelClass: $modelClass,
                property: $property,
                pivotClass: $attribute->pivot,
                table: $attribute->table,
                keyColumns: [
                    'typeColumn' => [
                        $attribute->typeColumn,
                    ],
                    'idColumn' => $pivotSourceColumns,
                    'foreignKey' => $pivotTargetColumns,
                ],
            );
        }

        if ($attribute->typeMap !== null) {
            foreach ($attribute->typeMap as $alias => $mappedClass) {
                try {
                    $mappedReflection = new \ReflectionClass($mappedClass);

                    if (
                        $mappedReflection->isAbstract() ||
                        $mappedReflection->isTrait() ||
                        $mappedReflection->isInterface() ||
                        $mappedReflection->isEnum()
                    ) {
                        throw new \ReflectionException();
                    }
                } catch (\ReflectionException) {
                    throw ModelException::fromMorphTypeMapEntryInvalid(
                        modelClass: $modelClass,
                        property: $property,
                        alias: $alias,
                        mappedClass: $mappedClass,
                    );
                }

                if (\sizeof($mappedReflection->getAttributes(Table::class)) === 0) {
                    throw ModelException::fromMorphTypeMapEntryNotAModel(
                        modelClass: $modelClass,
                        property: $property,
                        alias: $alias,
                        mappedClass: $mappedClass,
                    );
                }
            }
        }

        return [
            $foreignKeyColumns,
            $referencedKeyColumns,
            $pivotSourceColumns,
            $pivotTargetColumns,
        ];
    }

    /**
     * @param class-string $modelClass
     *
     * @throws ModelException
     */
    private function validatePolymorphicCascadeConfiguration(
        string $modelClass,
        string $property,
        PolymorphicRelationInterface $attribute,
    ): void {
        $relationType = match (true) {
            $attribute instanceof MorphTo => 'MorphTo',
            $attribute instanceof MorphOne => 'MorphOne',
            $attribute instanceof MorphMany => 'MorphMany',
            $attribute instanceof MorphToMany => 'MorphToMany',
            // @codeCoverageIgnoreStart
            default => throw ModelException::fromUnsupportedRelationType(
                modelClass: $modelClass,
                property: $property,
                relationClass: $attribute::class,
            ),
            // @codeCoverageIgnoreEnd
        };

        if (
            $attribute->onSave === CascadeAction::RESTRICT ||
            $attribute->onSave === CascadeAction::SET_NULL
        ) {
            throw ModelException::fromInvalidCascadeConfiguration(
                modelClass: $modelClass,
                property: $property,
                relationType: $relationType,
                side: 'onSave',
                action: $attribute->onSave,
            );
        }

        if (
            ($attribute instanceof MorphTo || $attribute instanceof MorphToMany) &&
            ($attribute->onDelete === CascadeAction::RESTRICT || $attribute->onDelete === CascadeAction::SET_NULL)
        ) {
            throw ModelException::fromInvalidCascadeConfiguration(
                modelClass: $modelClass,
                property: $property,
                relationType: $relationType,
                side: 'onDelete',
                action: $attribute->onDelete,
            );
        }
    }

    /**
     * @param class-string $modelClass
     *
     * @throws ModelException
     */
    private function validateMorphToPropertyType(
        string $modelClass,
        PropertyReflectorInterface $property,
    ): void {
        $builtin = $property->getBuiltinType();

        if ($builtin === 'object') {
            return;
        }

        $declaredType = $property->getDefaultType();

        if ($declaredType === null) {
            throw ModelException::fromMorphToPropertyMustBeObject(
                modelClass: $modelClass,
                property: $property->name,
                declaredType: $builtin ?? 'mixed',
            );
        }

        throw ModelException::fromMorphToPropertyMustBeObject(
            modelClass: $modelClass,
            property: $property->name,
            declaredType: $declaredType,
        );
    }

    /**
     * @param class-string $modelClass
     *
     * @throws ModelException
     */
    private function validateInverseMorphPropertyType(
        string $modelClass,
        PropertyReflectorInterface $property,
        InversePolymorphicRelationInterface $attribute,
    ): void {
        $declaredType = $property->getDefaultType();

        if ($declaredType === null) {
            // @codeCoverageIgnoreStart
            throw ModelException::fromRelationPropertyTypeUnsupported(
                modelClass: $modelClass,
                property: $property->name,
            );
            // @codeCoverageIgnoreEnd
        }

        $expectedType = $attribute instanceof MorphMany || $attribute instanceof MorphToMany
            ? Relation::class
            : $attribute->related;

        if (!\is_a($expectedType, $declaredType, true)) {
            throw ModelException::fromRelationPropertyTypeMismatch(
                modelClass: $modelClass,
                property: $property->name,
                declaredType: $declaredType,
                expectedType: $expectedType,
            );
        }
    }

    /**
     * @param \ReflectionClass<object> $reflection
     * @return string[]
     */
    private function getColumnNamesFromReflection(
        \ReflectionClass $reflection,
    ): array {
        $names = [];
        $columnCase = $this->getColumnCase($reflection);

        foreach ($reflection->getProperties() as $property) {
            $columnAttributes = $property->getAttributes(ColumnInterface::class, \ReflectionAttribute::IS_INSTANCEOF);

            if (\sizeof($columnAttributes) === 0) {
                continue;
            }

            $columnAttribute = $columnAttributes[0]->newInstance();
            $names[] = self::resolveColumnName(
                name: $columnAttribute->name,
                property: $property->getName(),
                columnCase: $columnCase,
            );
        }

        return $names;
    }

    /**
     * @param class-string $modelClass
     *
     * @throws ModelException
     */
    private function validateColumnCoercer(
        string $modelClass,
        string $property,
        ColumnInterface $attribute,
    ): void {
        if ($attribute->coercer === null) {
            return;
        }

        if (
            !\class_exists($attribute->coercer) ||
            !\is_a($attribute->coercer, CoercerInterface::class, true)
        ) {
            // @codeCoverageIgnoreStart
            throw ModelException::fromInvalidCoercerClass(
                modelClass: $modelClass,
                property: $property,
                coercerClass: $attribute->coercer,
            );
            // @codeCoverageIgnoreEnd
        }
    }

    /**
     * @param class-string $modelClass
     *
     * @throws ModelException
     */
    private function validateColumnBehavior(
        string $modelClass,
        string $property,
        ColumnInterface $attribute,
    ): void {
        if ($attribute->behavior === null) {
            return;
        }

        if (
            !\class_exists($attribute->behavior) ||
            !\is_a($attribute->behavior, BehaviorInterface::class, true)
        ) {
            // @codeCoverageIgnoreStart
            throw ModelException::fromInvalidBehaviorClass(
                modelClass: $modelClass,
                property: $property,
                behaviorClass: $attribute->behavior,
            );
            // @codeCoverageIgnoreEnd
        }
    }

    /**
     * @param \ReflectionClass<object> $reflection
     */
    private function isColumnNullableInReflection(
        \ReflectionClass $reflection,
        string $columnName,
    ): bool {
        $columnCase = $this->getColumnCase($reflection);

        foreach ($reflection->getProperties() as $property) {
            $columnAttributes = $property->getAttributes(ColumnInterface::class, \ReflectionAttribute::IS_INSTANCEOF);

            if (\sizeof($columnAttributes) === 0) {
                continue;
            }

            $columnAttribute = $columnAttributes[0]->newInstance();
            $name = self::resolveColumnName(
                name: $columnAttribute->name,
                property: $property->getName(),
                columnCase: $columnCase,
            );

            if ($name !== $columnName) {
                continue;
            }

            return $property->getType()?->allowsNull() ?? false;
        }

        return false; // @codeCoverageIgnore
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     * @param \ReflectionClass<object> $relatedReflection
     *
     * @throws ModelException
     */
    private function validateCascadeConfiguration(
        string $modelClass,
        string $property,
        RelationInterface $attribute,
        string $relatedClass,
        \ReflectionClass $relatedReflection,
        bool $parentHasSoftDelete,
    ): void {
        $relationType = match (true) {
            $attribute instanceof HasOne => 'HasOne',
            $attribute instanceof HasMany => 'HasMany',
            $attribute instanceof BelongsTo => 'BelongsTo',
            $attribute instanceof BelongsToMany => 'BelongsToMany',
            $attribute instanceof HasOneThrough => 'HasOneThrough',
            $attribute instanceof HasManyThrough => 'HasManyThrough',
            // @codeCoverageIgnoreStart
            default => throw ModelException::fromUnsupportedRelationType(
                modelClass: $modelClass,
                property: $property,
                relationClass: $attribute::class,
            ),
            // @codeCoverageIgnoreEnd
        };

        if (
            $attribute->onSave === CascadeAction::RESTRICT ||
            $attribute->onSave === CascadeAction::SET_NULL
        ) {
            throw ModelException::fromInvalidCascadeConfiguration(
                modelClass: $modelClass,
                property: $property,
                relationType: $relationType,
                side: 'onSave',
                action: $attribute->onSave,
            );
        }

        if (
            ($attribute instanceof BelongsTo || $attribute instanceof BelongsToMany) &&
            ($attribute->onDelete === CascadeAction::RESTRICT || $attribute->onDelete === CascadeAction::SET_NULL)
        ) {
            throw ModelException::fromInvalidCascadeConfiguration(
                modelClass: $modelClass,
                property: $property,
                relationType: $relationType,
                side: 'onDelete',
                action: $attribute->onDelete,
            );
        }

        if (
            ($attribute instanceof HasOne || $attribute instanceof HasMany) &&
            $attribute->onDelete === CascadeAction::SET_NULL
        ) {
            foreach (RelationKeyNormalizer::toColumns($attribute->foreignKey) as $cascadeForeignKey) {
                if (!$this->isColumnNullableInReflection($relatedReflection, $cascadeForeignKey)) {
                    throw ModelException::fromSetNullRequiresNullableColumn(
                        modelClass: $modelClass,
                        property: $property,
                        relatedClass: $relatedClass,
                        foreignKey: $cascadeForeignKey,
                    );
                }
            }
        }

        if ($attribute instanceof HasMany && $attribute->bulkDelete) {
            $this->validateBulkDeleteCompatibility(
                modelClass: $modelClass,
                property: $property,
                attribute: $attribute,
                relatedClass: $relatedClass,
                relatedReflection: $relatedReflection,
            );
        }

        if (
            ($attribute instanceof HasOne || $attribute instanceof HasMany || $attribute instanceof BelongsTo) &&
            $attribute->onDelete === CascadeAction::CASCADE
        ) {
            $childHasSoftDelete = $this->hasSoftDeleteBehaviorInReflection($relatedReflection);

            if ($parentHasSoftDelete !== $childHasSoftDelete) {
                throw ModelException::fromSoftDeleteCascadeMismatch(
                    modelClass: $modelClass,
                    property: $property,
                    relatedClass: $relatedClass,
                    parentHasSoftDelete: $parentHasSoftDelete,
                    childHasSoftDelete: $childHasSoftDelete,
                );
            }
        }
    }

    /**
     * @param \ReflectionClass<object> $reflection
     */
    private function hasSoftDeleteBehaviorInReflection(
        \ReflectionClass $reflection,
    ): bool {
        foreach ($reflection->getProperties() as $property) {
            $columnAttributes = $property->getAttributes(ColumnInterface::class, \ReflectionAttribute::IS_INSTANCEOF);

            if (\sizeof($columnAttributes) === 0) {
                continue;
            }

            $columnAttribute = $columnAttributes[0]->newInstance();
            $behaviorClass = $columnAttribute->behavior;

            if ($behaviorClass === null) {
                continue;
            }

            if (\is_a($behaviorClass, SoftDeleteBehaviorInterface::class, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     * @param \ReflectionClass<object> $relatedReflection
     *
     * @throws ModelException
     */
    private function validateBulkDeleteCompatibility(
        string $modelClass,
        string $property,
        HasMany $attribute,
        string $relatedClass,
        \ReflectionClass $relatedReflection,
    ): void {
        if ($attribute->onDelete !== CascadeAction::CASCADE) {
            throw ModelException::fromBulkDeleteRequiresCascade(
                modelClass: $modelClass,
                property: $property,
            );
        }

        foreach ($relatedReflection->getProperties() as $childProperty) {
            $columnAttributes = $childProperty->getAttributes(ColumnInterface::class, \ReflectionAttribute::IS_INSTANCEOF);

            if (\sizeof($columnAttributes) === 0) {
                continue;
            }

            /** @var ColumnInterface $columnAttribute */
            $columnAttribute = $columnAttributes[0]->newInstance();
            $behaviorClass = $columnAttribute->behavior;

            if ($behaviorClass === null) {
                continue;
            }

            if (\is_a($behaviorClass, BeforeDeleteBehaviorInterface::class, true)) {
                throw ModelException::fromBulkDeleteIncompatibleWithChildBehavior(
                    modelClass: $modelClass,
                    property: $property,
                    relatedClass: $relatedClass,
                    childProperty: $childProperty->getName(),
                    behaviorClass: $behaviorClass,
                );
            }
        }

        foreach ($relatedReflection->getProperties() as $childProperty) {
            $relationAttributes = $childProperty->getAttributes(RelationInterface::class, \ReflectionAttribute::IS_INSTANCEOF);

            if (\sizeof($relationAttributes) === 0) {
                continue;
            }

            $relationAttribute = $relationAttributes[0]->newInstance();

            if ($relationAttribute->onDelete !== CascadeAction::NO_ACTION) {
                throw ModelException::fromBulkDeleteIncompatibleWithChildCascade(
                    modelClass: $modelClass,
                    property: $property,
                    relatedClass: $relatedClass,
                    childProperty: $childProperty->getName(),
                    action: $relationAttribute->onDelete,
                );
            }
        }
    }

    /**
     * @param class-string $modelClass
     *
     * @throws ModelException
     */
    private function validateRelationPropertyType(
        string $modelClass,
        PropertyReflectorInterface $property,
        RelationInterface $attribute,
    ): void {
        $declaredType = $property->getDefaultType();

        if ($declaredType === null) {
            // @codeCoverageIgnoreStart
            throw ModelException::fromRelationPropertyTypeUnsupported(
                modelClass: $modelClass,
                property: $property->name,
            );
            // @codeCoverageIgnoreEnd
        }

        $expectedType = $attribute instanceof HasMany ||
            $attribute instanceof BelongsToMany ||
            $attribute instanceof HasManyThrough
                ? Relation::class
                : $attribute->related;

        if (!\is_a($expectedType, $declaredType, true)) {
            throw ModelException::fromRelationPropertyTypeMismatch(
                modelClass: $modelClass,
                property: $property->name,
                declaredType: $declaredType,
                expectedType: $expectedType,
            );
        }
    }


    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     * @param \ReflectionClass<object> $relatedReflection
     * @param string[] $sourceColumnNames
     * @param string[] $targetColumnNames
     * @return array{0: non-empty-list<string>|null, 1: non-empty-list<string>|null, 2: non-empty-list<string>|null, 3: non-empty-list<string>|null}
     *
     * @throws ModelException
     */
    private function validateRelationKeys(
        string $modelClass,
        string $property,
        RelationInterface $attribute,
        string $relatedClass,
        \ReflectionClass $relatedReflection,
        array $sourceColumnNames,
        array $targetColumnNames,
        ?ModelPrimaryKeyInterface $sourcePrimaryKey,
        ?ModelCompositeKeyInterface $sourceCompositeKey,
    ): array {
        if ($attribute instanceof HasOne || $attribute instanceof HasMany) {
            $sourceKeyColumns = $this->resolveSourceKeyColumns($sourcePrimaryKey, $sourceCompositeKey);

            if ($sourceKeyColumns === null) {
                throw ModelException::fromRelationRequiresPrimaryKey(
                    modelClass: $modelClass,
                    property: $property,
                    side: 'source',
                );
            }

            $foreignKeyColumns = RelationKeyNormalizer::toParentOrderedColumns(
                value: $attribute->foreignKey,
                parentPkColumns: $sourceKeyColumns,
                modelClass: $modelClass,
                property: $property,
                keyKind: 'foreignKey',
            );

            $referencedKeyColumns = RelationKeyNormalizer::toParentOrderedColumnsOrNull(
                value: $attribute->localKey,
                parentPkColumns: $sourceKeyColumns,
                modelClass: $modelClass,
                property: $property,
                keyKind: 'localKey',
            ) ?? $sourceKeyColumns;

            foreach ($foreignKeyColumns as $column) {
                if (!\in_array($column, $targetColumnNames, true)) {
                    throw ModelException::fromRelationKeyReferencesUnknownColumn(
                        modelClass: $modelClass,
                        property: $property,
                        keyKind: 'foreignKey',
                        keyValue: $column,
                        referencedClass: $relatedClass,
                    );
                }
            }

            foreach ($referencedKeyColumns as $column) {
                if (!\in_array($column, $sourceColumnNames, true)) {
                    throw ModelException::fromRelationKeyReferencesUnknownColumn(
                        modelClass: $modelClass,
                        property: $property,
                        keyKind: 'localKey',
                        keyValue: $column,
                        referencedClass: $modelClass,
                    );
                }
            }

            return [
                $foreignKeyColumns,
                $referencedKeyColumns,
                null,
                null,
            ];
        }

        if ($attribute instanceof BelongsTo) {
            $targetKeyColumns = $this->resolveTargetKeyColumnsFromReflection($relatedReflection);

            if ($targetKeyColumns === null) {
                throw ModelException::fromRelationRequiresPrimaryKey(
                    modelClass: $modelClass,
                    property: $property,
                    side: 'target',
                );
            }

            $foreignKeyColumns = RelationKeyNormalizer::toParentOrderedColumns(
                value: $attribute->foreignKey,
                parentPkColumns: $targetKeyColumns,
                modelClass: $modelClass,
                property: $property,
                keyKind: 'foreignKey',
            );

            $referencedKeyColumns = RelationKeyNormalizer::toParentOrderedColumnsOrNull(
                value: $attribute->ownerKey,
                parentPkColumns: $targetKeyColumns,
                modelClass: $modelClass,
                property: $property,
                keyKind: 'ownerKey',
            ) ?? $targetKeyColumns;

            foreach ($foreignKeyColumns as $column) {
                if (!\in_array($column, $sourceColumnNames, true)) {
                    throw ModelException::fromRelationKeyReferencesUnknownColumn(
                        modelClass: $modelClass,
                        property: $property,
                        keyKind: 'foreignKey',
                        keyValue: $column,
                        referencedClass: $modelClass,
                    );
                }
            }

            foreach ($referencedKeyColumns as $column) {
                if (!\in_array($column, $targetColumnNames, true)) {
                    throw ModelException::fromRelationKeyReferencesUnknownColumn(
                        modelClass: $modelClass,
                        property: $property,
                        keyKind: 'ownerKey',
                        keyValue: $column,
                        referencedClass: $relatedClass,
                    );
                }
            }

            return [
                $foreignKeyColumns,
                $referencedKeyColumns,
                null,
                null,
            ];
        }

        if ($attribute instanceof BelongsToMany) {
            $sourceKeyColumns = $this->resolveSourceKeyColumns($sourcePrimaryKey, $sourceCompositeKey);

            if ($sourceKeyColumns === null) {
                throw ModelException::fromRelationRequiresPrimaryKey(
                    modelClass: $modelClass,
                    property: $property,
                    side: 'source',
                );
            }

            $targetKeyColumns = $this->resolveTargetKeyColumnsFromReflection($relatedReflection);

            if ($targetKeyColumns === null) {
                throw ModelException::fromRelationRequiresPrimaryKey(
                    modelClass: $modelClass,
                    property: $property,
                    side: 'target',
                );
            }

            $pivotSourceColumns = RelationKeyNormalizer::toParentOrderedColumns(
                value: $attribute->localKey,
                parentPkColumns: $sourceKeyColumns,
                modelClass: $modelClass,
                property: $property,
                keyKind: 'localKey',
            );

            $pivotTargetColumns = RelationKeyNormalizer::toParentOrderedColumns(
                value: $attribute->foreignKey,
                parentPkColumns: $targetKeyColumns,
                modelClass: $modelClass,
                property: $property,
                keyKind: 'foreignKey',
            );

            $this->validatePivotClass(
                modelClass: $modelClass,
                property: $property,
                pivotClass: $attribute->pivot,
                table: $attribute->table,
                keyColumns: [
                    'localKey' => $pivotSourceColumns,
                    'foreignKey' => $pivotTargetColumns,
                ],
            );

            return [
                null,
                null,
                $pivotSourceColumns,
                $pivotTargetColumns,
            ];
        }

        // @codeCoverageIgnoreStart
        return [
            null,
            null,
            null,
            null,
        ];
        // @codeCoverageIgnoreEnd
    }

    /**
     * @param class-string $modelClass
     *
     * @throws ModelException
     */
    private function pivotTable(
        string $modelClass,
        string $property,
        RelationAttributeInterface $attribute,
    ): ?string {
        if (!$attribute instanceof BelongsToMany && !$attribute instanceof MorphToMany) {
            return null;
        }

        if ($attribute->table !== null) {
            return $attribute->table;
        }

        if ($attribute->pivot === null) {
            throw ModelException::fromPivotTableRequired(
                modelClass: $modelClass,
                property: $property,
            );
        }

        return new ClassReflector(
            reflector: new \ReflectionClass($attribute->pivot),
        )->getAttribute(Table::class)->name;
    }

    /**
     * @param class-string $modelClass
     * @param class-string|null $pivotClass
     * @param array<string, non-empty-list<string>> $keyColumns
     *
     * @throws ModelException
     */
    private function validatePivotClass(
        string $modelClass,
        string $property,
        ?string $pivotClass,
        ?string $table,
        array $keyColumns,
    ): void {
        if ($pivotClass === null) {
            return;
        }

        try {
            $pivotReflection = new \ReflectionClass($pivotClass);

            if (
                $pivotReflection->isAbstract() ||
                $pivotReflection->isTrait() ||
                $pivotReflection->isInterface() ||
                $pivotReflection->isEnum()
            ) {
                throw new \ReflectionException();
            }
        } catch (\ReflectionException) {
            throw ModelException::fromInvalidPivotClass(
                modelClass: $modelClass,
                property: $property,
                pivotClass: $pivotClass,
            );
        }

        $tableAttributes = $pivotReflection->getAttributes(Table::class);

        if (\sizeof($tableAttributes) === 0) {
            throw ModelException::fromPivotClassNotAModel(
                modelClass: $modelClass,
                property: $property,
                pivotClass: $pivotClass,
            );
        }

        $pivotTable = $tableAttributes[0]->newInstance()->name;

        if ($table !== null && $pivotTable !== $table) {
            throw ModelException::fromPivotTableMismatch(
                modelClass: $modelClass,
                property: $property,
                pivotClass: $pivotClass,
                pivotTable: $pivotTable,
                table: $table,
            );
        }

        $pivotColumnNames = $this->getColumnNamesFromReflection($pivotReflection);

        foreach ($keyColumns as $keyKind => $columns) {
            foreach ($columns as $column) {
                if (!\in_array($column, $pivotColumnNames, true)) {
                    throw ModelException::fromRelationKeyReferencesUnknownColumn(
                        modelClass: $modelClass,
                        property: $property,
                        keyKind: $keyKind,
                        keyValue: $column,
                        referencedClass: $pivotClass,
                    );
                }
            }
        }

        if ($this->resolveTargetKeyColumnsFromReflection($pivotReflection) === null) {
            throw ModelException::fromRelationRequiresPrimaryKey(
                modelClass: $modelClass,
                property: $property,
                side: 'pivot',
            );
        }
    }

    /**
     * @return non-empty-list<string>|null
     */
    private function resolveSourceKeyColumns(
        ?ModelPrimaryKeyInterface $sourcePrimaryKey,
        ?ModelCompositeKeyInterface $sourceCompositeKey,
    ): ?array {
        if ($sourceCompositeKey !== null) {
            return \array_values($sourceCompositeKey->columns);
        }

        if ($sourcePrimaryKey !== null) {
            return [
                $sourcePrimaryKey->column,
            ];
        }

        return null;
    }

    /**
     * @param \ReflectionClass<object> $reflection
     * @return non-empty-list<string>|null
     */
    private function resolveTargetKeyColumnsFromReflection(
        \ReflectionClass $reflection,
    ): ?array {
        $compositeAttributes = $reflection->getAttributes(CompositeKey::class);

        if (\sizeof($compositeAttributes) !== 0) {
            $composite = $compositeAttributes[0]->newInstance();

            return \array_values($composite->columns);
        }

        $columnCase = $this->getColumnCase($reflection);

        foreach ($reflection->getProperties() as $property) {
            foreach ($property->getAttributes(ColumnInterface::class, \ReflectionAttribute::IS_INSTANCEOF) as $columnAttribute) {
                $column = $columnAttribute->newInstance();

                if (\property_exists($column, 'primaryKey') && $column->primaryKey === true) {
                    return [
                        self::resolveColumnName(
                            name: $column->name,
                            property: $property->getName(),
                            columnCase: $columnCase,
                        ),
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     * @param \ReflectionClass<object> $throughReflection
     * @param string[] $sourceColumnNames
     * @param string[] $targetColumnNames
     * @param string[] $throughColumnNames
     * @return array{non-empty-list<string>, non-empty-list<string>, non-empty-list<string>, non-empty-list<string>}
     *
     * @throws ModelException
     */
    private function validateThroughRelationKeys(
        string $modelClass,
        string $property,
        HasOneThrough|HasManyThrough $attribute,
        string $relatedClass,
        \ReflectionClass $throughReflection,
        array $sourceColumnNames,
        array $targetColumnNames,
        array $throughColumnNames,
        ?ModelPrimaryKeyInterface $sourcePrimaryKey,
        ?ModelCompositeKeyInterface $sourceCompositeKey,
    ): array {
        $localKeyColumns = $this->resolveThroughHopColumns(
            value: $attribute->localKey,
            keyColumns: $this->resolveSourceKeyColumns($sourcePrimaryKey, $sourceCompositeKey),
            modelClass: $modelClass,
            property: $property,
            keyKind: 'localKey',
            side: 'source',
        );

        $firstKeyColumns = RelationKeyNormalizer::toParentOrderedColumns(
            value: $attribute->firstKey,
            parentPkColumns: $localKeyColumns,
            modelClass: $modelClass,
            property: $property,
            keyKind: 'firstKey',
        );

        $secondLocalKeyColumns = $this->resolveThroughHopColumns(
            value: $attribute->secondLocalKey,
            keyColumns: $this->resolveTargetKeyColumnsFromReflection($throughReflection),
            modelClass: $modelClass,
            property: $property,
            keyKind: 'secondLocalKey',
            side: 'through',
        );

        $secondKeyColumns = RelationKeyNormalizer::toParentOrderedColumns(
            value: $attribute->secondKey,
            parentPkColumns: $secondLocalKeyColumns,
            modelClass: $modelClass,
            property: $property,
            keyKind: 'secondKey',
        );

        foreach (
            [
                [
                    'localKey',
                    $localKeyColumns,
                    $sourceColumnNames,
                    $modelClass,
                ],
                [
                    'firstKey',
                    $firstKeyColumns,
                    $throughColumnNames,
                    $attribute->through,
                ],
                [
                    'secondLocalKey',
                    $secondLocalKeyColumns,
                    $throughColumnNames,
                    $attribute->through,
                ],
                [
                    'secondKey',
                    $secondKeyColumns,
                    $targetColumnNames,
                    $relatedClass,
                ],
            ] as [$keyKind, $keyColumns, $columnNames, $referencedClass]
        ) {
            foreach ($keyColumns as $column) {
                if (!\in_array($column, $columnNames, true)) {
                    throw ModelException::fromRelationKeyReferencesUnknownColumn(
                        modelClass: $modelClass,
                        property: $property,
                        keyKind: $keyKind,
                        keyValue: $column,
                        referencedClass: $referencedClass,
                    );
                }
            }
        }

        return [
            $firstKeyColumns,
            $localKeyColumns,
            $secondLocalKeyColumns,
            $secondKeyColumns,
        ];
    }

    /**
     * @param string|non-empty-array<string>|null $value
     * @param non-empty-list<string>|null $keyColumns
     * @param class-string $modelClass
     * @return non-empty-list<string>
     *
     * @throws ModelException
     */
    private function resolveThroughHopColumns(
        string|array|null $value,
        ?array $keyColumns,
        string $modelClass,
        string $property,
        string $keyKind,
        string $side,
    ): array {
        if ($value === null) {
            return $keyColumns ?? throw ModelException::fromRelationRequiresPrimaryKey(
                modelClass: $modelClass,
                property: $property,
                side: $side,
            );
        }

        if (\is_string($value) || \array_is_list($value) || $keyColumns === null) {
            return RelationKeyNormalizer::toColumns($value);
        }

        return RelationKeyNormalizer::toParentOrderedColumns(
            value: $value,
            parentPkColumns: $keyColumns,
            modelClass: $modelClass,
            property: $property,
            keyKind: $keyKind,
        );
    }

    /**
     * @param non-empty-array<ModelColumnInterface> $columns
     */
    private function getCompositeKey(
        ClassReflector $class,
        array $columns,
    ): ?ModelCompositeKeyInterface {
        if (!$class->hasAttribute(CompositeKey::class)) {
            return null;
        }

        $declaredProperties = $class->getAttribute(CompositeKey::class)->columns;
        $resolvedColumns = [];

        foreach ($declaredProperties as $declaredProperty) {
            foreach ($columns as $column) {
                if ($column->property === $declaredProperty) {
                    $resolvedColumns[] = $column->column;

                    break;
                }
            }
        }

        return new ModelCompositeKey(
            properties: $declaredProperties,
            columns: $resolvedColumns !== []
                ? $resolvedColumns
                : $declaredProperties,
        );
    }

    /**
     * @throws ModelException
     */
    private function getTable(
        ClassReflector $class,
    ): string {
        if (!$class->hasAttribute(Table::class)) {
            throw ModelException::fromMissingTableAttribute(
                modelClass: $class->name,
            );
        }

        return $class->getAttribute(Table::class)->name;
    }

    /**
     * @param ModelIdentifierInterface[] $identifiers
     * @return non-empty-array<ModelColumnInterface>
     *
     * @throws ModelException
     */
    private function getColumns(
        ClassReflector $class,
        ?ModelPrimaryKeyInterface &$primaryKey,
        array &$identifiers,
    ): array {
        $columns = [];
        $columnCase = $this->getColumnCase($class->reflector);

        foreach ($class->properties() as $property) {
            $propertyColumns = \iterator_to_array($property->getAttributes(ColumnInterface::class));
            $propertyColumnsCount = \sizeof($propertyColumns);

            if ($propertyColumnsCount === 0) {
                continue;
            }

            if ($propertyColumnsCount > 1) {
                throw ModelException::fromPropertyMayOnlyHaveOneColumn(
                    modelClass: $class->name,
                    property: $property->name,
                );
            }

            $columnAttribute = $propertyColumns[0];
            $columnName = self::resolveColumnName(
                name: $columnAttribute->name,
                property: $property->name,
                columnCase: $columnCase,
            );
            $columnPrimaryKey = \property_exists($columnAttribute, 'primaryKey') && $columnAttribute->primaryKey === true;
            $columnAutoIncrement = \property_exists($columnAttribute, 'autoIncrement') && $columnAttribute->autoIncrement === true;
            $columnUnique = \property_exists($columnAttribute, 'unique') && $columnAttribute->unique === true;

            $localPrimaryKey = null;

            if ($columnPrimaryKey) {
                if ($primaryKey !== null) {
                    throw ModelException::fromDuplicatePrimaryKey(
                        modelClass: $class->name,
                        property: $property->name,
                    );
                }

                $localPrimaryKey = new ModelPrimaryKey(
                    property: $property->name,
                    column: $columnName,
                    autoIncrement: $columnAutoIncrement,
                );

                $primaryKey = $localPrimaryKey;
            }

            if ($property->hasAttribute(Identifier::class)) {
                $identifier = $property->getAttribute(Identifier::class);

                if ($identifier->column !== null) {
                    $identifier = new ModelIdentifier($identifier->column);
                } else {
                    $identifier = new ModelIdentifier($property->name);
                }

                $identifiers[$property->name] = $identifier;
            }

            $this->validateColumnCoercer(
                modelClass: $class->name,
                property: $property->name,
                attribute: $columnAttribute,
            );

            $this->validateColumnBehavior(
                modelClass: $class->name,
                property: $property->name,
                attribute: $columnAttribute,
            );

            $columns[] = new ModelColumn(
                property: $property->name,
                column: $columnName,
                nullable: $property->isNullable(),
                unique: $columnUnique,
                readonly: $property->reflector->isReadOnly(),
                attribute: $columnAttribute,
                primaryKey: $localPrimaryKey,
                identifier: $identifiers[$property->name] ?? null,
            );
        }

        if (\sizeof($columns) === 0) {
            throw ModelException::fromHasNoColumns(
                modelClass: $class->name,
            );
        }

        $identifiers = \array_values($identifiers);

        return $columns;
    }

    /**
     * @param ModelRelationInterface[] $relations
     * @param list<MorphToRelationMetaDataInterface> $morphToRelations
     * @return list<ModelRelationAggregateInterface>
     *
     * @throws ModelException
     */
    private function getAggregates(
        ClassReflector $class,
        array $relations,
        array $morphToRelations,
    ): array {
        $aggregates = [];
        $seenAliases = [];

        foreach ($class->properties() as $property) {
            $attributes = \iterator_to_array($property->getAttributes(RelationAggregate::class));

            if (\sizeof($attributes) === 0) {
                continue;
            }

            foreach ($attributes as $attribute) {
                $function = $attribute->function;
                $sqlFn = $function->value;

                if ($function->requiresColumn() && $attribute->column === null) {
                    throw ModelException::fromAggregateMissingColumn(
                        modelClass: $class->name,
                        property: $property->name,
                        function: $sqlFn,
                    );
                }

                if (!$function->requiresColumn() && $attribute->column !== null) {
                    throw ModelException::fromAggregateUnexpectedColumn(
                        modelClass: $class->name,
                        property: $property->name,
                        function: $sqlFn,
                    );
                }

                $relationName = $attribute->relation;

                $this->validateAggregateRelationPath(
                    class: $class,
                    property: $property->name,
                    relationPath: $relationName,
                    relations: $relations,
                    morphToRelations: $morphToRelations,
                );

                if (!$property->isNullable()) {
                    throw ModelException::fromAggregateNotNullableSlot(
                        modelClass: $class->name,
                        property: $property->name,
                    );
                }

                $builtin = $property->getBuiltinType();

                if ($builtin !== 'int' && $builtin !== 'float') {
                    throw ModelException::fromAggregateNonNumericSlot(
                        modelClass: $class->name,
                        property: $property->name,
                        type: $builtin,
                    );
                }

                $alias = $attribute->alias ?? $this->defaultAggregateAlias(
                    property: $property->name,
                );

                if (isset($seenAliases[$alias])) {
                    throw ModelException::fromAggregateDuplicateAlias(
                        modelClass: $class->name,
                        property: $property->name,
                        existingProperty: $seenAliases[$alias],
                        alias: $alias,
                    );
                }

                $seenAliases[$alias] = $property->name;
                $callbackParameters = [];
                $callbackVariadic = false;

                if ($attribute->callback !== null) {
                    [$callbackParameters, $callbackVariadic] = $this->aggregateCallbackParameters(
                        class: $class,
                        property: $property->name,
                        callback: $attribute->callback,
                    );
                }

                $aggregates[] = new ModelRelationAggregate(
                    property: $property->name,
                    alias: $alias,
                    relation: $relationName,
                    function: $function,
                    column: $attribute->column,
                    slotType: $builtin,
                    callback: $attribute->callback,
                    callbackParameters: $callbackParameters,
                    callbackVariadic: $callbackVariadic,
                );
            }
        }

        return $aggregates;
    }

    /**
     * @param ModelRelationInterface[] $relations
     * @param list<MorphToRelationMetaDataInterface> $morphToRelations
     *
     * @throws ModelException
     */
    private function validateAggregateRelationPath(
        ClassReflector $class,
        string $property,
        string $relationPath,
        array $relations,
        array $morphToRelations,
    ): void {
        $segments = \explode('.', $relationPath);
        $firstSegment = \array_shift($segments);
        $relatedClass = null;

        foreach ($relations as $relation) {
            if ($relation->property === $firstSegment) {
                $relatedClass = $relation->relatedClass;

                break;
            }
        }

        if ($relatedClass === null) {
            foreach ($morphToRelations as $morphTo) {
                if ($morphTo->property === $firstSegment) {
                    throw ModelException::fromAggregateOnMorphTo(
                        modelClass: $class->name,
                        property: $property,
                        relation: $relationPath,
                    );
                }
            }

            throw ModelException::fromAggregateUnknownRelation(
                modelClass: $class->name,
                property: $property,
                relation: $relationPath,
            );
        }

        foreach ($segments as $segment) {
            $relatedReflection = new \ReflectionClass($relatedClass);
            $segmentAttribute = null;

            if ($relatedReflection->hasProperty($segment)) {
                $segmentAttribute = $relatedReflection
                    ->getProperty($segment)
                    ->getAttributes(RelationAttributeInterface::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;
            }

            if ($segmentAttribute === null) {
                throw ModelException::fromAggregateUnknownRelation(
                    modelClass: $class->name,
                    property: $property,
                    relation: $relationPath,
                );
            }

            $segmentRelation = $segmentAttribute->newInstance();

            if (
                !$segmentRelation instanceof RelationInterface &&
                !$segmentRelation instanceof InversePolymorphicRelationInterface
            ) {
                throw ModelException::fromAggregateOnMorphTo(
                    modelClass: $class->name,
                    property: $property,
                    relation: $relationPath,
                );
            }

            $relatedClass = $segmentRelation->related;
        }
    }

    /**
     * @return array{0: array<string, bool>, 1: bool}
     *
     * @throws ModelException
     */
    private function aggregateCallbackParameters(
        ClassReflector $class,
        string $property,
        \Closure $callback,
    ): array {
        $parameters = (new \ReflectionFunction($callback))->getParameters();
        $first = \array_shift($parameters);

        if ($first === null || $first->isVariadic() || !$this->acceptsRelationSubquery($first->getType())) {
            throw ModelException::fromAggregateCallbackSignature(
                modelClass: $class->name,
                property: $property,
            );
        }

        $named = [];
        $variadic = false;

        foreach ($parameters as $parameter) {
            if ($parameter->isVariadic()) {
                $variadic = true;

                continue;
            }

            $named[$parameter->name] = !$parameter->isOptional();
        }

        return [
            $named,
            $variadic,
        ];
    }

    private function acceptsRelationSubquery(
        ?\ReflectionType $type,
    ): bool {
        if ($type === null) {
            return true;
        }

        $members = $type instanceof \ReflectionUnionType
            ? $type->getTypes()
            : [
                $type,
            ];

        foreach ($members as $member) {
            if (!$member instanceof \ReflectionNamedType) {
                continue;
            }

            $name = $member->getName();

            if (
                $name === 'mixed' ||
                $name === 'object' ||
                (!$member->isBuiltin() && \is_a(RelationSubqueryInterface::class, $name, true))
            ) {
                return true;
            }
        }

        return false;
    }

    private function defaultAggregateAlias(
        string $property,
    ): string {
        return KeyCase::SNAKE->apply($property);
    }

    /**
     * @param \ReflectionClass<object> $reflection
     */
    private function getColumnCase(
        \ReflectionClass $reflection,
    ): ?KeyCase {
        foreach ($reflection->getAttributes(Table::class) as $attribute) {
            return $attribute->newInstance()->columnCase;
        }

        return null;
    }

    private static function resolveColumnName(
        ?string $name,
        string $property,
        ?KeyCase $columnCase,
    ): string {
        if ($name !== null) {
            return $name;
        }

        if ($columnCase === null) {
            return $property;
        }

        return $columnCase->apply($property);
    }

    /**
     * @return list<list<string>>
     */
    private function getUniques(
        ClassReflector $class,
    ): array {
        $uniques = [];

        foreach ($class->reflector->getAttributes(Unique::class) as $attribute) {
            $instance = $attribute->newInstance();
            $uniques[] = $instance->columns;
        }

        return $uniques;
    }

    /**
     * @return list<ModelFilterInterface>
     *
     * @throws ModelException
     */
    private function getFilters(
        ClassReflector $class,
    ): array {
        $filters = [];

        foreach ($class->reflector->getAttributes(Filter::class) as $attribute) {
            $instance = $attribute->newInstance();

            if (
                !\class_exists($instance->filter) ||
                !\is_a($instance->filter, FilterInterface::class, true)
            ) {
                // @codeCoverageIgnoreStart
                throw ModelException::fromInvalidFilterClass(
                    modelClass: $class->name,
                    filterClass: $instance->filter,
                );
                // @codeCoverageIgnoreEnd
            }

            $filters[] = new ModelFilter(
                filter: $instance->filter,
                arguments: $instance->arguments,
            );
        }

        return $filters;
    }

    /**
     * @return list<list<string>>
     */
    private function getIndexes(
        ClassReflector $class,
    ): array {
        $indexes = [];

        foreach ($class->reflector->getAttributes(Index::class) as $attribute) {
            $instance = $attribute->newInstance();
            $indexes[] = $instance->columns;
        }

        return $indexes;
    }
}
