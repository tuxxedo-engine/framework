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

use Tuxxedo\Database\DatabaseException;
use Tuxxedo\Database\Query\Statement\CompoundSelectStatement;
use Tuxxedo\Database\Query\Statement\CompoundSelectStatementInterface;
use Tuxxedo\Database\Query\Statement\CountStatement;
use Tuxxedo\Database\Query\Statement\CountStatementInterface;
use Tuxxedo\Database\Query\Statement\DeleteStatement;
use Tuxxedo\Database\Query\Statement\DeleteStatementInterface;
use Tuxxedo\Database\Query\Statement\ExistsStatement;
use Tuxxedo\Database\Query\Statement\ExistsStatementInterface;
use Tuxxedo\Database\Query\Statement\InsertBulkStatement;
use Tuxxedo\Database\Query\Statement\InsertBulkStatementInterface;
use Tuxxedo\Database\Query\Statement\InsertStatement;
use Tuxxedo\Database\Query\Statement\InsertStatementInterface;
use Tuxxedo\Database\Query\Statement\SelectStatement;
use Tuxxedo\Database\Query\Statement\SelectStatementInterface;
use Tuxxedo\Database\Query\Statement\SubqueryRenderableInterface;
use Tuxxedo\Database\Query\Statement\Table\AlterTableStatement;
use Tuxxedo\Database\Query\Statement\Table\AlterTableStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\ColumnExistsStatement;
use Tuxxedo\Database\Query\Statement\Table\ColumnExistsStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\CreateTableStatement;
use Tuxxedo\Database\Query\Statement\Table\CreateTableStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\DescribeTableStatement;
use Tuxxedo\Database\Query\Statement\Table\DescribeTableStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\DropTableStatement;
use Tuxxedo\Database\Query\Statement\Table\DropTableStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\ListDatabasesStatement;
use Tuxxedo\Database\Query\Statement\Table\ListDatabasesStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\ListForeignKeysStatement;
use Tuxxedo\Database\Query\Statement\Table\ListForeignKeysStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\ListIndexesStatement;
use Tuxxedo\Database\Query\Statement\Table\ListIndexesStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\ListTablesStatement;
use Tuxxedo\Database\Query\Statement\Table\ListTablesStatementInterface;
use Tuxxedo\Database\Query\Statement\Table\TableExistsStatement;
use Tuxxedo\Database\Query\Statement\Table\TableExistsStatementInterface;
use Tuxxedo\Database\Query\Statement\UpdateStatement;

abstract class AbstractConnection implements ConnectionInterface
{
    protected string $currentDatabase = '';

    protected private(set) int $savepointCounter = 0;

    /**
     * @var list<\Closure(): void>
     */
    private array $afterCommitCallbacks = [];

    /**
     * @var array<string, int>
     */
    private array $afterCommitMarks = [];

    /**
     * @throws DatabaseException
     */
    abstract protected function isServerInTransaction(): bool;

    /**
     * @throws DatabaseException
     */
    abstract protected function beginTransaction(): void;

    /**
     * @throws DatabaseException
     */
    abstract protected function commitTransaction(): void;

    /**
     * @throws DatabaseException
     */
    abstract protected function rollbackTransaction(): void;

    protected function generateSavepointName(): string
    {
        return \sprintf(
            'sp_%s_%d',
            \spl_object_id($this),
            $this->savepointCounter++,
        );
    }

    public function begin(): void
    {
        $this->beginTransaction();

        $this->afterCommitCallbacks = [];
        $this->afterCommitMarks = [];
    }

    public function commit(): void
    {
        $this->commitTransaction();

        $callbacks = $this->afterCommitCallbacks;
        $this->afterCommitCallbacks = [];
        $this->afterCommitMarks = [];

        foreach ($callbacks as $callback) {
            $callback();
        }
    }

    public function rollback(): void
    {
        $this->rollbackTransaction();

        $this->afterCommitCallbacks = [];
        $this->afterCommitMarks = [];
    }

    public function afterCommit(
        \Closure $callback,
    ): void {
        if (!$this->inTransaction()) {
            $callback();

            return;
        }

        $this->afterCommitCallbacks[] = $callback;
    }

    #[\NoDiscard]
    public function savepoint(): string
    {
        if (!$this->inTransaction()) {
            throw DatabaseException::fromSavepointOutsideTransaction();
        }

        $name = $this->generateSavepointName();

        $this->query(
            sql: \sprintf(
                'SAVEPOINT %s',
                $name,
            ),
            native: true,
        );

        $this->afterCommitMarks[$name] = \sizeof($this->afterCommitCallbacks);

        return $name;
    }

    public function releaseSavepoint(
        string $name,
    ): void {
        $this->query(
            sql: \sprintf(
                'RELEASE SAVEPOINT %s',
                $name,
            ),
            native: true,
        );

        unset($this->afterCommitMarks[$name]);
    }

