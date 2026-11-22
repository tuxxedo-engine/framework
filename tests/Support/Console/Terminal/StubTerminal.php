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

namespace Support\Console\Terminal;

use Tuxxedo\Console\ConsoleException;
use Tuxxedo\Console\Input\KeyReaderInterface;
use Tuxxedo\Console\Terminal\TerminalInterface;
use Tuxxedo\Console\Terminal\TerminalSizeInterface;

class StubTerminal implements TerminalInterface
{
    /**
     * @param list<string> $keys
     */
    public function __construct(
        private readonly ?TerminalSizeInterface $size = null,
        private readonly array $keys = [],
        private readonly bool $virtualTerminal = true,
        private readonly ?KeyReaderInterface $keyReader = null,
    ) {
    }

    public function size(
        mixed $output,
    ): ?TerminalSizeInterface {
        return $this->size;
    }

    public function enableVirtualTerminal(
        mixed $output,
    ): bool {
        return $this->virtualTerminal;
    }

    public function hiddenKeys(
        mixed $input,
    ): \Generator {
        yield from $this->keys;
    }

    public function keys(
        mixed $input,
    ): KeyReaderInterface {
        return $this->keyReader ?? throw ConsoleException::fromKeyInputUnavailable();
    }
}
