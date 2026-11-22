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

namespace Support\Console\Output;

use Tuxxedo\Console\Output\ControlSequenceInterface;

class StubControlSequence implements ControlSequenceInterface
{
    public function __construct(
        private readonly string $sequence,
        private readonly bool $interactiveOnly,
    ) {
    }

    public function sequence(): string
    {
        return $this->sequence;
    }

    public function isInteractiveOnly(): bool
    {
        return $this->interactiveOnly;
    }
}
