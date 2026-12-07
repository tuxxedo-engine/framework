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

namespace Integration\Database\Driver\Pdo\Pgsql;

use Integration\Database\AbstractResultSetIntegrationTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Support\Database\DatabaseServerProbe;
use Support\Database\PdoPgsqlConnectionFactory;
use Support\Database\PgsqlSchemaProvider;
use Support\Database\RealDatabaseIntegrationSetup;
use Support\Database\SchemaProvider;
use Tuxxedo\Database\DatabaseException;
use Tuxxedo\Database\Driver\ConnectionInterface;

#[RequiresPhpExtension('pdo_pgsql')]
class PdoPgsqlResultSetIntegrationTest extends AbstractResultSetIntegrationTestCase
{
    use RealDatabaseIntegrationSetup;

    protected function realDatabaseSkipReason(): ?string
    {
        return DatabaseServerProbe::pgsqlUnavailableReason();
    }

    protected function createConnection(): ConnectionInterface
    {
        return PdoPgsqlConnectionFactory::create();
    }

    protected function schemaProvider(): SchemaProvider
    {
        return new PgsqlSchemaProvider();
    }

    public function testFetchAssocOnDmlResultSetThrowsFromEmptyResultSet(): void
    {
        $result = $this->connection->query(
            sql: "INSERT INTO users (name) VALUES ('Dave')",
            native: true,
        );

        $this->expectException(DatabaseException::class);

        $result->fetchAssoc();
    }

    public function testFetchRowOnDmlResultSetThrowsFromEmptyResultSet(): void
    {
        $result = $this->connection->query(
            sql: "INSERT INTO users (name) VALUES ('Dave')",
            native: true,
        );

        $this->expectException(DatabaseException::class);

        $result->fetchRow();
    }

    public function testFetchObjectOnDmlResultSetThrowsFromEmptyResultSet(): void
    {
        $result = $this->connection->query(
            sql: "INSERT INTO users (name) VALUES ('Dave')",
            native: true,
        );

        $this->expectException(DatabaseException::class);

        $result->fetchObject();
    }

    public function testCountOnDmlResultSetReturnsZero(): void
    {
        $result = $this->connection->query(
            sql: "INSERT INTO users (name) VALUES ('Dave')",
            native: true,
        );

        self::assertCount(
            0,
            $result,
        );
    }

    public function testNumericIsReturnedAsExactString(): void
    {
        $row = $this->connection->query(
            sql: "SELECT CAST('12345678901234567.89' AS NUMERIC(20,2)) AS big, CAST('4.50' AS NUMERIC(10,2)) AS scaled",
            native: true,
        )->fetchAssoc();

        self::assertSame('12345678901234567.89', $row['big']);
        self::assertSame('4.50', $row['scaled']);
    }
}
