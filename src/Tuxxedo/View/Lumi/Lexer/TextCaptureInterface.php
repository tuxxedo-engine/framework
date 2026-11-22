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

interface TextCaptureInterface
{
    public string $directive {
        get;
    }

    public string $endDirective {
        get;
    }

    public string $endSequence {
        get;
    }

    public int $line {
        get;
    }

    /**
     * @var array<string, string>
     */
    public array $context {
        get;
    }
}
