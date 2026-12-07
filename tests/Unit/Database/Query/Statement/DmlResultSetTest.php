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

namespace Unit\Database\Query\Statement;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Database\DatabaseException;
use Tuxxedo\Database\Query\Statement\DmlResultSet;

class DmlResultSetTest extends TestCase
{
    public function testCarriesAffectedRowsAndHasNoRows(): void
    {
        $result = new DmlResultSet(
            affectedRows: 2500,
        );

        self::assertSame(2500, $result->affectedRows);
        self::assertCount(0, $result);
        self::assertSame([], \iterator_to_array($result));
        self::assertSame([], \iterator_to_array($result->fetchAll()));
        self::assertSame(0, $result->key());

        $result->next();

        self::assertFalse($result->valid());
    }

    public function testFetchThrows(): void
    {
        $this->expectException(DatabaseException::class);

        (new DmlResultSet(1))->fetch();
    }

    public function testFetchObjectThrows(): void
    {
        $this->expectException(DatabaseException::class);

        (new DmlResultSet(1))->fetchObject();
    }

    public function testFetchAssocThrows(): void
    {
        $this->expectException(DatabaseException::class);

        (new DmlResultSet(1))->fetchAssoc();
    }

    public function testFetchRowThrows(): void
    {
        $this->expectException(DatabaseException::class);

        (new DmlResultSet(1))->fetchRow();
    }

    public function testCurrentThrows(): void
    {
        $this->expectException(DatabaseException::class);

        (new DmlResultSet(1))->current();
    }
}
