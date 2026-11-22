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

namespace Tuxxedo\Console\Input;

interface KeyPressInterface
{
    public ?Key $key {
        get;
    }

    public ?string $character {
        get;
    }

    public function is(
        Key|string $key,
    ): bool;
}
