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

namespace Tuxxedo\Database\Query\Dialect\Pgsql;

use PgSql\Connection;
use Tuxxedo\Database\Query\Dialect\DialectInterface;
use Tuxxedo\Database\Query\Dialect\NativeColumnTypeParserInterface;
use Tuxxedo\Database\Query\FullText\FullText;
use Tuxxedo\Database\Query\Parser\StatementParserResult;
use Tuxxedo\Database\Query\Parser\StatementParserResultInterface;
use Tuxxedo\Database\Query\Statement\Condition\ConditionOperator;
use Tuxxedo\Database\Query\Statement\Lock\LockMode;
use Tuxxedo\Database\Query\Statement\Lock\LockWait;
use Tuxxedo\Database\Query\Statement\Order\OrderDirection;
use Tuxxedo\Database\Query\Statement\Table\Column\AbstractColumn;
use Tuxxedo\Database\Query\Statement\Table\Column\BlobColumn;
use Tuxxedo\Database\Query\Statement\Table\Column\ColumnInterface;
use Tuxxedo\Database\Query\Statement\Table\Column\DateTimeColumn;
use Tuxxedo\Database\Query\Statement\Table\Column\DoubleColumn;
use Tuxxedo\Database\Query\Statement\Table\Column\JsonColumn;
use Tuxxedo\Database\Query\Statement\Table\Column\TinyIntegerColumn;
use Tuxxedo\Database\Query\Statement\Table\Column\UuidColumn;
use Tuxxedo\Database\Query\Statement\Table\Operation\AddColumn;
use Tuxxedo\Database\Query\Statement\Table\Operation\AddForeignKey;
use Tuxxedo\Database\Query\Statement\Table\Operation\AddFullTextIndex;
use Tuxxedo\Database\Query\Statement\Table\Operation\AddIndex;
use Tuxxedo\Database\Query\Statement\Table\Operation\AddPrimaryKey;
use Tuxxedo\Database\Query\Statement\Table\Operation\AddUnique;
use Tuxxedo\Database\Query\Statement\Table\Operation\ChangeColumn;
use Tuxxedo\Database\Query\Statement\Table\Operation\DropColumn;
use Tuxxedo\Database\Query\Statement\Table\Operation\DropForeignKey;
use Tuxxedo\Database\Query\Statement\Table\Operation\DropIndex;
use Tuxxedo\Database\Query\Statement\Table\Operation\DropPrimaryKey;
use Tuxxedo\Database\Query\Statement\Table\Operation\DropUnique;
use Tuxxedo\Database\Query\Statement\Table\Operation\RenameColumn;
use Tuxxedo\Database\Query\Statement\Table\Operation\RenameTable;
use Tuxxedo\Database\Query\Statement\Window\WindowFunction;
use Tuxxedo\Database\SqlException;

class PgsqlDialect implements DialectInterface
{
    public private(set) array $quotations = [
        '\'',
        '"',
    ];

    /**
     * @param (\Closure(): Connection)|null $connection
     */
    public function __construct(
        private readonly ?\Closure $connection = null,
        private readonly bool $usePositionalPlaceholders = false,
    ) {
    }

    public function placeholder(
        int $position,
    ): string {
        if ($this->usePositionalPlaceholders) {
            return '?';
        }

        return '$' . $position;
    }

    public function identifier(
        string $name,
    ): string {
        if ($this->connection === null) {
            return '"' . \str_replace('"', '""', $name) . '"';
        }

        $quotedName = \pg_escape_identifier(
            ($this->connection)(),
            $name,
        );

        if ($quotedName === false) {
            // @codeCoverageIgnoreStart
            throw SqlException::fromCannotEscapeIdentifier(
                name: $name,
            );
            // @codeCoverageIgnoreEnd
        }

        return $quotedName;
    }

    public function qualifiedIdentifier(
        string $name,
    ): string {
        return \join(
            '.',
            \array_map(
                fn (string $segment): string => $this->identifier($segment),
                \explode('.', $name),
            ),
        );
    }

    public function nativeColumnType(
        ColumnInterface $column,
    ): ?string {
        if ($column instanceof BlobColumn) {
            return 'BYTEA';
        }

        if ($column instanceof DateTimeColumn) {
            return 'TIMESTAMP';
        }

        if ($column instanceof DoubleColumn) {
            return 'DOUBLE PRECISION';
        }

        if ($column instanceof JsonColumn) {
            return 'JSONB';
        }

        if ($column instanceof TinyIntegerColumn) {
            return 'SMALLINT';
        }

        if ($column instanceof UuidColumn) {
            return 'UUID';
        }

        return null;
    }

