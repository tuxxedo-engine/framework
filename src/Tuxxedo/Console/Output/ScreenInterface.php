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

use Tuxxedo\Console\ConsoleException;

interface ScreenInterface
{
    /**
     * @var list<string>
     */
    public array $diagnostics {
        get;
    }

    /**
     * @throws ConsoleException
     */
    public function enter(): void;

    /**
     * @param \Closure(OutputInterface $frame): mixed $render
     *
     * @throws ConsoleException
     */
    public function draw(
        \Closure $render,
    ): void;

    /**
     * @throws ConsoleException
     */
    public function leave(): void;
}
