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

namespace Integration\Console\Stream;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Support\Console\Terminal\StubTerminal;
use Tuxxedo\Console\Stream\PhpOutputStream;
use Tuxxedo\Console\Terminal\TerminalInterface;
use Tuxxedo\Console\Terminal\TerminalSize;
use Tuxxedo\Console\Terminal\TerminalSizeInterface;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class PhpOutputStreamEnvTest extends TestCase
{
    public function testTerminalSizeComesFromColumnsAndLines(): void
    {
        \putenv('COLUMNS=120');
        \putenv('LINES=40');

        $size = $this->memoryStream()->terminalSize();

        self::assertInstanceOf(TerminalSizeInterface::class, $size);
        self::assertSame(120, $size->columns);
        self::assertSame(40, $size->rows);
    }

    public function testTerminalSizeIsNullForNonTerminalWithoutColumnsAndLines(): void
    {
        \putenv('COLUMNS');
        \putenv('LINES');

        self::assertNull($this->memoryStream()->terminalSize());
    }

    public function testTerminalSizeIgnoresColumnsWithoutLines(): void
    {
        \putenv('COLUMNS=120');
        \putenv('LINES');

        self::assertNull($this->memoryStream()->terminalSize());
    }

    public function testTerminalSizeIgnoresNonPositiveColumns(): void
    {
        \putenv('COLUMNS=0');
        \putenv('LINES=40');

        self::assertNull($this->memoryStream()->terminalSize());
    }

    public function testTerminalSizeComesFromTerminal(): void
    {
        \putenv('COLUMNS');
        \putenv('LINES');

        $size = new TerminalSize(
            columns: 80,
            rows: 24,
        );

        self::assertSame(
            $size,
            $this->memoryStream(
                terminal: new StubTerminal(
                    size: $size,
                ),
            )->terminalSize(),
        );
    }

    public function testColumnsAndLinesWinOverTerminal(): void
    {
        \putenv('COLUMNS=120');
        \putenv('LINES=40');

        $size = $this->memoryStream(
            terminal: new StubTerminal(
                size: new TerminalSize(
                    columns: 80,
                    rows: 24,
                ),
            ),
        )->terminalSize();

        self::assertInstanceOf(TerminalSizeInterface::class, $size);
        self::assertSame(120, $size->columns);
    }

    public function testTerminalSizeIsNullAfterClose(): void
    {
        \putenv('COLUMNS');
        \putenv('LINES');

        $stream = $this->memoryStream(
            terminal: new StubTerminal(
                size: new TerminalSize(
                    columns: 80,
                    rows: 24,
                ),
            ),
        );

        $stream->close();

        self::assertNull($stream->terminalSize());
    }

    private function memoryStream(
        ?TerminalInterface $terminal = null,
    ): PhpOutputStream {
        $resource = \fopen('php://memory', 'w+');

        self::assertIsResource($resource);

        return new PhpOutputStream(
            resource: $resource,
            terminal: $terminal,
        );
    }
}
