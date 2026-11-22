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

namespace Unit\Console\Stream;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Console\Stream\MemoryOutputStream;
use Tuxxedo\Console\Terminal\TerminalSize;

class MemoryOutputStreamTest extends TestCase
{
    public function testFlushReturnsWrittenBytesAndEmptiesTheBuffer(): void
    {
        $stream = new MemoryOutputStream();

        $stream->write('one');
        $stream->write('-two');

        self::assertSame('one-two', $stream->flush());
        self::assertSame('', $stream->flush());
    }

    public function testCloseDiscardsBufferedBytes(): void
    {
        $stream = new MemoryOutputStream();

        $stream->write('one');
        $stream->close();

        self::assertSame('', $stream->flush());
    }

    public function testTerminalSizeAndTerminalFlagComeFromConstructor(): void
    {
        $size = new TerminalSize(
            columns: 80,
            rows: 24,
        );

        $stream = new MemoryOutputStream(
            isTerminal: true,
            terminalSize: $size,
        );

        self::assertTrue($stream->isTerminal);
        self::assertSame($size, $stream->terminalSize());
        self::assertFalse($stream->enableVirtualTerminal());
    }
}
