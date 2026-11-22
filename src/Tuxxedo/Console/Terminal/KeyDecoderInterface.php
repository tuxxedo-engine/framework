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

namespace Tuxxedo\Console\Terminal;

use Tuxxedo\Console\Input\KeyPressInterface;

interface KeyDecoderInterface
{
    /**
     * @return list<KeyPressInterface>
     */
    public function decodeSequence(
        string $bytes,
    ): array;

    public function decodeConsoleKey(
        int $character,
        string $key,
    ): ?KeyPressInterface;
}
