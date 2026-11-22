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

class PosixTerminal extends AbstractTerminal
{
    /**
     * @param resource $output
     *
     * @codeCoverageIgnore
     */
    public function size(
        mixed $output,
    ): ?TerminalSizeInterface {
        if (!\stream_isatty($output)) {
            return null;
        }

        return self::parseSize(
            output: self::stty(
                terminal: $output,
                arguments: [
                    'size',
                ],
            ),
        );
    }

    /**
     * @param resource $output
     *
     * @codeCoverageIgnore
     */
    public function enableVirtualTerminal(
        mixed $output,
    ): bool {
        return \stream_isatty($output);
    }

    /**
     * @param resource $input
     * @return \Generator<int, string>
     *
     * @throws ConsoleException
     *
     * @codeCoverageIgnore
     */
    public function hiddenKeys(
        mixed $input,
    ): \Generator {
        $saved = self::stty(
            terminal: $input,
            arguments: [
                '-g',
            ],
        );

        if ($saved === null) {
            throw ConsoleException::fromHiddenInputUnavailable();
        }

        $raw = self::stty(
            terminal: $input,
            arguments: [
                '-echo',
                '-icanon',
                'min',
                '1',
                'time',
                '0',
            ],
        );

        if ($raw === null) {
            throw ConsoleException::fromHiddenInputUnavailable();
        }

        try {
            while (($key = self::readCharacter($input)) !== null) {
                yield $key;
            }
        } finally {
            self::stty(
                terminal: $input,
                arguments: [
                    \trim($saved),
                ],
            );
        }
    }

    /**
     * @param resource $input
     *
     * @throws ConsoleException
     *
     * @codeCoverageIgnore
     */
    public function keys(
        mixed $input,
    ): KeyReaderInterface {
        $saved = self::stty(
            terminal: $input,
            arguments: [
                '-g',
            ],
        );

        if ($saved === null) {
            throw ConsoleException::fromKeyInputUnavailable();
        }

        $raw = self::stty(
            terminal: $input,
            arguments: [
                '-echo',
                '-icanon',
                'min',
                '1',
                'time',
                '0',
            ],
        );

        if ($raw === null) {
            throw ConsoleException::fromKeyInputUnavailable();
        }

        return new PosixKeyReader(
            input: $input,
            decoder: new KeyDecoder(),
            restore: static function () use ($input, $saved): void {
                self::stty(
                    terminal: $input,
                    arguments: [
                        \trim($saved),
                    ],
                );
            },
        );
    }

    /**
     * @param resource $terminal
     * @param list<string> $arguments
     *
     * @codeCoverageIgnore
     */
    private static function stty(
        mixed $terminal,
        array $arguments,
    ): ?string {
        $pipes = [];
        $process = @\proc_open(
            [
                'stty',
                ...$arguments,
            ],
            [
                0 => $terminal,
                1 => [
                    'pipe',
                    'w',
                ],
                2 => [
                    'pipe',
                    'w',
                ],
            ],
            $pipes,
        );

        if ($process === false) {
            return null;
        }

        $output = \stream_get_contents($pipes[1]);

        \stream_get_contents($pipes[2]);

        \fclose($pipes[1]);
        \fclose($pipes[2]);

        if (\proc_close($process) !== 0 || $output === false) {
            return null;
        }

        return $output;
    }
}
