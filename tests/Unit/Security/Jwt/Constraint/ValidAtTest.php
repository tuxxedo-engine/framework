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

namespace Unit\Security\Jwt\Constraint;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Security\Jwt\Claims;
use Tuxxedo\Security\Jwt\Constraint\ValidAt;
use Tuxxedo\Security\Jwt\Header;
use Tuxxedo\Security\Jwt\JwtException;
use Tuxxedo\Security\Jwt\Token;
use Tuxxedo\Security\Jwt\TokenInterface;
use Tuxxedo\Temporal\FixedClock;
use Tuxxedo\Temporal\Instant;

class ValidAtTest extends TestCase
{
    /**
     * @param array<string, mixed> $claims
     */
    private function makeToken(
        array $claims,
    ): TokenInterface {
        return new Token(
            header: new Header(
                all: [
                    'alg' => 'HS256',
                    'typ' => 'JWT',
                ],
            ),
            claims: new Claims(
                all: $claims,
            ),
            signature: 'x',
            compact: 'x.y.z',
        );
    }

    private function fixedClockAt(
        string $iso,
    ): FixedClock {
        return new FixedClock(
            instant: Instant::parse(
                input: $iso,
            ),
        );
    }

    public function testCheckPassesWhenExpiryIsInTheFuture(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
        );

        self::expectNotToPerformAssertions();

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'exp' => $clock->now()->toUnixTimestamp() + 60,
                ],
            ),
        );
    }

    public function testCheckThrowsWhenTokenExpired(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
        );

        $this->expectException(JwtException::class);

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'exp' => $clock->now()->toUnixTimestamp() - 60,
                ],
            ),
        );
    }

    public function testExpiredTokenPassesWithLeeway(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
            leewaySeconds: 120,
        );

        self::expectNotToPerformAssertions();

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'exp' => $clock->now()->toUnixTimestamp() - 60,
                ],
            ),
        );
    }

    public function testCheckPassesWhenNotBeforeIsInThePast(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
        );

        self::expectNotToPerformAssertions();

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'nbf' => $clock->now()->toUnixTimestamp() - 60,
                ],
            ),
        );
    }

    public function testCheckThrowsWhenTokenNotYetValid(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
        );

        $this->expectException(JwtException::class);

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'nbf' => $clock->now()->toUnixTimestamp() + 60,
                ],
            ),
        );
    }

    public function testNotYetValidTokenPassesWithLeeway(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
            leewaySeconds: 120,
        );

        self::expectNotToPerformAssertions();

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'nbf' => $clock->now()->toUnixTimestamp() + 60,
                ],
            ),
        );
    }

    public function testCheckIgnoresMissingExpAndNbf(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
        );

        self::expectNotToPerformAssertions();

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'sub' => 'user-1',
                ],
            ),
        );
    }

    /**
     * @return \Generator<string, array{string, mixed}>
     */
    public static function malformedNumericDateDataProvider(): \Generator
    {
        $claims = [
            'exp',
            'nbf',
        ];

        foreach ($claims as $claim) {
            yield $claim . ' as numeric string' => [
                $claim,
                '1700000000',
            ];

            yield $claim . ' as date string' => [
                $claim,
                '2030-01-01',
            ];

            yield $claim . ' as boolean' => [
                $claim,
                true,
            ];

            yield $claim . ' as null' => [
                $claim,
                null,
            ];

            yield $claim . ' as array' => [
                $claim,
                [],
            ];
        }
    }

    #[DataProvider('malformedNumericDateDataProvider')]
    public function testCheckThrowsForClaimThatIsNotANumericDate(
        string $claim,
        mixed $value,
    ): void {
        $constraint = new ValidAt(
            clock: $this->fixedClockAt(
                iso: '2026-01-01T00:00:00Z',
            ),
        );

        $this->expectException(JwtException::class);
        $this->expectExceptionMessage('JWT claim "' . $claim . '" must be a numeric timestamp');

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    $claim => $value,
                ],
            ),
        );
    }

    public function testCheckThrowsWhenNowEqualsExpiry(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
        );

        $this->expectException(JwtException::class);
        $this->expectExceptionMessage('JWT has expired');

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'exp' => $clock->now()->toUnixTimestamp(),
                ],
            ),
        );
    }

    public function testCheckThrowsWhenNowEqualsExpiryPlusLeeway(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
            leewaySeconds: 60,
        );

        $this->expectException(JwtException::class);
        $this->expectExceptionMessage('JWT has expired');

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'exp' => $clock->now()->toUnixTimestamp() - 60,
                ],
            ),
        );
    }

    public function testCheckPassesOneSecondBeforeExpiryPlusLeeway(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
            leewaySeconds: 61,
        );

        self::expectNotToPerformAssertions();

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'exp' => $clock->now()->toUnixTimestamp() - 60,
                ],
            ),
        );
    }

    public function testCheckPassesWhenNowEqualsNotBefore(): void
    {
        $clock = $this->fixedClockAt(
            iso: '2026-01-01T00:00:00Z',
        );

        $constraint = new ValidAt(
            clock: $clock,
        );

        self::expectNotToPerformAssertions();

        $constraint->check(
            token: $this->makeToken(
                claims: [
                    'nbf' => $clock->now()->toUnixTimestamp(),
                ],
            ),
        );
    }

    public function testConstructorThrowsForNegativeLeeway(): void
    {
        $this->expectException(JwtException::class);
        $this->expectExceptionMessage('JWT leeway must not be negative, got -1');

        (void) new ValidAt(
            clock: $this->fixedClockAt(
                iso: '2026-01-01T00:00:00Z',
            ),
            leewaySeconds: -1,
        );
    }
}
