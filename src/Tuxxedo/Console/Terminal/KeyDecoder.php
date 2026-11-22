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

use Tuxxedo\Console\Input\Key;
use Tuxxedo\Console\Input\KeyPress;
use Tuxxedo\Console\Input\KeyPressInterface;

class KeyDecoder implements KeyDecoderInterface
{
    public function decodeSequence(
        string $bytes,
    ): array {
        $keys = [];
        $offset = 0;
        $length = \strlen($bytes);

        while ($offset < $length) {
            [$key, $consumed] = $bytes[$offset] === "\033"
                ? $this->decodeEscape(
                    bytes: $bytes,
                    offset: $offset,
                )
                : $this->decodeCharacter(
                    bytes: $bytes,
                    offset: $offset,
                );

            $offset += $consumed;

            if ($key !== null) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    public function decodeConsoleKey(
        int $character,
        string $key,
    ): ?KeyPressInterface {
        $mapped = match ($key) {
            'UpArrow' => Key::UP,
            'DownArrow' => Key::DOWN,
            'LeftArrow' => Key::LEFT,
            'RightArrow' => Key::RIGHT,
            'Enter' => Key::ENTER,
            'Escape' => Key::ESCAPE,
            'Backspace' => Key::BACKSPACE,
            'Tab' => Key::TAB,
            'Delete' => Key::DELETE,
            'Insert' => Key::INSERT,
            'Home' => Key::HOME,
            'End' => Key::END,
            'PageUp' => Key::PAGE_UP,
            'PageDown' => Key::PAGE_DOWN,
            'F1' => Key::F1,
            'F2' => Key::F2,
            'F3' => Key::F3,
            'F4' => Key::F4,
            'F5' => Key::F5,
            'F6' => Key::F6,
            'F7' => Key::F7,
            'F8' => Key::F8,
            'F9' => Key::F9,
            'F10' => Key::F10,
            'F11' => Key::F11,
            'F12' => Key::F12,
            default => null,
        };

        if ($mapped !== null) {
            return new KeyPress(
                key: $mapped,
            );
        }

        if ($character < 32 || $character === 127 || ($character >= 0xD800 && $character <= 0xDFFF)) {
            return null;
        }

        return new KeyPress(
            character: \mb_chr($character, 'UTF-8'),
        );
    }

    /**
     * @return array{0: ?KeyPressInterface, 1: int}
     */
    private function decodeEscape(
        string $bytes,
        int $offset,
    ): array {
        if (\preg_match('/\G\033\[\[([A-E])/', $bytes, $matches, 0, $offset) === 1) {
            return [
                new KeyPress(
                    key: match ($matches[1]) {
                        'A' => Key::F1,
                        'B' => Key::F2,
                        'C' => Key::F3,
                        'D' => Key::F4,
                        default => Key::F5,
                    },
                ),
                \strlen($matches[0]),
            ];
        }

        if (\preg_match('/\G\033\[([\x30-\x3f]*)[\x20-\x2f]*([\x40-\x7e])/', $bytes, $matches, 0, $offset) === 1) {
            $key = $this->fromControlSequence(
                parameters: $matches[1],
                final: $matches[2],
            );

            return [
                $key !== null
                    ? new KeyPress(
                        key: $key,
                    )
                    : null,
                \strlen($matches[0]),
            ];
        }

        if (\preg_match('/\G\033O([\x40-\x7e])/', $bytes, $matches, 0, $offset) === 1) {
            $key = $this->fromSingleShift(
                final: $matches[1],
            );

            return [
                $key !== null
                    ? new KeyPress(
                        key: $key,
                    )
                    : null,
                \strlen($matches[0]),
            ];
        }

        if ($offset + 1 < \strlen($bytes) && $bytes[$offset + 1] !== "\033") {
            [$next, $consumed] = $this->decodeCharacter(
                bytes: $bytes,
                offset: $offset + 1,
            );

            if ($next?->character !== null) {
                return [
                    $next,
                    $consumed + 1,
                ];
            }
        }

        return [
            new KeyPress(
                key: Key::ESCAPE,
            ),
            1,
        ];
    }

    /**
     * @return array{0: ?KeyPressInterface, 1: int}
     */
    private function decodeCharacter(
        string $bytes,
        int $offset,
    ): array {
        $byte = \ord($bytes[$offset]);
        $key = match ($byte) {
            0x0A, 0x0D => Key::ENTER,
            0x09 => Key::TAB,
            0x08, 0x7F => Key::BACKSPACE,
            default => null,
        };

        if ($key !== null) {
            return [
                new KeyPress(
                    key: $key,
                ),
                1,
            ];
        }

        if ($byte < 0x20) {
            return [
                null,
                1,
            ];
        }

        $length = match (true) {
            $byte >= 0xF0 => 4,
            $byte >= 0xE0 => 3,
            $byte >= 0xC0 => 2,
            default => 1,
        };

        $character = \substr($bytes, $offset, $length);

        if (\strlen($character) !== $length || !\mb_check_encoding($character, 'UTF-8')) {
            return [
                null,
                1,
            ];
        }

        return [
            new KeyPress(
                character: $character,
            ),
            $length,
        ];
    }

    private function fromControlSequence(
        string $parameters,
        string $final,
    ): ?Key {
        if ($final !== '~') {
            return match ($final) {
                'A' => Key::UP,
                'B' => Key::DOWN,
                'C' => Key::RIGHT,
                'D' => Key::LEFT,
                'H' => Key::HOME,
                'F' => Key::END,
                'P' => Key::F1,
                'Q' => Key::F2,
                'R' => Key::F3,
                'S' => Key::F4,
                'Z' => Key::TAB,
                default => null,
            };
        }

        return match ((int) \explode(';', $parameters)[0]) {
            1, 7 => Key::HOME,
            2 => Key::INSERT,
            3 => Key::DELETE,
            4, 8 => Key::END,
            5 => Key::PAGE_UP,
            6 => Key::PAGE_DOWN,
            11 => Key::F1,
            12 => Key::F2,
            13 => Key::F3,
            14 => Key::F4,
            15 => Key::F5,
            17 => Key::F6,
            18 => Key::F7,
            19 => Key::F8,
            20 => Key::F9,
            21 => Key::F10,
            23 => Key::F11,
            24 => Key::F12,
            default => null,
        };
    }

    private function fromSingleShift(
        string $final,
    ): ?Key {
        return match ($final) {
            'A' => Key::UP,
            'B' => Key::DOWN,
            'C' => Key::RIGHT,
            'D' => Key::LEFT,
            'H' => Key::HOME,
            'F' => Key::END,
            'M' => Key::ENTER,
            'P' => Key::F1,
            'Q' => Key::F2,
            'R' => Key::F3,
            'S' => Key::F4,
            default => null,
        };
    }
}