    public function nativeColumnTypeParser(): NativeColumnTypeParserInterface
    {
        return new PgsqlNativeColumnTypeParser();
    }

    public function autoIncrementClause(): string
    {
        return 'GENERATED ALWAYS AS IDENTITY PRIMARY KEY';
    }

    public function interpretBoolean(
        mixed $value,
    ): bool {
        if (\is_string($value)) {
            return $value === 't' || $value === '1';
        }

        return (bool) $value;
    }

    public function conditionOperator(
        ConditionOperator $operator,
    ): string {
        return match ($operator) {
            ConditionOperator::LIKE => 'ILIKE',
            ConditionOperator::NOT_LIKE => 'NOT ILIKE',
            default => $operator->value,
        };
    }

    public function orderTerm(
        string $expression,
        OrderDirection $direction,
    ): string {
        return $expression . ' ' . $direction->name . ' NULLS LAST';
    }

    public function windowFunction(
        WindowFunction $function,
        array $arguments,
    ): string {
        return $function->value . '(' . \join(', ', $arguments) . ')';
    }

    public function startsWith(
        string $subject,
        string $prefix,
    ): string {
        return $subject . ' ILIKE (REPLACE(REPLACE(REPLACE(CAST(' . $prefix . " AS TEXT), '!', '!!'), '%', '!%'), '_', '!_') || '%') ESCAPE '!'";
    }

    public function lockingClause(
        LockMode $mode,
        LockWait $wait,
    ): string {
        $clause = 'FOR ' . $mode->name;

        if ($wait === LockWait::NOWAIT) {
            $clause .= ' NOWAIT';
        } elseif ($wait === LockWait::SKIP_LOCKED) {
            $clause .= ' SKIP LOCKED';
        }

        return $clause;
    }

    public function fullTextCondition(
        array $columns,
        array $terms,
    ): string {
        if ($terms === []) {
            return '1 = 0';
        }

        return \sprintf(
            '%s @@ to_tsquery(\'simple\', \'%s\')',
            $this->fullTextVector(
                \array_map(
                    fn (string $column): string => $this->qualifiedIdentifier($column),
                    $columns,
                ),
            ),
            \join(
                ' & ',
                \array_map(
                    static fn (string $term): string => $term . ':*',
                    $terms,
                ),
            ),
        );
    }

    public function fullTextRelevance(
        string $column,
        array $terms,
    ): array {
        $identifier = $this->qualifiedIdentifier($column);
        $padded = '(\' \' || ' . $identifier . ' || \' \')';
        $leading = '(\' \' || ' . $identifier . ')';
        $scores = [];

        foreach ($terms as $term) {
            $scores[] = \sprintf(
                'CASE WHEN %1$s LIKE \'%% %3$s %%\' THEN 2 WHEN %2$s LIKE \'%% %3$s%%\' THEN 1 ELSE 0 END',
                $padded,
                $leading,
                $term,
            );

            $scores[] = \sprintf(
                'CASE WHEN %1$s LIKE \'%2$s%%\' THEN 1 ELSE 0 END',
                $identifier,
                $term,
            );
        }

        return [
            'score' => \sizeof($scores) > 0
                ? '(' . \join(' + ', $scores) . ')'
                : '0',
            'length' => 'CHAR_LENGTH(' . $identifier . ')',
        ];
    }

    public function createFullTextIndex(
        string $table,
        string $name,
        array $columns,
    ): array {
        return [
            new StatementParserResult(
                sql: \sprintf(
                    'CREATE INDEX %s ON %s USING GIN (%s)',
                    $this->identifier($name),
                    $this->identifier($table),
                    $this->fullTextVector(
                        \array_map(
                            fn (string $column): string => $this->identifier($column),
                            $columns,
                        ),
                    ),
                ),
            ),
        ];
    }

    public function indexExists(
        string $table,
        string $name,
    ): StatementParserResultInterface {
        return new StatementParserResult(
            sql: 'SELECT EXISTS(SELECT 1 FROM pg_catalog.pg_indexes WHERE schemaname = current_schema() AND tablename = :table AND indexname = :name)',
            parameters: [
                'table' => $table,
                'name' => $name,
            ],
        );
    }

