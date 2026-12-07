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

namespace Tuxxedo\Database\Query\Statement;

use Tuxxedo\Database\DatabaseException;
use Tuxxedo\Database\Driver\ConnectionInterface;
use Tuxxedo\Database\Driver\ResultSetInterface;
use Tuxxedo\Database\Query\Dialect\DialectInterface;
use Tuxxedo\Database\SqlException;

class InsertBulkStatement extends AbstractStatement implements InsertBulkStatementInterface
{
    /**
     * @var array<string, string>
     */
    private array $columns = [];

    /**
     * @var array<string, string>
     */
    private array $columnMap = [];

    /**
     * @var int<0, max>
     */
    private int $rowCount = 0;

    private int $chunkSize = 1000;

    protected function generateSql(
        DialectInterface $dialect,
    ): string {
        return $this->generateRowsSql(
            dialect: $dialect,
            start: 0,
            end: $this->rowCount,
        );
    }

    private function generateRowsSql(
        DialectInterface $dialect,
        int $start,
        int $end,
    ): string {
        $rowPlaceholders = [];
        $quotedColumns = \array_map(
            static fn (string $column): string => $dialect->identifier($column),
            \array_values($this->columns),
        );

        for ($i = $start; $i < $end; $i++) {
            $slots = \array_map(
                static fn (string $key): string => $key . '_' . $i,
                \array_keys($this->columns),
            );

            $rowPlaceholders[] = '(' . \join(', ', $slots) . ')';
        }

        return \sprintf(
            'INSERT INTO %s (%s) VALUES %s',
            $dialect->identifier($this->table),
            \join(', ', $quotedColumns),
            \join(', ', $rowPlaceholders),
        );
    }

    /**
     * @param non-empty-array<string, string|int|float|bool|null> ...$rows
     *
     * @throws SqlException
     */
    public function values(
        array ...$rows,
    ): static {
        $expectedColumns = \array_keys($rows[0]);
        $expectedSize = \sizeof($expectedColumns);

        if (\sizeof($this->columns) > 0) {
            $expectedColumns = \array_values($this->columnMap);
            $expectedSize = \sizeof($expectedColumns);
        }

        foreach ($rows as $row) {
            $actualColumns = \array_keys($row);
            $rowSize = \sizeof($row);

            if ($rowSize !== $expectedSize) {
                throw SqlException::fromUnexpectedInsertBulkSize(
                    rows: $rowSize,
                    expectedRows: $expectedSize,
                );
            }

            if ($actualColumns !== $expectedColumns) {
                throw SqlException::fromUnexpectedInsertBulkColumns(
                    columns: $actualColumns,
                    expectedColumns: $expectedColumns,
                );
            }
        }

        if (\sizeof($this->columns) === 0) {
            foreach ($expectedColumns as $column) {
                $paramKey = 'col_' . \sizeof($this->columns);

                $this->columns[':' . $paramKey] = $column;
                $this->columnMap[$paramKey] = $column;
            }
        }

        $index = 0;
        $offset = $this->rowCount;
        $this->rowCount += \sizeof($rows);

        foreach ($rows as $row) {
            foreach ($this->columnMap as $paramKey => $originalColumn) {
                $this->parameters[$paramKey . '_' . ($offset + $index)] = $row[$originalColumn];
            }

            $index++;
        }

        return $this;
    }

    public function chunkSize(
        int $rows,
    ): static {
        if ($rows < 1) {
            throw SqlException::fromInvalidChunkSize(
                chunkSize: $rows,
            );
        }

        $this->chunkSize = $rows;

        return $this;
    }

    public function execute(
        ?ConnectionInterface $connection = null,
    ): ResultSetInterface {
        $resolvedConnection = $connection ?? $this->connection;

        if ($resolvedConnection === null) {
            throw DatabaseException::fromNoConnectionAvailable();
        }

        if ($this->rowCount <= $this->chunkSize) {
            return parent::execute($resolvedConnection);
        }

        return $resolvedConnection->nestedTransaction(
            function (ConnectionInterface $connection): ResultSetInterface {
                $affectedRows = 0;

                for ($start = 0; $start < $this->rowCount; $start += $this->chunkSize) {
                    $statement = $connection->statementParser->parse(
                        sql: $this->generateRowsSql(
                            dialect: $connection->dialect,
                            start: $start,
                            end: \min($start + $this->chunkSize, $this->rowCount),
                        ),
                        parameters: $this->parameters,
                    );

                    $affectedRows += $connection->query(
                        sql: $statement->sql,
                        parameters: \array_combine(
                            \range(1, \sizeof($statement->parameters)),
                            $statement->parameters,
                        ),
                        native: true,
                    )->affectedRows;
                }

                return new DmlResultSet(
                    affectedRows: $affectedRows,
                );
            },
        );
    }
}
