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
use Tuxxedo\Console\Terminal\WindowsKeyReader;

class WindowsKeyReaderIntegrationTest extends TestCase
{
    public function testReadDecodesLinesUntilTheChildEnds(): void
    {
        $reader = $this->reader(
            code: 'echo "97 "; flush(); usleep(200000); echo "A\n230 Oem3\n0 Oem4\nnot a key\n38 UpArrow\n";',
        );

        self::assertSame(
            [
                'a',
                'æ',
                Key::UP,
            ],
            $this->readUntilEnd(
                reader: $reader,
            ),
        );

        $reader->close();
    }

    public function testCloseTerminatesTheChild(): void
    {
        $pipes = [];
        $process = $this->child(
            code: 'sleep(30);',
            pipes: $pipes,
        );

        $reader = new WindowsKeyReader(
            process: $process,
            output: $pipes[1],
            errors: $pipes[2],
            decoder: new KeyDecoder(),
        );

        $started = \microtime(true);

        $reader->close();
        $reader->close();

        self::assertLessThan(10, \microtime(true) - $started);
        self::assertFalse(\is_resource($process));

        $this->expectException(ConsoleException::class);

        $reader->read();
    }

    private function reader(
        string $code,
    ): WindowsKeyReader {
        $pipes = [];
        $process = $this->child(
            code: $code,
            pipes: $pipes,
        );

        return new WindowsKeyReader(
            process: $process,
            output: $pipes[1],
            errors: $pipes[2],
            decoder: new KeyDecoder(),
        );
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
                2 => [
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
