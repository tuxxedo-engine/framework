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

namespace Support\Console\Input;

use Tuxxedo\Console\Input\KeyPressInterface;
use Tuxxedo\Console\Input\KeyReaderInterface;

class ScriptedKeyReader implements KeyReaderInterface
{
    public private(set) bool $closed = false;

    /**
     * @param list<list<KeyPressInterface>> $reads
     */
    public function __construct(
        private array $reads = [],
    ) {
    }

    public function read(): array
    {
        return \array_shift($this->reads) ?? [];
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