    public function alterTable(
        string $table,
        array $operations,
    ): array {
        if ($operations === []) {
            return [];
        }

        $tableId = $this->identifier($table);
        $statements = [];

        foreach ($operations as $operation) {
            if ($operation instanceof AddColumn) {
                $statements[] = \sprintf(
                    'ALTER TABLE %s ADD COLUMN %s',
                    $tableId,
                    $operation->column->toSql($this),
                );

                continue;
            }

            if ($operation instanceof DropColumn) {
                $statements[] = \sprintf(
                    'ALTER TABLE %s DROP COLUMN%s %s',
                    $tableId,
                    $operation->ifExists
                        ? ' IF EXISTS'
                        : '',
                    $this->identifier($operation->name),
                );

                continue;
            }

            if ($operation instanceof RenameColumn) {
                $statements[] = \sprintf(
                    'ALTER TABLE %s RENAME COLUMN %s TO %s',
                    $tableId,
                    $this->identifier($operation->from),
                    $this->identifier($operation->to),
                );

                continue;
            }

            if ($operation instanceof ChangeColumn) {
                foreach ($this->compileChangeColumn($tableId, $operation) as $statement) {
                    $statements[] = $statement;
                }

                continue;
            }

            if ($operation instanceof RenameTable) {
                $statements[] = \sprintf(
                    'ALTER TABLE %s RENAME TO %s',
                    $tableId,
                    $this->identifier($operation->newName),
                );

                continue;
            }

            if ($operation instanceof AddIndex) {
                $statements[] = \sprintf(
                    'CREATE INDEX %s ON %s (%s)',
                    $this->identifier($operation->name ?? self::defaultIndexName($table, $operation->columns)),
                    $tableId,
                    $this->joinColumns($operation->columns),
                );

                continue;
            }

            if ($operation instanceof AddFullTextIndex) {
                $fullTextStatements = $this->createFullTextIndex(
                    table: $table,
                    name: FullText::indexName(
                        table: $table,
                        columns: $operation->columns,
                    ),
                    columns: $operation->columns,
                );

                foreach ($fullTextStatements as $fullTextStatement) {
                    $statements[] = $fullTextStatement->sql;
                }

                continue;
            }

            if ($operation instanceof DropIndex) {
                $statements[] = 'DROP INDEX ' . $this->identifier($operation->name);

                continue;
            }

            if ($operation instanceof AddUnique) {
                $statements[] = \sprintf(
                    'ALTER TABLE %s ADD CONSTRAINT %s UNIQUE (%s)',
                    $tableId,
                    $this->identifier($operation->name ?? self::defaultUniqueName($table, $operation->columns)),
                    $this->joinColumns($operation->columns),
                );

                continue;
            }

            if ($operation instanceof DropUnique) {
                $statements[] = \sprintf(
                    'ALTER TABLE %s DROP CONSTRAINT %s',
                    $tableId,
                    $this->identifier($operation->name),
                );

                continue;
            }

            if ($operation instanceof AddForeignKey) {
                $clause = \sprintf(
                    'ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (%s)',
                    $tableId,
                    $this->identifier($operation->name ?? self::defaultForeignKeyName($table, $operation->columns)),
                    $this->joinColumns($operation->columns),
                    $this->identifier($operation->referencedTable),
                    $this->joinColumns($operation->referencedColumns),
                );

                if ($operation->onDelete !== null) {
                    $clause .= ' ON DELETE ' . $operation->onDelete->value;
                }

                if ($operation->onUpdate !== null) {
                    $clause .= ' ON UPDATE ' . $operation->onUpdate->value;
                }

                $statements[] = $clause;

                continue;
            }

            if ($operation instanceof DropForeignKey) {
                $statements[] = \sprintf(
                    'ALTER TABLE %s DROP CONSTRAINT %s',
                    $tableId,
                    $this->identifier($operation->name),
                );

                continue;
            }

            if ($operation instanceof AddPrimaryKey) {
                $statements[] = \sprintf(
                    'ALTER TABLE %s ADD PRIMARY KEY (%s)',
                    $tableId,
                    $this->joinColumns($operation->columns),
                );

                continue;
            }

            if ($operation instanceof DropPrimaryKey) {
                $statements[] = \sprintf(
                    'ALTER TABLE %s DROP CONSTRAINT %s',
                    $tableId,
                    $this->identifier($table . '_pkey'),
                );

                continue;
            }

            throw SqlException::fromUnsupportedAlterOperation(
                dialect: self::class,
                operation: $operation::class,
            );
        }

        $results = [];

        foreach ($statements as $sql) {
            $results[] = new StatementParserResult(
                sql: $sql,
            );
        }

        return $results;
    }

    public function tableExists(
        string $table,
    ): StatementParserResultInterface {
        return new StatementParserResult(
            sql: 'SELECT EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = :table)',
            parameters: [
                'table' => $table,
            ],
        );
    }

    public function columnExists(
        string $table,
        string $column,
    ): StatementParserResultInterface {
        return new StatementParserResult(
            sql: 'SELECT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = :table AND column_name = :column)',
            parameters: [
                'table' => $table,
                'column' => $column,
            ],
        );
    }

