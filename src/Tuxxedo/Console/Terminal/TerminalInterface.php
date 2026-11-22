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

namespace Tuxxedo\Console\Terminal;

use Tuxxedo\Console\ConsoleException;
use Tuxxedo\Console\Input\KeyReaderInterface;

interface TerminalInterface
{
    /**
     * @param resource $output
     */
    public function size(
        mixed $output,
    ): ?TerminalSizeInterface;

    /**
     * @param resource $output
     */
    public function enableVirtualTerminal(
        mixed $output,
    ): bool;

    /**
     * @param resource $input
     * @return \Generator<int, string>
     *
     * @throws ConsoleException
     */
    public function hiddenKeys(
        mixed $input,
    ): \Generator;

    /**
     * @param resource $input
     *
     * @throws ConsoleException
     */
    public function keys(
        mixed $input,
    ): KeyReaderInterface;
}
