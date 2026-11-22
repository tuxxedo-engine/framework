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

readonly class KeyPress implements KeyPressInterface
{
    public function __construct(
        public ?Key $key = null,
        public ?string $character = null,
    ) {
    }

    public function is(
        Key|string $key,
    ): bool {
        if ($key instanceof Key) {
            return $this->key === $key;
        }

        return $this->character === $key;
    }
}
