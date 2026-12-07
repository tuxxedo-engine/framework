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

namespace Tuxxedo\Database\Query\Dialect\Mysql;

use Tuxxedo\Database\Query\Dialect\DialectInterface;
use Tuxxedo\Database\Query\Dialect\NativeColumnTypeParserInterface;
use Tuxxedo\Database\Query\FullText\FullText;
use Tuxxedo\Database\Query\Parser\StatementParserResult;
use Tuxxedo\Database\Query\Parser\StatementParserResultInterface;
use Tuxxedo\Database\Query\Statement\Condition\ConditionOperator;
use Tuxxedo\Database\Query\Statement\Lock\LockMode;
use Tuxxedo\Database\Query\Statement\Lock\LockWait;
use Tuxxedo\Database\Query\Statement\Order\OrderDirection;
use Tuxxedo\Database\Query\Statement\Table\Column\BooleanColumn;
use Tuxxedo\Database\Query\Statement\Table\Column\ColumnInterface;
use Tuxxedo\Database\Query\Statement\Table\Column\EnumerationColumn;
use Tuxxedo\Database\Query\Statement\Table\Column\JsonColumn;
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

class MysqlDialect implements DialectInterface
{
    public private(set) array $quotations = [
        '\'',
        '"',
        '`',
    ];

    public private(set) bool $backslashEscapes = true;

    public private(set) bool $hashComments = true;

    public private(set) bool $dollarQuoting = false;

    public function placeholder(
        int $position,
    ): string {
        return '?';
    }

    public function literalQuestionMark(): string
    {
        return '?';
    }

    public function identifier(
        string $name,
    ): string {
        return '`' . \str_replace('`', '``', $name) . '`';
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
        if ($column instanceof BooleanColumn) {
            return 'TINYINT(1)';
        }

        if ($column instanceof JsonColumn) {
            return 'JSON';
        }

        if ($column instanceof EnumerationColumn) {
            return \sprintf(
                'ENUM(%s)',
                \join(', ', \array_map(
                    static fn (string $value): string => "'" . \str_replace("'", "''", $value) . "'",
                    $column->values,
                )),
            );
        }

        return null;
    }

    public function nativeColumnTypeParser(): NativeColumnTypeParserInterface
    {
        return new MysqlNativeColumnTypeParser();
    }

    public function autoIncrementClause(): string
    {
        return 'AUTO_INCREMENT PRIMARY KEY';
    }

    public function filteredUpdate(
        string $table,
        string $setSql,
        string $joinSql,
        string $whereSql,
    ): string {
        return \sprintf(
            'UPDATE %s%s SET %s%s',
            $this->identifier($table),
            $joinSql,
            $setSql,
            $whereSql,
        );
    }

    public function filteredDelete(
        string $table,
        string $joinSql,
        string $whereSql,
        ?int $limit,
    ): string {
        if ($limit !== null) {
            return \sprintf(
                'DELETE FROM %s%s%s LIMIT %d',
                $this->identifier($table),
                $joinSql,
                $whereSql,
                $limit,
            );
        }

        return \sprintf(
            'DELETE %1$s FROM %1$s%2$s%3$s',
            $this->identifier($table),
            $joinSql,
            $whereSql,
        );
    }

    public function interpretBoolean(
        mixed $value,
    ): bool {
        if (\is_string($value)) {
            return $value === '1';
        }

        return (bool) $value;
    }

    public function conditionOperator(
        ConditionOperator $operator,
    ): string {
        return $operator->value;
    }

    public function orderTerm(
        string $expression,
        OrderDirection $direction,
    ): string {
        return $expression . ' IS NULL, ' . $expression . ' ' . $direction->name;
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
        return $subject . ' LIKE CONCAT(REPLACE(REPLACE(REPLACE(' . $prefix . ", '!', '!!'), '%', '!%'), '_', '!_'), '%') ESCAPE '!'";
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
            'MATCH (%s) AGAINST (\'%s\' IN BOOLEAN MODE)',
            \join(
                ', ',
                \array_map(
                    fn (string $column): string => $this->qualifiedIdentifier($column),
                    $columns,
                ),
            ),
            \join(
                ' ',
                \array_map(
                    static fn (string $term): string => '+' . $term . '*',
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
        $padded = 'CONCAT(\' \', ' . $identifier . ', \' \')';
        $leading = 'CONCAT(\' \', ' . $identifier . ')';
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
                sql: 'SET SESSION innodb_ft_enable_stopword = OFF',
            ),
            new StatementParserResult(
                sql: \sprintf(
                    'CREATE FULLTEXT INDEX %s ON %s (%s)',
                    $this->identifier($name),
                    $this->identifier($table),
                    $this->joinColumns($columns),
                ),
            ),
            new StatementParserResult(
                sql: 'SET SESSION innodb_ft_enable_stopword = DEFAULT',
            ),
        ];
    }

