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

namespace Unit\Console\Input;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Console\Input\Key;
use Tuxxedo\Console\Input\KeyPress;

class KeyPressTest extends TestCase
{
    public function testIsMatchesTheSameKey(): void
    {
        $press = new KeyPress(
            key: Key::F5,
        );

        self::assertTrue($press->is(Key::F5));
        self::assertFalse($press->is(Key::F6));
        self::assertFalse($press->is('F5'));
    }

    public function testIsMatchesTheSameCharacter(): void
    {
        $press = new KeyPress(
            character: 'æ',
        );

        self::assertTrue($press->is('æ'));
        self::assertFalse($press->is('ø'));
        self::assertFalse($press->is(Key::ENTER));
    }

    public function testIsComparesCharactersCaseSensitively(): void
    {
        $press = new KeyPress(
            character: 'p',
        );

        self::assertFalse($press->is('P'));
    }
}
