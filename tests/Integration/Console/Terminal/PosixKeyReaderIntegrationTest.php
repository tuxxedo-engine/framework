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

namespace Integration\Console\Terminal;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Console\ConsoleException;
use Tuxxedo\Console\Input\Key;
use Tuxxedo\Console\Input\KeyReaderInterface;
use Tuxxedo\Console\Terminal\KeyDecoder;
use Tuxxedo\Console\Terminal\PosixKeyReader;

class PosixKeyReaderIntegrationTest extends TestCase
{
    public function testReadDecodesBytesUntilTheInputEnds(): void
    {
        $pipes = [];
        $process = $this->child(
            code: 'echo "\033[Aa\303\246";',
            pipes: $pipes,
        );

        $reader = new PosixKeyReader(
            input: $pipes[1],
            decoder: new KeyDecoder(),
            restore: static function (): void {
            },
        );

        self::assertSame(
            [
                Key::UP,
                'a',
                'æ',
            ],
            $this->readUntilEnd(
                reader: $reader,
            ),
        );

        $reader->close();
        \proc_close($process);
    }

    public function testCloseRestoresTheTerminalOnce(): void
    {
        $pipes = [];
        $process = $this->child(
            code: 'echo "a";',
            pipes: $pipes,
        );

        $restored = 0;
        $reader = new PosixKeyReader(
            input: $pipes[1],
            decoder: new KeyDecoder(),
            restore: static function () use (&$restored): void {
                $restored++;
            },
        );

        $reader->close();
        $reader->close();

        try {
            $reader->read();

            self::fail('Reading a closed key reader must throw');
        } catch (ConsoleException) {
        }

        unset($reader);

        self::assertSame(1, $restored);

        \proc_close($process);
    }

    /**
     * @param array<int, resource> $pipes
     * @return resource
     */
    private function child(
        string $code,
        array &$pipes,
    ): mixed {
        $process = \proc_open(
            [
                \PHP_BINARY,
                '-r',
                $code,
            ],
            [
                1 => [
                    'pipe',
                    'w',
                ],
            ],
            $pipes,
        );

        self::assertIsResource($process);

        return $process;
    }

    /**
     * @return list<Key|string|null>
     */
    private function readUntilEnd(
        KeyReaderInterface $reader,
    ): array {
        $keys = [];
        $deadline = \microtime(true) + 5;

        while (\microtime(true) < $deadline) {
            try {
                $batch = $reader->read();
            } catch (ConsoleException) {
                return $keys;
            }

            foreach ($batch as $press) {
                $keys[] = $press->key ?? $press->character;
            }

            \usleep(10_000);
        }

        self::fail('The key reader did not reach the end of its input');
    }
}
