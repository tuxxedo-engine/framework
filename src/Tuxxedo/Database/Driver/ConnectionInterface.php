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

namespace Tuxxedo\Database\Driver;

use Tuxxedo\Container\ContainerInterface;
use Tuxxedo\Database\Config\ConnectionConfigInterface;
use Tuxxedo\Database\ConnectionRole;
use Tuxxedo\Database\DatabaseException;
use Tuxxedo\Database\Query\Dialect\DialectInterface;
use Tuxxedo\Database\Query\Parser\StatementParserInterface;
use Tuxxedo\Database\Query\Statement\CompoundSelectStatementInterface;
use Tuxxedo\Database\Query\Statement\CountStatementInterface;
use Tuxxedo\Database\Query\Statement\DeleteStatementInterface;
use Tuxxedo\Database\Query\Statement\ExistsStatementInterface;
use Tuxxedo\Database\Query\Statement\InsertBulkStatementInterface;
use Tuxxedo\Database\Query\Statement\InsertStatementInterface;
use Tuxxedo\Database\Query\Statement\SelectStatementInterface;
use Tuxxedo\Database\Query\Statement\SubqueryRenderableInterface;
use Tuxxedo\Database\Query\Statement\Table\AlterTableStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\ColumnExistsStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\CreateTableStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\DescribeTableStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\DropTableStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\ListDatabasesStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\ListForeignKeysStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\ListIndexesStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\ListTablesStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\TableExistsStatementInterface;
use Tuxxedo\Database\Query\Statement\UpdateStatementInterface;
use Tuxxedo\Database\SqlException;

interface ConnectionInterface
{
    /**
     * @throws DatabaseException
     */
    public static function create(
        ContainerInterface $container,
        ConnectionConfigInterface $config,
    ): self;

    public string $name {
        get;
    }

    public ConnectionRole $role {
        get;
    }

    public DialectInterface $dialect {
        get;
    }

    public StatementParserInterface $statementParser {
        get;
    }

    public function getDriverInstance(): object;

    /**
     * @throws DatabaseException
     */
    public function connect(
        bool $reconnect = false,
    ): void;

    /**
     * @throws DatabaseException
     */
    public function close(): void;

    public function isConnected(): bool;

    public function ping(): bool;

    /**
     * @throws DatabaseException
     */
    public function serverVersion(): string;

    /**
     * @throws DatabaseException
     */
    public function lastInsertIdAsString(): ?string;

    /**
     * @throws DatabaseException
     */
    public function lastInsertIdAsInt(): ?int;

    /**
     * @throws DatabaseException
     */
    public function begin(): void;

    /**
     * @throws DatabaseException
     */
    public function commit(): void;

    /**
     * @throws DatabaseException
     */
    public function rollback(): void;

    public function inTransaction(): bool;

    /**
     * @param \Closure(): void $callback
     */
    public function afterCommit(
        \Closure $callback,
    ): void;

    /**
     * @template TReturn
     *
     * @param \Closure(self $connection): TReturn $transaction
     * @return TReturn
     *
     * @throws DatabaseException
     */
    public function transaction(
        \Closure $transaction,
    ): mixed;

    /**
     * @template TReturn
     *
     * @param \Closure(self $connection): TReturn $transaction
     * @return TReturn
     *
     * @throws DatabaseException
     */
    public function nestedTransaction(
        \Closure $transaction,
    ): mixed;

    /**
     * @throws DatabaseException
     */
    #[\NoDiscard]
    public function savepoint(): string;

    /**
     * @throws DatabaseException
     */
    public function releaseSavepoint(
        string $name,
    ): void;

    /**
     * @throws DatabaseException
     */
    public function rollbackToSavepoint(
        string $name,
    ): void;

    /**
     * @param array<string|int|float|bool|null|array<string|int|float|bool|null>> $parameters
     *
     * @throws DatabaseException
     * @throws SqlException
     */
    public function query(
        string $sql,
        array $parameters = [],
        bool $native = false,
    ): ResultSetInterface;

    public function select(
        string $table,
        ?string $alias = null,
    ): SelectStatementInterface;

    public function selectFrom(
        SubqueryRenderableInterface $subquery,
        string $alias,
    ): SelectStatementInterface;

    public function union(
        SubqueryRenderableInterface $first,
        SubqueryRenderableInterface $second,
        SubqueryRenderableInterface ...$others,
    ): CompoundSelectStatementInterface;

    public function unionAll(
        SubqueryRenderableInterface $first,
        SubqueryRenderableInterface $second,
        SubqueryRenderableInterface ...$others,
    ): CompoundSelectStatementInterface;

    public function insert(
        string $table,
    ): InsertStatementInterface;

    public function insertBulk(
        string $table,
    ): InsertBulkStatementInterface;

    public function update(
        string $table,
    ): UpdateStatementInterface;

    public function delete(
        string $table,
    ): DeleteStatementInterface;

    public function exists(
        string $table,
    ): ExistsStatementInterface;

    public function count(
        string $table,
    ): CountStatementInterface;

    public function createTable(
        string $table,
    ): CreateTableStatementInterface;

    public function alterTable(
        string $table,
    ): AlterTableStatementInterface;

    public function dropTable(
        string $table,
    ): DropTableStatementInterface;

    public function tableExists(
        string $table,
    ): TableExistsStatementInterface;

    public function columnExists(
        string $table,
        string $column,
    ): ColumnExistsStatementInterface;

    public function listDatabases(): ListDatabasesStatementInterface;

    public function listTables(): ListTablesStatementInterface;

    public function listIndexes(
        string $table,
    ): ListIndexesStatementInterface;

    public function listForeignKeys(
        string $table,
    ): ListForeignKeysStatementInterface;

    public function describeTable(
        string $table,
    ): DescribeTableStatementInterface;

    /**
     * @throws DatabaseException
     */
    public function switchDatabase(
        string $database,
    ): void;

    /**
     * @throws DatabaseException
     */
    public function currentDatabase(): string;
}