    public function rollbackToSavepoint(
        string $name,
    ): void {
        $this->query(
            sql: \sprintf(
                'ROLLBACK TO SAVEPOINT %s',
                $name,
            ),
            native: true,
        );

        if (isset($this->afterCommitMarks[$name])) {
            $this->afterCommitCallbacks = \array_slice(
                $this->afterCommitCallbacks,
                0,
                $this->afterCommitMarks[$name],
            );
        }
    }

    public function transaction(
        \Closure $transaction,
    ): mixed {
        $this->begin();

        try {
            $result = $transaction($this);

            $this->commit();

            return $result;
        } catch (\Throwable $exception) {
            if ($this->inTransaction()) {
                $this->rollback();
            }

            throw $exception;
        }
    }

    public function nestedTransaction(
        \Closure $transaction,
    ): mixed {
        if (!$this->inTransaction()) {
            return $this->transaction($transaction);
        }

        $savepoint = $this->savepoint();

        try {
            $result = $transaction($this);

            $this->releaseSavepoint($savepoint);

            return $result;
        } catch (\Throwable $exception) {
            $this->rollbackToSavepoint($savepoint);
            $this->releaseSavepoint($savepoint);

            throw $exception;
        }
    }

    public function select(
        string $table,
        ?string $alias = null,
    ): SelectStatementInterface {
        $statement = new SelectStatement(
            table: $table,
            connection: $this,
        );

        return $alias === null
            ? $statement
            : $statement->alias($alias);
    }

    public function selectFrom(
        SubqueryRenderableInterface $subquery,
        string $alias,
    ): SelectStatementInterface {
        return SelectStatement::createFromSubquery(
            subquery: $subquery,
            alias: $alias,
            connection: $this,
        );
    }

    public function union(
        SubqueryRenderableInterface $first,
        SubqueryRenderableInterface $second,
        SubqueryRenderableInterface ...$others,
    ): CompoundSelectStatementInterface {
        return (new CompoundSelectStatement(
            first: $first,
            connection: $this,
        ))
            ->union($second, ...$others);
    }

    public function unionAll(
        SubqueryRenderableInterface $first,
        SubqueryRenderableInterface $second,
        SubqueryRenderableInterface ...$others,
    ): CompoundSelectStatementInterface {
        return (new CompoundSelectStatement(
            first: $first,
            connection: $this,
        ))
            ->unionAll($second, ...$others);
    }

    public function insert(
        string $table,
    ): InsertStatementInterface {
        return new InsertStatement(
            table: $table,
            connection: $this,
        );
    }

    public function insertBulk(
        string $table,
    ): InsertBulkStatementInterface {
        return new InsertBulkStatement(
            table: $table,
            connection: $this,
        );
    }

    public function update(
        string $table,
    ): UpdateStatement {
        return new UpdateStatement(
            connection: $this,
            table: $table,
        );
    }

    public function delete(
        string $table,
    ): DeleteStatementInterface {
        return new DeleteStatement(
            table: $table,
            connection: $this,
        );
    }

    public function exists(
        string $table,
    ): ExistsStatementInterface {
        return new ExistsStatement(
            table: $table,
            connection: $this,
        );
    }

    public function count(
        string $table,
    ): CountStatementInterface {
        return new CountStatement(
            table: $table,
            connection: $this,
        );
    }

    public function createTable(
        string $table,
    ): CreateTableStatementInterface {
        return new CreateTableStatement(
            table: $table,
            connection: $this,
        );
    }

    public function alterTable(
        string $table,
    ): AlterTableStatementInterface {
        return new AlterTableStatement(
            table: $table,
            connection: $this,
        );
    }

    public function dropTable(
        string $table,
    ): DropTableStatementInterface {
        return new DropTableStatement(
            table: $table,
            connection: $this,
        );
    }

    public function tableExists(
        string $table,
    ): TableExistsStatementInterface {
        return new TableExistsStatement(
            table: $table,
            connection: $this,
        );
    }

    public function columnExists(
        string $table,
        string $column,
    ): ColumnExistsStatementInterface {
        return new ColumnExistsStatement(
            table: $table,
            column: $column,
            connection: $this,
        );
    }

    public function listDatabases(): ListDatabasesStatementInterface
    {
        return new ListDatabasesStatement(
            connection: $this,
        );
    }

    public function listTables(): ListTablesStatementInterface
    {
        return new ListTablesStatement(
            connection: $this,
        );
    }

    public function listIndexes(
        string $table,
    ): ListIndexesStatementInterface {
        return new ListIndexesStatement(
            table: $table,
            connection: $this,
        );
    }

    public function listForeignKeys(
        string $table,
    ): ListForeignKeysStatementInterface {
        return new ListForeignKeysStatement(
            table: $table,
            connection: $this,
        );
    }

    public function describeTable(
        string $table,
    ): DescribeTableStatementInterface {
        return new DescribeTableStatement(
            table: $table,
            connection: $this,
        );
    }
}
