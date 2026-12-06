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

use Tuxxedo\Database\DatabaseException;
use Tuxxedo\Database\Driver\ConnectionInterface;
use Tuxxedo\Database\Query\Statement\Lock\LockMode;
use Tuxxedo\Database\Query\Statement\Lock\LockWait;

abstract class AbstractLockBuilderIntegrationTestCase extends AbstractBuilderIntegrationTestCase
{
    private function firstName(
        ConnectionInterface $connection,
        LockMode $mode,
        LockWait $wait,
        ?int $id = null,
    ): mixed {
        $statement = $connection->select(
            table: 'users',
        );

        if ($id !== null) {
            $statement->where(
                column: 'id',
                value: $id,
            );
        }

        return $statement
            ->orderBy(
                column: 'id',
            )
            ->limit(1)
            ->lock(
                mode: $mode,
                wait: $wait,
            )
            ->execute()
            ->fetchAssoc()['name'];
    }

    /**
     * @param \Closure(ConnectionInterface $other): void $test
     */
    private function whileAliceIsLocked(
        LockMode $mode,
        \Closure $test,
    ): void {
        $this->createUsersSchema();
        $this->seedUsers();

        $other = $this->createConnection();

        $this->connection->begin();

        try {
            self::assertSame(
                'Alice',
                $this->firstName(
                    connection: $this->connection,
                    mode: $mode,
                    wait: LockWait::WAIT,
                    id: 1,
                ),
            );

            $other->begin();

            $test($other);
        } finally {
            if ($other->inTransaction()) {
                $other->rollback();
            }

            $other->close();

            $this->connection->rollback();
        }
    }

    public function testLockAppendsLockingClauseAfterLimit(): void
    {
        $sql = $this->connection->select(
            table: 'users',
        )
            ->limit(1)
            ->lock(
                wait: LockWait::SKIP_LOCKED,
            )
            ->compile()
            ->sql;

        self::assertStringEndsWith(
            'LIMIT 1 FOR UPDATE SKIP LOCKED',
            $sql,
        );
    }

    public function testLockForUpdateReturnsRowInsideTransaction(): void
    {
        $this->createUsersSchema();
        $this->seedUsers();

        $this->connection->begin();

        self::assertSame(
            'Alice',
            $this->firstName(
                connection: $this->connection,
                mode: LockMode::UPDATE,
                wait: LockWait::WAIT,
            ),
        );

        $this->connection->rollback();
    }

    public function testLockForShareReturnsRowInsideTransaction(): void
    {
        $this->createUsersSchema();
        $this->seedUsers();

        $this->connection->begin();

        self::assertSame(
            'Alice',
            $this->firstName(
                connection: $this->connection,
                mode: LockMode::SHARE,
                wait: LockWait::WAIT,
            ),
        );

        $this->connection->rollback();
    }

    public function testSkipLockedSkipsRowLockedByAnotherConnection(): void
    {
        $this->whileAliceIsLocked(
            mode: LockMode::UPDATE,
            test: function (ConnectionInterface $other): void {
                self::assertSame(
                    'Bob',
                    $this->firstName(
                        connection: $other,
                        mode: LockMode::UPDATE,
                        wait: LockWait::SKIP_LOCKED,
                    ),
                );
            },
        );
    }

    public function testNowaitFailsOnRowLockedByAnotherConnection(): void
    {
        $this->whileAliceIsLocked(
            mode: LockMode::UPDATE,
            test: function (ConnectionInterface $other): void {
                $this->expectException(DatabaseException::class);

                $this->firstName(
                    connection: $other,
                    mode: LockMode::UPDATE,
                    wait: LockWait::NOWAIT,
                    id: 1,
                );
            },
        );
    }

    public function testShareLocksDoNotBlockEachOther(): void
    {
        $this->whileAliceIsLocked(
            mode: LockMode::SHARE,
            test: function (ConnectionInterface $other): void {
                self::assertSame(
                    'Alice',
                    $this->firstName(
                        connection: $other,
                        mode: LockMode::SHARE,
                        wait: LockWait::NOWAIT,
                        id: 1,
                    ),
                );
            },
        );
    }
}
