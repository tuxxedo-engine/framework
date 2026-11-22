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

namespace Tuxxedo\Console\Output;

use Tuxxedo\Console\Stream\MemoryOutputStream;
use Tuxxedo\Console\Terminal\TerminalSizeInterface;

class Screen implements ScreenInterface
{
    /**
     * @var list<string>
     */
    public private(set) array $diagnostics = [];

    private bool $active = false;
    private ?TerminalSizeInterface $terminalSize = null;

    public function __construct(
        private readonly OutputInterface $output,
    ) {
    }

    public function enter(): void
    {
        if ($this->active) {
            return;
        }

        $this->active = true;
        $this->diagnostics = [];

        \set_error_handler(
            function (int $errno, string $errstr): bool {
                $this->diagnostics[] = $errstr;

                return true;
            },
        );

        if (!$this->output->isInteractive) {
            return;
        }

        $this->terminalSize = $this->output->terminalSize();

        $this->output->stream->enableVirtualTerminal();
        $this->output->write(
            \join(
                '',
                [
                    ControlSequence::ALTERNATE_SCREEN_ON->value,
                    ControlSequence::CLEAR_SCREEN->value,
                    ControlSequence::CURSOR_HOME->value,
                    ControlSequence::CURSOR_HIDE->value,
                ],
            ),
        );
    }

    public function draw(
        \Closure $render,
    ): void {
        $stream = new MemoryOutputStream(
            isTerminal: $this->output->isInteractive,
            terminalSize: $this->terminalSize,
        );

        $render(
            new StreamOutput(
                stream: $stream,
                decorationMode: $this->output->decorationMode,
            ),
        );

        $frame = $stream->flush();

        if (!$this->output->isInteractive) {
            $this->output->write($frame);

            return;
        }

        $lines = \explode("\n", \str_replace("\r\n", "\n", \rtrim($frame, "\r\n")));

        $this->output->write(
            \join(
                '',
                [
                    ControlSequence::CURSOR_HOME->value,
                    \join(ControlSequence::CLEAR_TO_LINE_END->value . "\r\n", $lines),
                    ControlSequence::CLEAR_TO_LINE_END->value,
                    ControlSequence::CLEAR_TO_SCREEN_END->value,
                ],
            ),
        );
    }

    public function leave(): void
    {
        if (!$this->active) {
            return;
        }

        $this->active = false;

        \restore_error_handler();

        if (!$this->output->isInteractive) {
            return;
        }

        $this->output->write(
            \join(
                '',
                [
                    ControlSequence::CURSOR_SHOW->value,
                    ControlSequence::ALTERNATE_SCREEN_OFF->value,
                ],
            ),
        );
    }
}
