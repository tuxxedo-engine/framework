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

namespace Tuxxedo\Model;

use Tuxxedo\Exception;

class ModelException extends Exception
{
    /**
     * @codeCoverageIgnore
     */
    public static function fromUntypedColumnAttribute(
        string $columnName,
    ): self {
        return new self(
            message: \sprintf(
                'Untyped #[Column] attribute for column "%s" cannot produce a SQL column type; use a typed subclass such as #[Column\\Integer] or #[Column\\Varchar]',
                $columnName,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromInvalidModelClass(
        string $modelClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": class does not exist or is not a non-abstract class',
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromMissingTableAttribute(
        string $modelClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": model is missing the #[Table] attribute',
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromHasNoColumns(
        string $modelClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": model does not have any #[Column] attributes',
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromPropertyMayOnlyHaveOneColumn(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%1$s": property "%1$s::$%2$s" has more than one #[Column] attribute',
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromDuplicatePrimaryKey(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%1$s": a model may only define one primary-key column (duplicate declared at "%1$s::$%2$s")',
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromContradictoryPrimaryKey(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%1$s": column "%1$s::$%2$s" declares primaryKey: true but the class also declares #[CompositeKey]; these are mutually exclusive',
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     *
     * @codeCoverageIgnore
     */
    public static function fromNoPrimaryKeyOrCompositeKey(
        string $modelClass,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot perform action on model "%s", as the model does not have a #[PrimaryKey] or a #[CompositeKey]',
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     *
     * @codeCoverageIgnore
     */
    public static function fromPropertyValueMustBeScalar(
        string $modelClass,
        string $property,
        string $actualType,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot perform action on model "%s": the value of property "%s" must be a scalar, got "%s"',
                $modelClass,
                $property,
                $actualType,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromPropertyValueMustBeIdentifierType(
        string $modelClass,
        string $property,
        string $actualType,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot perform action on model "%s": the value of property "%s" must be string|int, got "%s"',
                $modelClass,
                $property,
                $actualType,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromCantFetchWithoutPrimaryKey(
        string $modelClass,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot fetch model "%s", as the model does not have a #[PrimaryKey]',
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromCantFetchWithoutCompositeKey(
        string $modelClass,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot fetch model "%s", as the model does not have a #[CompositeKey]',
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromModelNoLongerExists(
        string $modelClass,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot fetch model "%s", as the record no longer exists',
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromModelNotFound(
        string $modelClass,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot fetch model "%s", as the record does not exist',
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromCompositeKeyReferencesUnknownColumn(
        string $modelClass,
        string $column,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": #[CompositeKey] references column "%s" which does not exist on the model',
                $modelClass,
                $column,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     *
     * @codeCoverageIgnore
     */
    public static function fromNullValueOnNonNullableColumn(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot perform action on model "%s": a NULL value was supplied to property "%s", but it is not marked as nullable',
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromInvalidRelatedClass(
        string $modelClass,
        string $property,
        string $relatedClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" references "%s" which does not exist or is not a non-abstract class',
                $modelClass,
                $property,
                $relatedClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromPropertyMayOnlyHaveOneRelation(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%1$s": property "%1$s::$%2$s" has more than one relation attribute',
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $referencedClass
     */
    public static function fromRelationKeyReferencesUnknownColumn(
        string $modelClass,
        string $property,
        string $keyKind,
        string $keyValue,
        string $referencedClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" references %s "%s" which does not exist as a column on "%s"',
                $modelClass,
                $property,
                $keyKind,
                $keyValue,
                $referencedClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromMissingForeignKeyValue(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot hydrate relation "%s" on model "%s": the foreign key value is NULL but the relation property is not nullable',
                $property,
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     */
    public static function fromMissingRelatedRecord(
        string $modelClass,
        string $property,
        string $relatedClass,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot hydrate relation "%s" on model "%s": the related record in "%s" does not exist',
                $property,
                $modelClass,
                $relatedClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromRelationNotFoundOnModel(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot resolve relation "%s" on model "%s": unknown relation type',
                $property,
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromRelationRequiresPrimaryKey(
        string $modelClass,
        string $property,
        string $side,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" requires the %s model to define a primary key',
                $modelClass,
                $property,
                $side,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromKeyChanged(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Key property "%s" on model "%s" was changed after the model was loaded',
                $property,
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromPropertyIsNotAColumn(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Property "%s" on model "%s" is not a column',
                $property,
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     */
    public static function fromRelatedClassNotAModel(
        string $modelClass,
        string $property,
        string $relatedClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" references "%s" which is not a model (missing #[Table] attribute)',
                $modelClass,
                $property,
                $relatedClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $throughClass
     */
    public static function fromInvalidThroughClass(
        string $modelClass,
        string $property,
        string $throughClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": through relation on property "%s" references "%s" which does not exist or is not a non-abstract class',
                $modelClass,
                $property,
                $throughClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $throughClass
     */
    public static function fromThroughClassNotAModel(
        string $modelClass,
        string $property,
        string $throughClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": through relation on property "%s" references "%s" which is not a model (missing #[Table] attribute)',
                $modelClass,
                $property,
                $throughClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromInvalidCascadeConfiguration(
        string $modelClass,
        string $property,
        string $relationType,
        string $side,
        CascadeAction $action,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": cascade action "%s" on %s of %s relation "%s::$%s" is not a valid configuration',
                $modelClass,
                $action->name,
                $side,
                $relationType,
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     */
    public static function fromSetNullRequiresNullableColumn(
        string $modelClass,
        string $property,
        string $relatedClass,
        string $foreignKey,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": cascade action SET_NULL on property "%s" requires column "%s" on "%s" to be nullable',
                $modelClass,
                $property,
                $foreignKey,
                $relatedClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     */
    public static function fromRestrictedRelation(
        string $modelClass,
        string $property,
        string $relatedClass,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot delete model "%s": relation on property "%s" has dependent rows in "%s" and is marked RESTRICT',
                $modelClass,
                $property,
                $relatedClass,
            ),
        );
    }

    public static function fromImmutableRelation(): self
    {
        return new self(
            message: 'Immutable relations cannot be modified',
        );
    }

    public static function fromChainMethodRequiresModelContext(
        string $method,
    ): self {
        return new self(
            message: \sprintf(
                'Chain method "%s" requires model context',
                $method,
            ),
        );
    }

    /**
     * @param class-string $attributeClass
     *
     * @codeCoverageIgnore
     */
    public static function fromEagerLoadingNotYetSupported(
        string $attributeClass,
    ): self {
        return new self(
            message: \sprintf(
                'Eager loading is not yet supported for relations of type "%s"',
                $attributeClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromInvalidEagerLoadPath(
        string $modelClass,
        string $path,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid eager-load path "%s" for model "%s"',
                $path,
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromUnknownEagerLoadRelation(
        string $modelClass,
        string $relationName,
    ): self {
        return new self(
            message: \sprintf(
                'Model "%s" has no relation named "%s"',
                $modelClass,
                $relationName,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     *
     * @codeCoverageIgnore
     */
    public static function fromRelationPropertyTypeUnsupported(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" must declare a single named class type',
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $expectedType
     */
    public static function fromRelationPropertyTypeMismatch(
        string $modelClass,
        string $property,
        string $declaredType,
        string $expectedType,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" must declare a type compatible with "%s", got "%s"',
                $modelClass,
                $property,
                $expectedType,
                $declaredType,
            ),
        );
    }

    /**
     * @param class-string $coercerClass
     */
    public static function fromCoercionFailure(
        string $coercerClass,
        string $expectedType,
        string $actualType,
    ): self {
        return new self(
            message: \sprintf(
                'Coercer "%s" cannot coerce value: expected type "%s", got "%s"',
                $coercerClass,
                $expectedType,
                $actualType,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     *
     * @codeCoverageIgnore
     */
    public static function fromInvalidCoercerClass(
        string $modelClass,
        string $property,
        string $coercerClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": coercer "%s" on property "%s" does not exist or does not implement CoercerInterface',
                $modelClass,
                $coercerClass,
                $property,
            ),
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromInvalidFilterClass(
        string $modelClass,
        string $filterClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": filter "%s" does not exist or does not implement FilterInterface',
                $modelClass,
                $filterClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     *
     * @codeCoverageIgnore
     */
    public static function fromInvalidBehaviorClass(
        string $modelClass,
        string $property,
        string $behaviorClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": behavior "%s" on property "%s" does not exist or does not implement BehaviorInterface',
                $modelClass,
                $behaviorClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param string[] $properties
     */
    public static function fromMultipleSoftDeleteColumns(
        string $modelClass,
        array $properties,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": multiple columns declare a SoftDeleteBehaviorInterface (%s); a model may only have one soft-delete tombstone',
                $modelClass,
                \join(', ', $properties),
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     */
    public static function fromSoftDeleteCascadeMismatch(
        string $modelClass,
        string $property,
        string $relatedClass,
        bool $parentHasSoftDelete,
        bool $childHasSoftDelete,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" cascades to "%s", but soft-delete states differ (parent: %s, child: %s); cascade would silently cross the soft/hard boundary',
                $modelClass,
                $property,
                $relatedClass,
                $parentHasSoftDelete
                    ? 'soft-deletable'
                    : 'not soft-deletable',
                $childHasSoftDelete
                    ? 'soft-deletable'
                    : 'not soft-deletable',
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromBulkDeleteRequiresCascade(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" sets bulkDelete: true but onDelete is not CASCADE',
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     * @param class-string $behaviorClass
     */
    public static function fromBulkDeleteIncompatibleWithChildBehavior(
        string $modelClass,
        string $property,
        string $relatedClass,
        string $childProperty,
        string $behaviorClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" sets bulkDelete: true but child "%s" declares BeforeDelete behavior "%s" on property "%s"; bulk DELETE skips per-row behavior dispatch',
                $modelClass,
                $property,
                $relatedClass,
                $behaviorClass,
                $childProperty,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relatedClass
     */
    public static function fromBulkDeleteIncompatibleWithChildCascade(
        string $modelClass,
        string $property,
        string $relatedClass,
        string $childProperty,
        CascadeAction $action,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" sets bulkDelete: true but child "%s" declares cascade onDelete "%s" on relation "%s"; bulk DELETE skips child cascade dispatch',
                $modelClass,
                $property,
                $relatedClass,
                $action->name,
                $childProperty,
            ),
        );
    }



    /**
     * @param class-string $modelClass
     */
    public static function fromRelationForeignKeyArityMismatch(
        string $modelClass,
        string $property,
        string $keyKind,
        int $expected,
        int $actual,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" declares a %s with %d column(s) but the referenced parent key has %d column(s); the arities must match',
                $modelClass,
                $property,
                $keyKind,
                $actual,
                $expected,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromRelationForeignKeyMapMissingParentColumn(
        string $modelClass,
        string $property,
        string $keyKind,
        string $parentColumn,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" declares a map-form %s but does not provide an entry for parent column "%s"',
                $modelClass,
                $property,
                $keyKind,
                $parentColumn,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $relationClass
     *
     * @codeCoverageIgnore
     */
    public static function fromUnsupportedRelationType(
        string $modelClass,
        string $property,
        string $relationClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation "%s" on property "%s" is not one of the built-in relation types supported by this Engine release',
                $modelClass,
                $relationClass,
                $property,
            ),
        );
    }

    public static function fromInvalidModelClassViaResolver(): self
    {
        return new self(
            message: 'Invalid model class supplied to the #[Model] attribute: type must be a class',
        );
    }

    /**
     * @param class-string $modelClass
     *
     * @codeCoverageIgnore
     */
    public static function fromPolymorphicRelationInFixedTargetPath(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Polymorphic relation "%s::$%s" reached a code path that only supports fixed-target relations; this indicates a metadata-processing bug',
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromMorphTypeMapEntryInvalid(
        string $modelClass,
        string $property,
        string $alias,
        string $mappedClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": polymorphic relation on property "%s" has typeMap entry "%s" pointing at "%s", which does not exist or is not a non-abstract class',
                $modelClass,
                $property,
                $alias,
                $mappedClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromMorphTypeMapEntryNotAModel(
        string $modelClass,
        string $property,
        string $alias,
        string $mappedClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": polymorphic relation on property "%s" has typeMap entry "%s" pointing at "%s", which is missing the #[Table] attribute and cannot be used as a morph target',
                $modelClass,
                $property,
                $alias,
                $mappedClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromMorphTypeValueUnresolvable(
        string $modelClass,
        string $property,
        string $typeValue,
    ): self {
        return new self(
            message: \sprintf(
                'Polymorphic relation "%s::$%s" cannot resolve type value "%s" to a target class (not in typeMap and not a loadable class-string)',
                $modelClass,
                $property,
                $typeValue,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromMorphToPropertyMustBeObject(
        string $modelClass,
        string $property,
        string $declaredType,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": #[MorphTo] property "%s" declares type "%s" but must be typed as "object" (or nullable "?object") since the concrete target is resolved at runtime',
                $modelClass,
                $property,
                $declaredType,
            ),
        );
    }

    public static function fromAggregateEntityCycle(): self
    {
        return new self(
            message: 'Aggregate save cannot resolve a stable ordering: two or more attached instances reference each other, forming a cycle at the instance level',
        );
    }

    public static function fromAggregateCrossConnection(
        string $modelClass,
        string $path,
        string $declaredConnection,
    ): self {
        return new self(
            message: \sprintf(
                'Aggregate save cannot include entity "%s" at path "%s": model declares connection "%s" but the aggregate is being saved on a different connection',
                $modelClass,
                $path === ''
                    ? '(root)'
                    : $path,
                $declaredConnection,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateUnknownRelation(
        string $modelClass,
        string $property,
        string $relation,
    ): self {
        return new self(
            message: \sprintf(
                'Relation aggregate on "%s::$%s" references relation "%s" which is not declared on the model',
                $modelClass,
                $property,
                $relation,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateOnMorphTo(
        string $modelClass,
        string $property,
        string $relation,
    ): self {
        return new self(
            message: \sprintf(
                'Relation aggregate on "%s::$%s" targets MorphTo relation "%s": MorphTo aggregates are not supported because the target class is only known at hydration time',
                $modelClass,
                $property,
                $relation,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateMissingColumn(
        string $modelClass,
        string $property,
        string $function,
    ): self {
        return new self(
            message: \sprintf(
                'Relation aggregate on "%s::$%s" using function "%s" requires a target column',
                $modelClass,
                $property,
                $function,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateUnexpectedColumn(
        string $modelClass,
        string $property,
        string $function,
    ): self {
        return new self(
            message: \sprintf(
                'Relation aggregate on "%s::$%s" using function "%s" does not accept a target column',
                $modelClass,
                $property,
                $function,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateNonNumericSlot(
        string $modelClass,
        string $property,
        ?string $type,
    ): self {
        return new self(
            message: \sprintf(
                'Relation aggregate on "%s::$%s" must be a nullable int|float property, got "%s"',
                $modelClass,
                $property,
                $type ?? 'mixed',
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateNotNullableSlot(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Relation aggregate on "%s::$%s" must be nullable; aggregates read as null when the queryable does not populate them',
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateDuplicateAlias(
        string $modelClass,
        string $property,
        string $existingProperty,
        string $alias,
    ): self {
        return new self(
            message: \sprintf(
                'Relation aggregate on "%s::$%s" collides with existing aggregate on "$%s": both resolve to alias "%s"',
                $modelClass,
                $property,
                $existingProperty,
                $alias,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateOnMorphToViaQueryable(
        string $modelClass,
        string $relation,
        string $method,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot call %s() on "%s::$%s": MorphTo aggregates are not supported because the target class is only known at hydration time',
                $method,
                $modelClass,
                $relation,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromRelationCountDistinctOnCompositeKey(
        string $modelClass,
        string $relation,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot count distinct "%s" on "%s": the related model has a composite primary key',
                $relation,
                $modelClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateNoDeclaredSlot(
        string $modelClass,
        string $relation,
        string $alias,
        string $attribute,
    ): self {
        return new self(
            message: \sprintf(
                'No relation aggregate declared on "%s" accepts alias "%s" for relation "%s"; add a #[%s] property or pass an explicit alias matching an existing one',
                $modelClass,
                $alias,
                $relation,
                $attribute,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateCallbackSignature(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Relation aggregate callback on "%s::$%s" must take a RelationSubqueryInterface as its first, non-variadic parameter',
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateUnknownSlot(
        string $modelClass,
        string $property,
        string $method,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot call %s() for "%s::$%s": the property has no relation aggregate attribute',
                $method,
                $modelClass,
                $property,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateMissingArgument(
        string $modelClass,
        string $property,
        string $argument,
    ): self {
        return new self(
            message: \sprintf(
                'Relation aggregate "%s::$%s" requires argument "%s" for its callback',
                $modelClass,
                $property,
                $argument,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromAggregateUnknownArgument(
        string $modelClass,
        string $property,
        string $argument,
    ): self {
        return new self(
            message: \sprintf(
                'Relation aggregate "%s::$%s" got argument "%s", which its callback does not accept; pass callback arguments by name',
                $modelClass,
                $property,
                $argument,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromSearchTextUnknownSource(
        string $modelClass,
        string $property,
        string $source,
    ): self {
        return new self(
            message: \sprintf(
                '#[SearchText] on "%s::$%s" lists source "%s", which is not a property of the model',
                $modelClass,
                $property,
                $source,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromInvalidPivotClass(
        string $modelClass,
        string $property,
        string $pivotClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" references pivot "%s" which does not exist or is not a non-abstract class',
                $modelClass,
                $property,
                $pivotClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $pivotClass
     */
    public static function fromPivotClassNotAModel(
        string $modelClass,
        string $property,
        string $pivotClass,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" references pivot "%s" which is not a model (missing #[Table] attribute)',
                $modelClass,
                $property,
                $pivotClass,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     * @param class-string $pivotClass
     */
    public static function fromPivotTableMismatch(
        string $modelClass,
        string $property,
        string $pivotClass,
        string $pivotTable,
        string $table,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" uses table "%s", but its pivot "%s" maps to table "%s"',
                $modelClass,
                $property,
                $table,
                $pivotClass,
                $pivotTable,
            ),
        );
    }

    /**
     * @param class-string $modelClass
     */
    public static function fromPivotTableRequired(
        string $modelClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid model class "%s": relation on property "%s" needs a pivot table; set table: or a pivot model with pivot:',
                $modelClass,
                $property,
            ),
        );
    }

    public static function fromRelationRequiresPivot(
        string $relatedClass,
        string $operation,
    ): self {
        return new self(
            message: \sprintf(
                'Relation to "%s" does not support %s; only loaded belongs-to-many and morph-to-many relations do',
                $relatedClass,
                $operation,
            ),
        );
    }

    /**
     * @param class-string $relatedClass
     */
    public static function fromRelationWithoutPivotModel(
        string $relatedClass,
    ): self {
        return new self(
            message: \sprintf(
                'Relation to "%s" has no pivot model; declare one with pivot: on the relation attribute to read or write pivot values',
                $relatedClass,
            ),
        );
    }

    /**
     * @param class-string $pivotClass
     */
    public static function fromInvalidPivotProperty(
        string $pivotClass,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Pivot value "%s" is not a writable column on pivot "%s"; key columns are set by the relation',
                $property,
                $pivotClass,
            ),
        );
    }

    /**
     * @param class-string $relatedClass
     */
    public static function fromInvalidRelationKey(
        string $relatedClass,
        string $expected,
        string $actual,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid key for relation item "%s": expected %s, got %s',
                $relatedClass,
                $expected,
                $actual,
            ),
        );
    }
}
