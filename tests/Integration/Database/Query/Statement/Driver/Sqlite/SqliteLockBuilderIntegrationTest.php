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

namespace Integration\Database\Query\Statement\Driver\Sqlite;

use Integration\Database\Query\Statement\AbstractBuilderIntegrationTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Support\Database\SqliteConnectionFactory;
use Tuxxedo\Database\Driver\ConnectionInterface;
use Tuxxedo\Database\Query\Statement\Lock\LockWait;
use Tuxxedo\Database\SqlException;

#[RequiresPhpExtension('sqlite3')]
class SqliteLockBuilderIntegrationTest extends AbstractBuilderIntegrationTestCase
{
    protected function createConnection(): ConnectionInterface
    {
        return SqliteConnectionFactory::create();
    }

    public function testLockIsUnsupported(): void
    {
        $this->createUsersSchema();

        try {
            $this->connection->select(
                table: 'users',
            )
                ->lock(
                    wait: LockWait::SKIP_LOCKED,
                )
                ->execute();

            self::fail('Expected SqlException');
        } catch (SqlException $exception) {
            self::assertStringContainsString('does not support row locking', $exception->getMessage());
        }
    }
}
