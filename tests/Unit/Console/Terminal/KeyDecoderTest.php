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

namespace Unit\Console\Terminal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Console\Input\Key;
use Tuxxedo\Console\Input\KeyPressInterface;
use Tuxxedo\Console\Terminal\KeyDecoder;

class KeyDecoderTest extends TestCase
{
    /**
     * @return \Generator<string, array{0: string, 1: list<Key|string>}>
     */
    public static function sequenceDataProvider(): \Generator
    {
        yield 'printable characters' => [
            'ab',
            [
                'a',
                'b',
            ],
        ];

        yield 'multibyte characters' => [
            'æøå',
            [
                'æ',
                'ø',
                'å',
            ],
        ];

        yield 'four byte character' => [
            "\u{1F600}",
            [
                '😀',
            ],
        ];

        yield 'line feed and carriage return are enter' => [
            "\n\r",
            [
                Key::ENTER,
                Key::ENTER,
            ],
        ];

        yield 'tab' => [
            "\t",
            [
                Key::TAB,
            ],
        ];

        yield 'delete and backspace bytes are backspace' => [
            "\x7f\x08",
            [
                Key::BACKSPACE,
                Key::BACKSPACE,
            ],
        ];

        yield 'other control bytes are dropped' => [
            "\x01a\x1a",
            [
                'a',
            ],
        ];

        yield 'arrows' => [
            "\033[A\033[B\033[C\033[D",
            [
                Key::UP,
                Key::DOWN,
                Key::RIGHT,
                Key::LEFT,
            ],
        ];

        yield 'application mode arrows' => [
            "\033OA\033OB\033OC\033OD",
            [
                Key::UP,
                Key::DOWN,
                Key::RIGHT,
                Key::LEFT,
            ],
        ];

        yield 'modifiers are dropped' => [
            "\033[1;5A\033[3;2~",
            [
                Key::UP,
                Key::DELETE,
            ],
        ];

        yield 'home and end' => [
            "\033[H\033[F\033OH\033OF\033[1~\033[4~\033[7~\033[8~",
            [
                Key::HOME,
                Key::END,
                Key::HOME,
                Key::END,
                Key::HOME,
                Key::END,
                Key::HOME,
                Key::END,
            ],
        ];

        yield 'editing keys' => [
            "\033[2~\033[3~\033[5~\033[6~",
            [
                Key::INSERT,
                Key::DELETE,
                Key::PAGE_UP,
                Key::PAGE_DOWN,
            ],
        ];

        yield 'F1 to F4 in single shift form' => [
            "\033OP\033OQ\033OR\033OS",
            [
                Key::F1,
                Key::F2,
                Key::F3,
                Key::F4,
            ],
        ];

        yield 'F1 to F4 in control sequence form' => [
            "\033[1;2P\033[Q\033[R\033[S",
            [
                Key::F1,
                Key::F2,
                Key::F3,
                Key::F4,
            ],
        ];

        yield 'F1 to F4 in numbered form' => [
            "\033[11~\033[12~\033[13~\033[14~",
            [
                Key::F1,
                Key::F2,
                Key::F3,
                Key::F4,
            ],
        ];

        yield 'F5 to F12' => [
            "\033[15~\033[17~\033[18~\033[19~\033[20~\033[21~\033[23~\033[24~",
            [
                Key::F5,
                Key::F6,
                Key::F7,
                Key::F8,
                Key::F9,
                Key::F10,
                Key::F11,
                Key::F12,
            ],
        ];

        yield 'F1 to F5 on the Linux console' => [
            "\033[[A\033[[B\033[[C\033[[D\033[[E",
            [
                Key::F1,
                Key::F2,
                Key::F3,
                Key::F4,
                Key::F5,
            ],
        ];

        yield 'shift tab is tab' => [
            "\033[Z",
            [
                Key::TAB,
            ],
        ];

        yield 'keypad enter' => [
            "\033OM",
            [
                Key::ENTER,
            ],
        ];

        yield 'lone escape' => [
            "\033",
            [
                Key::ESCAPE,
            ],
        ];

        yield 'two escapes' => [
            "\033\033",
            [
                Key::ESCAPE,
                Key::ESCAPE,
            ],
        ];

        yield 'escape before a control byte' => [
            "\033\t",
            [
                Key::ESCAPE,
                Key::TAB,
            ],
        ];

        yield 'alt with a character drops alt' => [
            "\033x\033æ",
            [
                'x',
                'æ',
            ],
        ];

        yield 'unknown control sequences are dropped' => [
            "\033[99~\033[?25ha",
            [
                'a',
            ],
        ];

        yield 'unknown single shift sequences are dropped' => [
            "\033Oza",
            [
                'a',
            ],
        ];

        yield 'invalid bytes are dropped' => [
            "\xff\x80a",
            [
                'a',
            ],
        ];

        yield 'truncated multibyte character is dropped' => [
            "\xc3",
            [],
        ];

        yield 'empty input' => [
            '',
            [],
        ];
    }

