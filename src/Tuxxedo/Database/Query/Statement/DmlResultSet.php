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
use Tuxxedo\Database\Driver\ResultRowInterface;
use Tuxxedo\Database\Driver\ResultSetInterface;
use Tuxxedo\Database\Hydrator\HydratableInterface;
use Tuxxedo\Database\Hydrator\HydratorInterface;

class DmlResultSet implements ResultSetInterface
{
    public function __construct(
        public readonly int $affectedRows,
    ) {
    }

    /**
     * @template TClassName of object
     *
     * @param class-string<TClassName>|class-string<TClassName&HydratableInterface>|\Closure(mixed[] $properties): TClassName $class
     * @return \Generator<int, TClassName>
     */
    public function fetchAll(
        string|\Closure $class = ResultRowInterface::class,
        ?HydratorInterface $hydrator = null,
    ): \Generator {
        yield from [];
    }

    public function fetch(): ResultRowInterface
    {
        throw DatabaseException::fromEmptyResultSet();
    }

    /**
     * @template TClassName of object
     *
     * @param class-string<TClassName>|class-string<TClassName&HydratableInterface>|\Closure(mixed[] $properties): TClassName $class
     * @return TClassName
     */
    public function fetchObject(
        string|\Closure $class = ResultRowInterface::class,
        ?HydratorInterface $hydrator = null,
    ): object {
        throw DatabaseException::fromEmptyResultSet();
    }

    public function fetchAssoc(): array
    {
        throw DatabaseException::fromEmptyResultSet();
    }

    public function fetchRow(): array
    {
        throw DatabaseException::fromEmptyResultSet();
    }

    public function count(): int
    {
        return 0;
    }

    public function current(): ResultRowInterface
    {
        throw DatabaseException::fromEmptyResultSet();
    }

    public function key(): int
    {
        return 0;
    }

    public function next(): void
    {
    }

    public function rewind(): void
    {
    }

    public function valid(): bool
    {
        return false;
    }
}
