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

readonly class TextCapture implements TextCaptureInterface
{
    /**
     * @param array<string, string> $context
     */
    public function __construct(
        public string $directive,
        public string $endDirective,
        public string $endSequence,
        public int $line,
        public array $context = [],
    ) {
    }
}