    public function listDatabases(): StatementParserResultInterface
    {
        return new StatementParserResult(
            sql: 'SELECT datname FROM pg_database WHERE NOT datistemplate ORDER BY datname',
        );
    }

    public function listTables(): StatementParserResultInterface
    {
        return new StatementParserResult(
            sql: 'SELECT tablename FROM pg_catalog.pg_tables WHERE schemaname = current_schema() ORDER BY tablename',
        );
    }

    public function listIndexes(
        string $table,
    ): StatementParserResultInterface {
        return new StatementParserResult(
            sql: 'SELECT ' .
                'ic.relname AS index_name, ' .
                'a.attname AS column_name, ' .
                'CASE WHEN ix.indisunique THEN 1 ELSE 0 END AS is_unique, ' .
                'CASE WHEN ix.indisprimary THEN 1 ELSE 0 END AS is_primary, ' .
                'ord.ordinality AS column_position ' .
                'FROM pg_catalog.pg_class t ' .
                'INNER JOIN pg_catalog.pg_namespace n ON n.oid = t.relnamespace ' .
                'INNER JOIN pg_catalog.pg_index ix ON ix.indrelid = t.oid ' .
                'INNER JOIN pg_catalog.pg_class ic ON ic.oid = ix.indexrelid ' .
                'INNER JOIN LATERAL unnest(ix.indkey) WITH ORDINALITY AS ord(attnum, ordinality) ON TRUE ' .
                'INNER JOIN pg_catalog.pg_attribute a ON a.attrelid = t.oid AND a.attnum = ord.attnum ' .
                'WHERE t.relkind IN (\'r\', \'p\') ' .
                'AND n.nspname = current_schema() ' .
                'AND t.relname = :table ' .
                'ORDER BY ic.relname, ord.ordinality',
            parameters: [
                'table' => $table,
            ],
        );
    }

    public function describeTable(
        string $table,
    ): StatementParserResultInterface {
        return new StatementParserResult(
            sql: 'SELECT ' .
                'a.attname AS name, ' .
                'format_type(a.atttypid, a.atttypmod) AS native_type, ' .
                'CASE WHEN a.attnotnull THEN 0 ELSE 1 END AS nullable, ' .
                'pg_get_expr(ad.adbin, ad.adrelid) AS column_default, ' .
                'CASE WHEN pk.attnum IS NOT NULL THEN 1 ELSE 0 END AS is_primary, ' .
                'CASE ' .
                'WHEN a.attidentity <> \'\' THEN 1 ' .
                'WHEN pg_get_expr(ad.adbin, ad.adrelid) LIKE \'nextval(%\' THEN 1 ' .
                'ELSE 0 ' .
                'END AS is_auto_increment ' .
                'FROM pg_catalog.pg_class t ' .
                'INNER JOIN pg_catalog.pg_namespace n ON n.oid = t.relnamespace ' .
                'INNER JOIN pg_catalog.pg_attribute a ON a.attrelid = t.oid ' .
                'LEFT JOIN pg_catalog.pg_attrdef ad ON ad.adrelid = a.attrelid AND ad.adnum = a.attnum ' .
                'LEFT JOIN (' .
                'SELECT indrelid, UNNEST(indkey) AS attnum ' .
                'FROM pg_catalog.pg_index ' .
                'WHERE indisprimary' .
                ') pk ON pk.indrelid = t.oid AND pk.attnum = a.attnum ' .
                'WHERE n.nspname = current_schema() ' .
                'AND t.relname = :table ' .
                'AND a.attnum > 0 ' .
                'AND NOT a.attisdropped ' .
                'ORDER BY a.attnum',
            parameters: [
                'table' => $table,
            ],
        );
    }

