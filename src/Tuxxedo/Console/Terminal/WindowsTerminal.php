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

class WindowsTerminal extends AbstractTerminal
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
            output: self::powershell(
                statements: [
                    '[Console]::Error.Write("$([Console]::WindowHeight) $([Console]::WindowWidth)")',
                ],
                stdout: $output,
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
        return \stream_isatty($output) && \sapi_windows_vt100_support($output, true);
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
        $pipes = [];
        $process = @\proc_open(
            [
                'powershell',
                '-NoProfile',
                '-NonInteractive',
                '-Command',
                \join(
                    '; ',
                    [
                        '$encoding = New-Object System.Text.UTF8Encoding $false',
                        '[Console]::OutputEncoding = $encoding',
                        '$out = [Console]::Out',
                        'while ($true) { $key = [Console]::ReadKey($true); if ($key.Key -eq \'Enter\') { $out.Write([char] 10); $out.Flush(); break }; if ($key.Key -eq \'Backspace\') { $out.Write([char] 8); $out.Flush(); continue }; if ([int] $key.KeyChar -ge 32) { $out.Write($key.KeyChar); $out.Flush() } }',
                    ],
                ),
            ],
            [
                0 => $input,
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
            throw ConsoleException::fromHiddenInputUnavailable();
        }

        try {
            while (($key = self::readCharacter($pipes[1])) !== null) {
                yield $key;

                if ($key === "\n") {
                    return;
                }
            }
        } finally {
            \fclose($pipes[1]);
            \fclose($pipes[2]);
            \proc_close($process);
        }

        throw ConsoleException::fromHiddenInputUnavailable();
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
        if (!\stream_isatty($input)) {
            throw ConsoleException::fromKeyInputUnavailable();
        }

        $pipes = [];
        $process = @\proc_open(
            [
                'powershell',
                '-NoProfile',
                '-NonInteractive',
                '-Command',
                \join(
                    '; ',
                    [
                        '$out = [Console]::Out',
                        'while ($true) { $key = [Console]::ReadKey($true); $out.Write("$([int] $key.KeyChar) $($key.Key)" + [char] 10); $out.Flush() }',
                    ],
                ),
            ],
            [
                0 => $input,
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
            throw ConsoleException::fromKeyInputUnavailable();
        }

        return new WindowsKeyReader(
            process: $process,
            output: $pipes[1],
            errors: $pipes[2],
            decoder: new KeyDecoder(),
        );
    }

    /**
     * @param list<string> $statements
     * @param resource $stdout
     *
     * @codeCoverageIgnore
     */
    private static function powershell(
        array $statements,
        mixed $stdout,
    ): ?string {
        $pipes = [];
        $process = @\proc_open(
            [
                'powershell',
                '-NoProfile',
                '-NonInteractive',
                '-Command',
                \join('; ', $statements),
            ],
            [
                1 => $stdout,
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

        $output = \stream_get_contents($pipes[2]);

        \fclose($pipes[2]);

        if (\proc_close($process) !== 0 || $output === false) {
            return null;
        }

        return $output;
    }
}
