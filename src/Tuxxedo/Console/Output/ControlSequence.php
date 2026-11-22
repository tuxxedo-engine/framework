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

enum ControlSequence: string implements ControlSequenceInterface
{
    case CLEAR_LINE = "\r\033[2K";
    case CLEAR_TO_LINE_END = "\033[K";
    case CLEAR_TO_SCREEN_END = "\033[J";
    case CLEAR_SCREEN = "\033[2J";
    case CURSOR_HOME = "\033[H";
    case CURSOR_HIDE = "\033[?25l";
    case CURSOR_SHOW = "\033[?25h";
    case ALTERNATE_SCREEN_ON = "\033[?1049h";
    case ALTERNATE_SCREEN_OFF = "\033[?1049l";

    public function sequence(): string
    {
        return $this->value;
    }

    public function isInteractiveOnly(): bool
    {
        return true;
    }
}