    public function indexExists(
        string $table,
        string $name,
    ): StatementParserResultInterface {
        return new StatementParserResult(
            sql: 'SELECT EXISTS(SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = :table AND index_name = :name)',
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
        $clauses = [];
        $extra = [];

        foreach ($operations as $operation) {
            if ($operation instanceof AddColumn) {
                $clauses[] = 'ADD COLUMN ' . $operation->column->toSql($this);

                continue;
            }

            if ($operation instanceof DropColumn) {
                $clauses[] = \sprintf(
                    'DROP COLUMN%s %s',
                    $operation->ifExists
                        ? ' IF EXISTS'
                        : '',
                    $this->identifier($operation->name),
                );

                continue;
            }

            if ($operation instanceof RenameColumn) {
                $clauses[] = \sprintf(
                    'RENAME COLUMN %s TO %s',
                    $this->identifier($operation->from),
                    $this->identifier($operation->to),
                );

                continue;
            }

            if ($operation instanceof ChangeColumn) {
                $clauses[] = 'MODIFY COLUMN ' . $operation->column->toSql($this);

                continue;
            }

            if ($operation instanceof RenameTable) {
                $clauses[] = 'RENAME TO ' . $this->identifier($operation->newName);

                continue;
            }

            if ($operation instanceof AddIndex) {
                $extra[] = \sprintf(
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
                    $extra[] = $fullTextStatement->sql;
                }

                continue;
            }

            if ($operation instanceof DropIndex) {
                $extra[] = \sprintf(
                    'DROP INDEX %s ON %s',
                    $this->identifier($operation->name),
                    $tableId,
                );

                continue;
            }

            if ($operation instanceof AddUnique) {
                $clauses[] = \sprintf(
                    'ADD CONSTRAINT %s UNIQUE (%s)',
                    $this->identifier($operation->name ?? self::defaultUniqueName($table, $operation->columns)),
                    $this->joinColumns($operation->columns),
                );

                continue;
            }

            if ($operation instanceof DropUnique) {
                $clauses[] = 'DROP INDEX ' . $this->identifier($operation->name);

                continue;
            }

            if ($operation instanceof AddForeignKey) {
                $clause = \sprintf(
                    'ADD CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (%s)',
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

                $clauses[] = $clause;

                continue;
            }

            if ($operation instanceof DropForeignKey) {
                $clauses[] = 'DROP FOREIGN KEY ' . $this->identifier($operation->name);

                continue;
            }

            if ($operation instanceof AddPrimaryKey) {
                $clauses[] = \sprintf(
                    'ADD PRIMARY KEY (%s)',
                    $this->joinColumns($operation->columns),
                );

                continue;
            }

            if ($operation instanceof DropPrimaryKey) {
                $clauses[] = 'DROP PRIMARY KEY';

                continue;
            }

            throw SqlException::fromUnsupportedAlterOperation(
                dialect: self::class,
                operation: $operation::class,
            );
        }

        $statements = [];

        if ($clauses !== []) {
            $statements[] = new StatementParserResult(
                sql: \sprintf(
                    'ALTER TABLE %s %s',
                    $tableId,
                    \join(', ', $clauses),
                ),
            );
        }

        foreach ($extra as $statement) {
            $statements[] = new StatementParserResult(
                sql: $statement,
            );
        }

        return $statements;
    }

    public function tableExists(
        string $table,
    ): StatementParserResultInterface {
        return new StatementParserResult(
            sql: 'SELECT EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table)',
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
            sql: 'SELECT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column)',
            parameters: [
                'table' => $table,
                'column' => $column,
            ],
        );
    }

    public function listDatabases(): StatementParserResultInterface
    {
        return new StatementParserResult(
            sql: 'SELECT schema_name FROM information_schema.schemata ORDER BY schema_name',
        );
    }

    public function listTables(): StatementParserResultInterface
    {
        return new StatementParserResult(
            sql: 'SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name',
        );
    }

    public function listIndexes(
        string $table,
    ): StatementParserResultInterface {
        return new StatementParserResult(
            sql: 'SELECT ' .
                'index_name AS index_name, ' .
                'column_name AS column_name, ' .
                'CASE WHEN non_unique = 0 THEN 1 ELSE 0 END AS is_unique, ' .
                'CASE WHEN index_name = \'PRIMARY\' THEN 1 ELSE 0 END AS is_primary ' .
                'FROM information_schema.statistics ' .
                'WHERE table_schema = DATABASE() AND table_name = :table ' .
                'ORDER BY index_name, seq_in_index',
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
                'kcu.constraint_name AS constraint_name, ' .
                'kcu.column_name AS column_name, ' .
                'kcu.referenced_table_name AS referenced_table, ' .
                'kcu.referenced_column_name AS referenced_column, ' .
                'rc.update_rule AS on_update, ' .
                'rc.delete_rule AS on_delete ' .
                'FROM information_schema.key_column_usage kcu ' .
                'INNER JOIN information_schema.referential_constraints rc ' .
                'ON rc.constraint_schema = kcu.constraint_schema ' .
                'AND rc.constraint_name = kcu.constraint_name ' .
                'AND rc.table_name = kcu.table_name ' .
                'WHERE kcu.table_schema = DATABASE() ' .
                'AND kcu.table_name = :table ' .
                'AND kcu.referenced_table_name IS NOT NULL ' .
                'ORDER BY kcu.constraint_name, kcu.ordinal_position',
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
                'column_name AS name, ' .
                'column_type AS native_type, ' .
                'CASE WHEN is_nullable = \'YES\' THEN 1 ELSE 0 END AS nullable, ' .
                'column_default AS column_default, ' .
                'CASE WHEN column_key = \'PRI\' THEN 1 ELSE 0 END AS is_primary, ' .
                'CASE WHEN LOCATE(\'auto_increment\', extra) > 0 THEN 1 ELSE 0 END AS is_auto_increment ' .
                'FROM information_schema.columns ' .
                'WHERE table_schema = DATABASE() AND table_name = :table ' .
                'ORDER BY ordinal_position',
            parameters: [
                'table' => $table,
            ],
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
