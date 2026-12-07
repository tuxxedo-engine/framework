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

namespace Unit\Database\Query\Statement\Table\Column;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Database\Query\Dialect\DialectInterface;
use Tuxxedo\Database\Query\Dialect\NativeColumnTypeParserInterface;
use Tuxxedo\Database\Query\Dialect\Pgsql\PgsqlDialect;
use Tuxxedo\Database\Query\Dialect\Sqlite\SqliteDialect;
use Tuxxedo\Database\Query\Parser\StatementParserResultInterface;
use Tuxxedo\Database\Query\Statement\Condition\ConditionOperator;
use Tuxxedo\Database\Query\Statement\Lock\LockMode;
use Tuxxedo\Database\Query\Statement\Lock\LockWait;
use Tuxxedo\Database\Query\Statement\Order\OrderDirection;
use Tuxxedo\Database\Query\Statement\Table\Column\ColumnInterface;
use Tuxxedo\Database\Query\Statement\Table\Column\UuidColumn;
use Tuxxedo\Database\Query\Statement\Window\WindowFunction;

class UuidColumnTest extends TestCase
{
    public function testTypeStringUsesPgsqlNativeType(): void
    {
        $column = new UuidColumn(name: 'id');

        self::assertSame('UUID', $column->typeString(new PgsqlDialect()));
    }

    public function testTypeStringUsesSqliteNativeType(): void
    {
        $column = new UuidColumn(name: 'id');

        self::assertSame('TEXT', $column->typeString(new SqliteDialect()));
    }

    public function testTypeStringFallsBackToChar36WhenDialectHasNoNativeType(): void
    {
        $column = new UuidColumn(name: 'id');
        $dialect = $this->makeNullNativeTypeDialect();

        self::assertSame('CHAR(36)', $column->typeString($dialect));
    }

    private function makeNullNativeTypeDialect(): DialectInterface
    {
        return new class () implements DialectInterface {
            public array $quotations = [
                '\'',
            ];

            public bool $backslashEscapes = false;

            public bool $hashComments = false;

            public bool $dollarQuoting = false;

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
                return $name;
            }

            public function qualifiedIdentifier(
                string $name,
            ): string {
                return $name;
            }

            public function nativeColumnType(
                ColumnInterface $column,
            ): ?string {
                return null;
            }

            public function nativeColumnTypeParser(): NativeColumnTypeParserInterface
            {
                throw new \LogicException('not used');
            }

            public function autoIncrementClause(): string
            {
                return '';
            }

            public function filteredUpdate(
                string $table,
                string $setSql,
                string $joinSql,
                string $whereSql,
            ): string {
                return 'UPDATE ' . $table . $joinSql . ' SET ' . $setSql . $whereSql;
            }

            public function filteredDelete(
                string $table,
                string $joinSql,
                string $whereSql,
                ?int $limit,
            ): string {
                return 'DELETE FROM ' . $table . $joinSql . $whereSql . ($limit !== null ? ' LIMIT ' . $limit : '');
            }

            public function interpretBoolean(
                mixed $value,
            ): bool {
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
                return '';
            }

            public function windowFunction(
                WindowFunction $function,
                array $arguments,
            ): string {
                return '';
            }

            public function startsWith(
                string $subject,
                string $prefix,
            ): string {
                return '';
            }

            public function lockingClause(
                LockMode $mode,
                LockWait $wait,
            ): string {
                return '';
            }

            public function fullTextCondition(
                array $columns,
                array $terms,
            ): string {
                return '';
            }

            public function fullTextRelevance(
                string $column,
                array $terms,
            ): array {
                return [
                    'score' => '',
                    'length' => '',
                ];
            }

            public function createFullTextIndex(
                string $table,
                string $name,
                array $columns,
            ): array {
                return [];
            }

            public function indexExists(
                string $table,
                string $name,
            ): StatementParserResultInterface {
                throw new \LogicException('not used');
            }

            public function alterTable(
                string $table,
                array $operations,
            ): array {
                return [];
            }

            public function tableExists(
                string $table,
            ): StatementParserResultInterface {
                throw new \LogicException('not used');
            }

            public function columnExists(
                string $table,
                string $column,
            ): StatementParserResultInterface {
                throw new \LogicException('not used');
            }

            public function listDatabases(): StatementParserResultInterface
            {
                throw new \LogicException('not used');
            }

            public function listTables(): StatementParserResultInterface
            {
                throw new \LogicException('not used');
            }

            public function listIndexes(
                string $table,
            ): StatementParserResultInterface {
                throw new \LogicException('not used');
            }

            public function listForeignKeys(
                string $table,
            ): StatementParserResultInterface {
                throw new \LogicException('not used');
            }

            public function describeTable(
                string $table,
            ): StatementParserResultInterface {
                throw new \LogicException('not used');
            }
        };
    }
}
