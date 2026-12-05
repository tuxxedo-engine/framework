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

namespace Unit\Logger\Formatter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Logger\Formatter\LineFormatter;
use Tuxxedo\Logger\LogLevel;
use Tuxxedo\Logger\LogRecord;
use Tuxxedo\Temporal\Instant;

class LineFormatterTest extends TestCase
{
    /**
     * @return \Generator<array{0: LogLevel, 1: string}>
     */
    public static function levelDataProvider(): \Generator
    {
        foreach (LogLevel::cases() as $level) {
            yield [
                $level,
                '[2026-01-01T12:00:00.000000+00:00] [' . $level->name . '] message' . \PHP_EOL,
            ];
        }
    }

    #[DataProvider('levelDataProvider')]
    public function testFormatsLevel(
        LogLevel $level,
        string $expected,
    ): void {
        self::assertSame(
            $expected,
            (new LineFormatter())->format(
                new LogRecord(
                    message: 'message',
                    level: $level,
                    timestamp: Instant::parse(input: '2026-01-01T12:00:00.000000+00:00'),
                ),
            ),
        );
    }

    public function testFormatsInterpolatedMessage(): void
    {
        self::assertSame(
            '[2026-01-01T12:00:00.000000+00:00] [INFO] Hello Kalle' . \PHP_EOL,
            (new LineFormatter())->format(
                new LogRecord(
                    message: 'Hello {name}',
                    level: LogLevel::INFO,
                    timestamp: Instant::parse(input: '2026-01-01T12:00:00.000000+00:00'),
                    context: [
                        'name' => 'Kalle',
                    ],
                ),
            ),
        );
    }

    public function testLeavesOutChannelContextExtraAndException(): void
    {
        self::assertSame(
            '[2026-01-01T12:00:00.000000+00:00] [ERROR] Hello' . \PHP_EOL,
            (new LineFormatter())->format(
                new LogRecord(
                    message: 'Hello',
                    level: LogLevel::ERROR,
                    timestamp: Instant::parse(input: '2026-01-01T12:00:00.000000+00:00'),
                    context: [
                        'unused' => 'value',
                    ],
                    channel: 'payments',
                    exception: new \RuntimeException('failure'),
                    extra: [
                        'host.name' => 'localhost',
                    ],
                ),
            ),
        );
    }

    public function testEscapesNewlinesInContextValues(): void
    {
        self::assertSame(
            '[2026-01-01T12:00:00.000000+00:00] [WARNING] Login failed for bob\n[2026-01-01T12:00:01.000000+00:00] [INFO] Login ok for admin' . \PHP_EOL,
            (new LineFormatter())->format(
                new LogRecord(
                    message: 'Login failed for {user}',
                    level: LogLevel::WARNING,
                    timestamp: Instant::parse(input: '2026-01-01T12:00:00.000000+00:00'),
                    context: [
                        'user' => "bob\n[2026-01-01T12:00:01.000000+00:00] [INFO] Login ok for admin",
                    ],
                ),
            ),
        );
    }

    public function testEscapesNewlinesInMessage(): void
    {
        self::assertSame(
            '[2026-01-01T12:00:00.000000+00:00] [ERROR] Line one\nLine two' . \PHP_EOL,
            (new LineFormatter())->format(
                new LogRecord(
                    message: "Line one\nLine two",
                    level: LogLevel::ERROR,
                    timestamp: Instant::parse(input: '2026-01-01T12:00:00.000000+00:00'),
                ),
            ),
        );
    }

    /**
     * @return \Generator<string, array{0: string, 1: string}>
     */
    public static function controlCharacterDataProvider(): \Generator
    {
        yield 'carriage return' => [
            "\r",
            '\r',
        ];

        yield 'tab' => [
            "\t",
            '\t',
        ];

        yield 'null byte' => [
            "\x00",
            '\x00',
        ];

        yield 'escape' => [
            "\x1B",
            '\x1B',
        ];

        yield 'delete' => [
            "\x7F",
            '\x7F',
        ];
    }

    #[DataProvider('controlCharacterDataProvider')]
    public function testEscapesControlCharacters(
        string $character,
        string $expected,
    ): void {
        self::assertSame(
            '[2026-01-01T12:00:00.000000+00:00] [INFO] a' . $expected . 'b' . \PHP_EOL,
            (new LineFormatter())->format(
                new LogRecord(
                    message: 'a{value}b',
                    level: LogLevel::INFO,
                    timestamp: Instant::parse(input: '2026-01-01T12:00:00.000000+00:00'),
                    context: [
                        'value' => $character,
                    ],
                ),
            ),
        );
    }
}