    public function listForeignKeys(
        string $table,
    ): StatementParserResultInterface {
        return new StatementParserResult(
            sql: 'SELECT ' .
                'con.conname AS constraint_name, ' .
                'a.attname AS column_name, ' .
                'ref.relname AS referenced_table, ' .
                'fa.attname AS referenced_column, ' .
                'CASE con.confupdtype ' .
                'WHEN \'a\' THEN \'NO ACTION\' ' .
                'WHEN \'r\' THEN \'RESTRICT\' ' .
                'WHEN \'c\' THEN \'CASCADE\' ' .
                'WHEN \'n\' THEN \'SET NULL\' ' .
                'WHEN \'d\' THEN \'SET DEFAULT\' ' .
                'END AS on_update, ' .
                'CASE con.confdeltype ' .
                'WHEN \'a\' THEN \'NO ACTION\' ' .
                'WHEN \'r\' THEN \'RESTRICT\' ' .
                'WHEN \'c\' THEN \'CASCADE\' ' .
                'WHEN \'n\' THEN \'SET NULL\' ' .
                'WHEN \'d\' THEN \'SET DEFAULT\' ' .
                'END AS on_delete, ' .
                'ord.ordinality AS column_position ' .
                'FROM pg_catalog.pg_constraint con ' .
                'INNER JOIN pg_catalog.pg_class t ON t.oid = con.conrelid ' .
                'INNER JOIN pg_catalog.pg_namespace n ON n.oid = t.relnamespace ' .
                'INNER JOIN pg_catalog.pg_class ref ON ref.oid = con.confrelid ' .
                'INNER JOIN LATERAL unnest(con.conkey, con.confkey) WITH ORDINALITY AS ord(local_attnum, ref_attnum, ordinality) ON TRUE ' .
                'INNER JOIN pg_catalog.pg_attribute a ON a.attrelid = con.conrelid AND a.attnum = ord.local_attnum ' .
                'INNER JOIN pg_catalog.pg_attribute fa ON fa.attrelid = con.confrelid AND fa.attnum = ord.ref_attnum ' .
                'WHERE con.contype = \'f\' ' .
                'AND n.nspname = current_schema() ' .
                'AND t.relname = :table ' .
                'ORDER BY con.conname, ord.ordinality',
            parameters: [
                'table' => $table,
            ],
        );
    }

    /**
     * @return list<string>
     *
     * @throws SqlException
     */
    private function compileChangeColumn(
        string $tableId,
        ChangeColumn $operation,
    ): array {
        $column = $operation->column;

        if (!$column instanceof AbstractColumn) {
            throw SqlException::fromUnsupportedAlterOperation(
                dialect: self::class,
                operation: ChangeColumn::class,
            );
        }

        $columnId = $this->identifier($column->name);
        $type = $this->nativeColumnType($column) ?? $column->typeString($this);

        $typeClause = \sprintf(
            'ALTER TABLE %s ALTER COLUMN %s TYPE %s',
            $tableId,
            $columnId,
            $type,
        );

        if ($operation->using !== null) {
            $typeClause .= ' USING ' . $operation->using;
        }

        $statements = [
            $typeClause,
            \sprintf(
                'ALTER TABLE %s ALTER COLUMN %s %s NOT NULL',
                $tableId,
                $columnId,
                $column->nullable
                    ? 'DROP'
                    : 'SET',
            ),
        ];

        if ($column->default !== null) {
            $statements[] = \sprintf(
                'ALTER TABLE %s ALTER COLUMN %s SET DEFAULT %s',
                $tableId,
                $columnId,
                self::renderDefault($column->default),
            );
        } else {
            $statements[] = \sprintf(
                'ALTER TABLE %s ALTER COLUMN %s DROP DEFAULT',
                $tableId,
                $columnId,
            );
        }

        return $statements;
    }

    /**
     * @param list<string> $renderedColumns
     */
    private function fullTextVector(
        array $renderedColumns,
    ): string {
        return \sprintf(
            'to_tsvector(\'simple\', %s)',
            \join(
                ' || \' \' || ',
                \array_map(
                    static fn (string $column): string => 'COALESCE(' . $column . ', \'\')',
                    $renderedColumns,
                ),
            ),
        );
    }

    /**
     * @param list<string> $columns
     */
    private function joinColumns(
        array $columns,
    ): string {
        return \join(
            ', ',
            \array_map(
                fn (string $column): string => $this->identifier($column),
                $columns,
            ),
        );
    }

    private static function renderDefault(
        string|int|float|bool $default,
    ): string {
        if (\is_bool($default)) {
            return $default
                ? 'TRUE'
                : 'FALSE';
        }

        if (\is_int($default) || \is_float($default)) {
            return (string) $default;
        }

        return "'" . \str_replace("'", "''", $default) . "'";
    }

    /**
     * @param list<string> $columns
     */
    private static function defaultIndexName(
        string $table,
        array $columns,
    ): string {
        return $table . '_' . \join('_', $columns) . '_idx';
    }

    /**
     * @param list<string> $columns
     */
    private static function defaultUniqueName(
        string $table,
        array $columns,
    ): string {
        return $table . '_' . \join('_', $columns) . '_unq';
    }

    /**
     * @param list<string> $columns
     */
    private static function defaultForeignKeyName(
        string $table,
        array $columns,
    ): string {
        return $table . '_' . \join('_', $columns) . '_fk';
    }
}
