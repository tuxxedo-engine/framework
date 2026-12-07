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

namespace Integration\Database\Query\Statement;

use Tuxxedo\Database\Query\Statement\UpdateStatement;
use Tuxxedo\Database\SqlException;

abstract class AbstractUpdateBuilderIntegrationTestCase extends AbstractWhereClauseBuilderIntegrationTestCase
{
    protected function runWhereMatch(
        \Closure $configureBuilder,
    ): bool {
        $builder = $this->connection->update(
            table: 'users',
        )
            ->set(
                column: 'email',
                value: 'sentinel@example.test',
            );

        $configureBuilder($builder);

        /** @var UpdateStatement $builder */
        return $builder->execute()->affectedRows > 0;
    }

    private function createCountersSchema(): void
    {
        $this->connection->query(
            sql: $this->schemaProvider()->countersSchemaSql(),
            native: true,
        );

        $this->connection->query(
            sql: 'INSERT INTO counters (num, ratio) VALUES (10, 1.5)',
            native: true,
        );
    }

    public function testUpdateSingleColumnAffectsOneRow(): void
    {
        $this->createUsersSchema();
        $this->seedUsers();

        $result = $this->connection->update(
            table: 'users',
        )
            ->set(
                column: 'email',
                value: 'updated@example.test',
            )
            ->where(
                column: 'name',
                value: 'Alice',
            )
            ->execute();

        self::assertSame(
            1,
            $result->affectedRows,
        );
    }

    public function testUpdateChainedSetUpdatesMultipleColumns(): void
    {
        $this->createUsersSchema();
        $this->seedUsers();

        $this->connection->update(
            table: 'users',
        )
            ->set(
                column: 'name',
                value: 'Renamed',
            )
            ->set(
                column: 'email',
                value: 'renamed@example.test',
            )
            ->where(
                column: 'id',
                value: 1,
            )
            ->execute();

        $row = $this->connection->query(
            sql: 'SELECT name, email FROM users WHERE id = 1',
            native: true,
        )->fetchAssoc();

        self::assertSame(
            'Renamed',
            $row['name'],
        );

        self::assertSame(
            'renamed@example.test',
            $row['email'],
        );
    }

    public function testUpdateNullValueIsStored(): void
    {
        $this->createUsersSchema();
        $this->seedUsers();

        $this->connection->update(
            table: 'users',
        )
            ->set(
                column: 'email',
                value: null,
            )
            ->where(
                column: 'name',
                value: 'Alice',
            )
            ->execute();

        $row = $this->connection->query(
            sql: "SELECT email FROM users WHERE name = 'Alice'",
            native: true,
        )->fetchAssoc();

        self::assertNull(
            $row['email'],
        );
    }

    public function testUpdateActuallyChangesData(): void
    {
        $this->createUsersSchema();
        $this->seedUsers();

        $this->connection->update(
            table: 'users',
        )
            ->set(
                column: 'email',
                value: 'newalice@example.test',
            )
            ->where(
                column: 'name',
                value: 'Alice',
            )
            ->execute();

        $row = $this->connection->query(
            sql: "SELECT email FROM users WHERE name = 'Alice'",
            native: true,
        )->fetchAssoc();

        self::assertSame(
            'newalice@example.test',
            $row['email'],
        );
    }

    public function testUpdateNoMatchReturnsZeroAffectedRows(): void
    {
        $this->createUsersSchema();
        $this->seedUsers();

        $result = $this->connection->update(
            table: 'users',
        )
            ->set(
                column: 'email',
                value: 'nobody@example.test',
            )
            ->where(
                column: 'name',
                value: 'nobody',
            )
            ->execute();

        self::assertSame(
            0,
            $result->affectedRows,
        );
    }

    public function testUpdateIncrementByInt(): void
    {
        $this->createCountersSchema();

        $this->connection->update(
            table: 'counters',
        )
            ->increment(
                column: 'num',
            )
            ->where(
                column: 'id',
                value: 1,
            )
            ->execute();

        $row = $this->connection->query(
            sql: 'SELECT num FROM counters WHERE id = 1',
            native: true,
        )->fetchAssoc();

        self::assertEquals(
            11,
            $row['num'],
        );
    }

    public function testUpdateIncrementByFloat(): void
    {
        $this->createCountersSchema();

        $this->connection->update(
            table: 'counters',
        )
            ->increment(
                column: 'ratio',
                amount: 2.5,
            )
            ->where(
                column: 'id',
                value: 1,
            )
            ->execute();

        $row = $this->connection->query(
            sql: 'SELECT ratio FROM counters WHERE id = 1',
            native: true,
        )->fetchAssoc();

        self::assertEquals(
            4.0,
            $row['ratio'],
        );
    }

