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

namespace Unit\Console\Output;

use PHPUnit\Framework\TestCase;
use Support\Console\Stream\BufferedOutputStream;
use Tuxxedo\Console\Output\ControlSequence;
use Tuxxedo\Console\Output\DecorationMode;
use Tuxxedo\Console\Output\OutputInterface;
use Tuxxedo\Console\Output\Screen;
use Tuxxedo\Console\Output\StreamOutput;
use Tuxxedo\Console\Terminal\TerminalSize;

class ScreenTest extends TestCase
{
    public function testEnterSwitchesToAlternateScreenWhenInteractive(): void
    {
        $stream = new BufferedOutputStream(
            isTerminal: true,
        );

        $screen = new Screen(
            output: new StreamOutput(
                stream: $stream,
                decorationMode: DecorationMode::NEVER,
            ),
        );

        $screen->enter();
        $screen->leave();

        self::assertTrue($stream->virtualTerminalEnabled);
        self::assertSame(
            \join(
                '',
                [
                    ControlSequence::ALTERNATE_SCREEN_ON->value,
                    ControlSequence::CLEAR_SCREEN->value,
                    ControlSequence::CURSOR_HOME->value,
                    ControlSequence::CURSOR_HIDE->value,
                    ControlSequence::CURSOR_SHOW->value,
                    ControlSequence::ALTERNATE_SCREEN_OFF->value,
                ],
            ),
            $stream->bytes,
        );
    }

    public function testEnterTwiceAndLeaveWithoutEnterAreNoops(): void
    {
        $stream = new BufferedOutputStream(
            isTerminal: true,
        );

        $screen = new Screen(
            output: new StreamOutput(
                stream: $stream,
                decorationMode: DecorationMode::NEVER,
            ),
        );

        $screen->leave();

        self::assertSame('', $stream->bytes);

        $screen->enter();

        $entered = $stream->bytes;

        $screen->enter();

        self::assertSame($entered, $stream->bytes);

        $screen->leave();
    }

    public function testEnterAndLeaveWriteNothingWhenNotInteractive(): void
    {
        $stream = new BufferedOutputStream(
            isTerminal: false,
        );

        $screen = new Screen(
            output: new StreamOutput(
                stream: $stream,
                decorationMode: DecorationMode::NEVER,
            ),
        );

        $screen->enter();
        $screen->leave();

        self::assertSame('', $stream->bytes);
        self::assertFalse($stream->virtualTerminalEnabled);
    }

    public function testDrawRedrawsFromHomeAndClearsLineEnds(): void
    {
        $stream = new BufferedOutputStream(
            isTerminal: true,
        );

        $screen = new Screen(
            output: new StreamOutput(
                stream: $stream,
                decorationMode: DecorationMode::NEVER,
            ),
        );

        $screen->draw(
            static function (OutputInterface $frame): void {
                $frame->line('first');
                $frame->line('second');
            },
        );

        self::assertSame(
            \join(
                '',
                [
                    ControlSequence::CURSOR_HOME->value,
                    'first',
                    ControlSequence::CLEAR_TO_LINE_END->value,
                    "\r\n",
                    'second',
                    ControlSequence::CLEAR_TO_LINE_END->value,
                    ControlSequence::CLEAR_TO_SCREEN_END->value,
                ],
            ),
            $stream->bytes,
        );
    }

    public function testDrawAppendsFrameWhenNotInteractive(): void
    {
        $stream = new BufferedOutputStream(
            isTerminal: false,
        );

        $screen = new Screen(
            output: new StreamOutput(
                stream: $stream,
                decorationMode: DecorationMode::NEVER,
            ),
        );

        $screen->draw(
            static function (OutputInterface $frame): void {
                $frame->line('first');
            },
        );

        self::assertSame('first' . \PHP_EOL, $stream->bytes);
    }

    public function testFrameSeesTerminalSizeFromEnter(): void
    {
        $screen = new Screen(
            output: new StreamOutput(
                stream: new BufferedOutputStream(
                    isTerminal: true,
                    terminalSize: new TerminalSize(
                        columns: 80,
                        rows: 24,
                    ),
                ),
                decorationMode: DecorationMode::NEVER,
            ),
        );

        $columns = null;

        $screen->enter();
        $screen->draw(
            static function (OutputInterface $frame) use (&$columns): void {
                $columns = $frame->terminalSize()?->columns;
            },
        );

        $screen->leave();

        self::assertSame(80, $columns);
    }

    public function testDiagnosticsAreCollectedWhileActive(): void
    {
        $screen = new Screen(
            output: new StreamOutput(
                stream: new BufferedOutputStream(
                    isTerminal: true,
                ),
                decorationMode: DecorationMode::NEVER,
            ),
        );

        $screen->enter();

        try {
            \trigger_error('mid-frame warning', \E_USER_WARNING);
        } finally {
            $screen->leave();
        }

        self::assertSame(
            [
                'mid-frame warning',
            ],
            $screen->diagnostics,
        );
    }
}
