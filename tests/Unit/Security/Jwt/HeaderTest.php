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

namespace Unit\Security\Jwt;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Security\Jwt\Header;
use Tuxxedo\Security\Jwt\JwtException;

class HeaderTest extends TestCase
{
    /**
     * @return \Generator<string, array{mixed}>
     */
    public static function critDataProvider(): \Generator
    {
        yield 'extension list' => [
            [
                'b64',
            ],
        ];

        yield 'empty list' => [
            [],
        ];

        yield 'string' => [
            'exp',
        ];
    }

    #[DataProvider('critDataProvider')]
    public function testConstructorThrowsForCriticalHeader(
        mixed $crit,
    ): void {
        $this->expectException(JwtException::class);
        $this->expectExceptionMessage('JWT header "crit" lists extensions that are not supported');

        (void) new Header(
            all: [
                'alg' => 'HS256',
                'crit' => $crit,
            ],
        );
    }

    public function testConstructorAcceptsHeaderWithoutCrit(): void
    {
        $header = new Header(
            all: [
                'alg' => 'HS256',
                'typ' => 'JWT',
            ],
        );

        self::assertSame(
            'HS256',
            $header->algorithm,
        );
    }
}