    public function testUpdateDecrementByInt(): void
    {
        $this->createCountersSchema();

        $this->connection->update(
            table: 'counters',
        )
            ->decrement(
                column: 'num',
                amount: 3,
            )
            ->where(
                column: 'id',
                value: 1,
            )
            ->execute();

        $row = $this->connection->query(
            sql: 'SELECT num FROM counters WHERE id = 1',
            native: true,
        )->fetchAssoc();

        self::assertEquals(
            7,
            $row['num'],
        );
    }

    public function testUpdateWithCommonTableExpressionFiltersRows(): void
    {
        $this->createUsersSchema();
        $this->seedUsers();
        $this->createPostsSchema();
        $this->seedPosts();

        self::assertSame(
            2,
            $this->connection->update(
                table: 'posts',
            )
                ->set(
                    column: 'title',
                    value: 'Written by Bob',
                )
                ->with(
                    name: 'bobs',
                    query: $this->connection->select(
                        table: 'users',
                    )
                        ->select('id')
                        ->where('name', 'Bob'),
                )
                ->whereIn(
                    column: 'user_id',
                    values: $this->connection->select(
                        table: 'bobs',
                    )
                        ->select('bobs.id'),
                )
                ->execute()
                ->affectedRows,
        );
    }

    public function testUpdateWithRecursiveUpdatesSubtree(): void
    {
        $this->createNodesSchema();
        $this->seedNodes();

        self::assertSame(
            3,
            $this->connection->update(
                table: 'nodes',
            )
                ->set(
                    column: 'name',
                    value: 'moved',
                )
                ->withRecursive(
                    name: 'tree',
                    anchor: $this->connection->select(
                        table: 'nodes',
                    )
                        ->select('id')
                        ->where('id', 2),
                    recursive: $this->connection->select(
                        table: 'nodes',
                        alias: 'n',
                    )
                        ->select('n.id')
                        ->innerJoin(
                            table: 'tree',
                            first: 'tree.id',
                            second: 'n.parent_id',
                        ),
                )
                ->whereIn(
                    column: 'id',
                    values: $this->connection->select(
                        table: 'tree',
                    )
                        ->select('tree.id'),
                )
                ->execute()
                ->affectedRows,
        );
    }

    public function testUpdateSetSameColumnTwiceThrows(): void
    {
        $builder = $this->connection->update(
            table: 'users',
        )
            ->set(
                column: 'name',
                value: 'a',
            );

        $this->expectException(SqlException::class);

        $builder->set(
            column: 'name',
            value: 'b',
        );
    }

    public function testUpdateIncrementAfterSetOnSameColumnThrows(): void
    {
        $builder = $this->connection->update(
            table: 'counters',
        )
            ->set(
                column: 'num',
                value: 100,
            );

        $this->expectException(SqlException::class);

        $builder->increment(
            column: 'num',
        );
    }

    public function testUpdateSetAfterIncrementOnSameColumnThrows(): void
    {
        $builder = $this->connection->update(
            table: 'counters',
        )
            ->increment(
                column: 'num',
            );

        $this->expectException(SqlException::class);

        $builder->set(
            column: 'num',
            value: 3,
        );
    }

    public function testUpdateDecrementAfterIncrementOnSameColumnThrows(): void
    {
        $builder = $this->connection->update(
            table: 'counters',
        )
            ->increment(
                column: 'num',
            );

        $this->expectException(SqlException::class);

        $builder->decrement(
            column: 'num',
        );
    }

    public function testUpdateWithJoinOnlyUpdatesMatchingRows(): void
    {
        $this->createUsersSchema();
        $this->seedUsers();
        $this->createPostsSchema();
        $this->seedPosts();

        $result = $this->connection->update(
            table: 'users',
        )
            ->set(
                column: 'email',
                value: 'joined@example.test',
            )
            ->innerJoin(
                table: 'posts',
                first: 'posts.user_id',
                second: 'users.id',
            )
            ->where(
                column: 'posts.title',
                value: 'Post by Bob',
            )
            ->execute();

        self::assertSame(
            1,
            $result->affectedRows,
        );

        $rows = $this->connection->query(
            sql: 'SELECT name, email FROM users ORDER BY id',
            native: true,
        );

        $emails = [];

        foreach ($rows as $row) {
            $emails[] = [
                $row->properties['name'],
                $row->properties['email'],
            ];
        }

        self::assertSame(
            [
                [
                    'Alice',
                    'alice@example.test',
                ],
                [
                    'Bob',
                    'joined@example.test',
                ],
                [
                    'Charlie',
                    null,
                ],
            ],
            $emails,
        );
    }
}
