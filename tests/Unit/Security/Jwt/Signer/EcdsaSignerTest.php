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

namespace Unit\Security\Jwt\Signer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Support\Security\Jwt\JwtKeyFixtures;
use Tuxxedo\Security\Jwt\Algorithm;
use Tuxxedo\Security\Jwt\JwtException;
use Tuxxedo\Security\Jwt\Key\EcdsaPrivateKey;
use Tuxxedo\Security\Jwt\Signer\EcdsaSigner;

class EcdsaSignerTest extends TestCase
{
    public function testSignProducesSixtyFourBytesForEs256(): void
    {
        $signer = new EcdsaSigner(
            algorithm: Algorithm::ES256,
            key: new EcdsaPrivateKey(
                key: JwtKeyFixtures::ecdsaP256PrivatePem(),
            ),
        );

        self::assertSame(
            64,
            \strlen(
                $signer->sign(
                    payload: 'hello',
                ),
            ),
        );
    }

    public function testSignProducesNinetySixBytesForEs384(): void
    {
        $signer = new EcdsaSigner(
            algorithm: Algorithm::ES384,
            key: new EcdsaPrivateKey(
                key: JwtKeyFixtures::ecdsaP384PrivatePem(),
            ),
        );

        self::assertSame(
            96,
            \strlen(
                $signer->sign(
                    payload: 'hello',
                ),
            ),
        );
    }

    public function testSignProducesOneHundredThirtyTwoBytesForEs512(): void
    {
        $signer = new EcdsaSigner(
            algorithm: Algorithm::ES512,
            key: new EcdsaPrivateKey(
                key: JwtKeyFixtures::ecdsaP521PrivatePem(),
            ),
        );

        self::assertSame(
            132,
            \strlen(
                $signer->sign(
                    payload: 'hello',
                ),
            ),
        );
    }

    public function testSignIsNonDeterministic(): void
    {
        $signer = new EcdsaSigner(
            algorithm: Algorithm::ES256,
            key: new EcdsaPrivateKey(
                key: JwtKeyFixtures::ecdsaP256PrivatePem(),
            ),
        );

        self::assertNotSame(
            $signer->sign(
                payload: 'same input',
            ),
            $signer->sign(
                payload: 'same input',
            ),
        );
    }

    public function testConstructorThrowsForNonEcdsaAlgorithm(): void
    {
        $this->expectException(JwtException::class);

        new EcdsaSigner(
            algorithm: Algorithm::HS256,
            key: new EcdsaPrivateKey(
                key: JwtKeyFixtures::ecdsaP256PrivatePem(),
            ),
        );
    }

    /**
     * @return \Generator<string, array{Algorithm, non-empty-string, string}>
     */
    public static function curveMismatchDataProvider(): \Generator
    {
        yield 'ES256 with P-384' => [
            Algorithm::ES256,
            JwtKeyFixtures::ecdsaP384PrivatePem(),
            'secp384r1',
        ];

        yield 'ES384 with P-521' => [
            Algorithm::ES384,
            JwtKeyFixtures::ecdsaP521PrivatePem(),
            'secp521r1',
        ];

        yield 'ES512 with P-256' => [
            Algorithm::ES512,
            JwtKeyFixtures::ecdsaP256PrivatePem(),
            'prime256v1',
        ];
    }

    #[DataProvider('curveMismatchDataProvider')]
    public function testConstructorThrowsForCurveThatDoesNotMatchAlgorithm(
        Algorithm $algorithm,
        string $pem,
        string $curve,
    ): void {
        $this->expectException(JwtException::class);
        $this->expectExceptionMessage(', got ' . $curve);

        (void) new EcdsaSigner(
            algorithm: $algorithm,
            key: new EcdsaPrivateKey(
                key: $pem,
            ),
        );
    }
}