    /**
     * @return \Generator<string, array{0: int, 1: string, 2: Key|string|null}>
     */
    public static function consoleKeyDataProvider(): \Generator
    {
        yield 'up arrow' => [
            0,
            'UpArrow',
            Key::UP,
        ];

        yield 'down arrow' => [
            0,
            'DownArrow',
            Key::DOWN,
        ];

        yield 'left arrow' => [
            0,
            'LeftArrow',
            Key::LEFT,
        ];

        yield 'right arrow' => [
            0,
            'RightArrow',
            Key::RIGHT,
        ];

        yield 'enter' => [
            13,
            'Enter',
            Key::ENTER,
        ];

        yield 'escape' => [
            27,
            'Escape',
            Key::ESCAPE,
        ];

        yield 'backspace' => [
            8,
            'Backspace',
            Key::BACKSPACE,
        ];

        yield 'ctrl backspace' => [
            127,
            'Backspace',
            Key::BACKSPACE,
        ];

        yield 'tab' => [
            9,
            'Tab',
            Key::TAB,
        ];

        yield 'delete' => [
            0,
            'Delete',
            Key::DELETE,
        ];

        yield 'insert' => [
            0,
            'Insert',
            Key::INSERT,
        ];

        yield 'home' => [
            0,
            'Home',
            Key::HOME,
        ];

        yield 'end' => [
            0,
            'End',
            Key::END,
        ];

        yield 'page up' => [
            0,
            'PageUp',
            Key::PAGE_UP,
        ];

        yield 'page down' => [
            0,
            'PageDown',
            Key::PAGE_DOWN,
        ];

        yield 'F1' => [
            0,
            'F1',
            Key::F1,
        ];

        yield 'F2' => [
            0,
            'F2',
            Key::F2,
        ];

        yield 'F3' => [
            0,
            'F3',
            Key::F3,
        ];

        yield 'F4' => [
            0,
            'F4',
            Key::F4,
        ];

        yield 'F5' => [
            0,
            'F5',
            Key::F5,
        ];

        yield 'F6' => [
            0,
            'F6',
            Key::F6,
        ];

        yield 'F7' => [
            0,
            'F7',
            Key::F7,
        ];

        yield 'F8' => [
            0,
            'F8',
            Key::F8,
        ];

        yield 'F9' => [
            0,
            'F9',
            Key::F9,
        ];

        yield 'F10' => [
            0,
            'F10',
            Key::F10,
        ];

        yield 'F11' => [
            0,
            'F11',
            Key::F11,
        ];

        yield 'F12' => [
            0,
            'F12',
            Key::F12,
        ];

        yield 'letter' => [
            97,
            'A',
            'a',
        ];

        yield 'space' => [
            32,
            'Spacebar',
            ' ',
        ];

        yield 'danish ae' => [
            230,
            'Oem3',
            'æ',
        ];

        yield 'norwegian o slash' => [
            248,
            'Oem7',
            'ø',
        ];

        yield 'altgr character' => [
            64,
            'D2',
            '@',
        ];

        yield 'composed dead key' => [
            233,
            'E',
            'é',
        ];

        yield 'dead key press is dropped' => [
            0,
            'Oem4',
            null,
        ];

        yield 'ctrl letter is dropped' => [
            1,
            'A',
            null,
        ];

        yield 'delete character is dropped' => [
            127,
            'X',
            null,
        ];

        yield 'lone surrogate is dropped' => [
            55357,
            'Packet',
            null,
        ];
    }

    /**
     * @param list<Key|string> $expected
     */
    #[DataProvider('sequenceDataProvider')]
    public function testDecodeSequence(
        string $bytes,
        array $expected,
    ): void {
        self::assertSame(
            $expected,
            \array_map(
                self::describe(...),
                (new KeyDecoder())->decodeSequence($bytes),
            ),
        );
    }

    #[DataProvider('consoleKeyDataProvider')]
    public function testDecodeConsoleKey(
        int $character,
        string $key,
        Key|string|null $expected,
    ): void {
        $press = (new KeyDecoder())->decodeConsoleKey(
            character: $character,
            key: $key,
        );

        self::assertSame(
            $expected,
            $press !== null
                ? self::describe($press)
                : null,
        );
    }

    private static function describe(
        KeyPressInterface $press,
    ): Key|string|null {
        return $press->key ?? $press->character;
    }
}
