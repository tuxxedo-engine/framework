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

namespace Tuxxedo\View\Lumi\Lexer;

class LexerState implements LexerStateInterface
{
    public private(set) ?TextCaptureInterface $capture = null;
    public private(set) string $captureBuffer = '';

    public function beginCapture(
        TextCaptureInterface $capture,
    ): void {
        if ($this->capture !== null) {
            throw LexerException::fromCaptureAlreadyOpen(
                directive: $capture->directive,
                line: $capture->line,
                openDirective: $this->capture->directive,
                openLine: $this->capture->line,
            );
        }

        $this->capture = $capture;
        $this->captureBuffer = '';
    }

    public function appendCapture(
        string $text,
    ): void {
        $this->captureBuffer .= $text;
    }

    public function endCapture(
        string $directive,
        int $line,
    ): string {
        if ($this->capture === null || $this->capture->endDirective !== $directive) {
            throw LexerException::fromUnexpectedEndCapture(
                directive: $directive,
                line: $line,
            );
        }

        $buffer = $this->captureBuffer;

        $this->capture = null;
        $this->captureBuffer = '';

        return $buffer;
    }

    public function reset(): void
    {
        $this->capture = null;
        $this->captureBuffer = '';
    }
}
