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

interface LexerStateInterface
{
    public ?TextCaptureInterface $capture {
        get;
    }

    public string $captureBuffer {
        get;
    }

    /**
     * @throws LexerException
     */
    public function beginCapture(
        TextCaptureInterface $capture,
    ): void;

    public function appendCapture(
        string $text,
    ): void;

    /**
     * @throws LexerException
     */
    public function endCapture(
        string $directive,
        int $line,
    ): string;

    public function reset(): void;
}
