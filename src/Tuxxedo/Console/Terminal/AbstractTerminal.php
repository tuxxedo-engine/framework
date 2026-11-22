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

abstract class AbstractTerminal implements TerminalInterface
{
    /**
     * @param resource $stream
     *
     * @codeCoverageIgnore
     */
    protected static function readCharacter(
        mixed $stream,
    ): ?string {
        $character = \fread($stream, 1);

        if ($character === false || $character === '') {
            return null;
        }

        $byte = \ord($character);
        $length = match (true) {
            $byte >= 0xF0 => 4,
            $byte >= 0xE0 => 3,
            $byte >= 0xC0 => 2,
            default => 1,
        };

        while (\strlen($character) < $length) {
            $next = \fread($stream, 1);

            if ($next === false || $next === '') {
                break;
            }

            $character .= $next;
        }

        return $character;
    }

    /**
     * @codeCoverageIgnore
     */
    protected static function parseSize(
        ?string $output,
    ): ?TerminalSizeInterface {
        if ($output === null || \preg_match('/^([1-9][0-9]*) ([1-9][0-9]*)$/', \trim($output), $matches) !== 1) {
            return null;
        }

        return new TerminalSize(
            columns: (int) $matches[2],
            rows: (int) $matches[1],
        );
    }
}
