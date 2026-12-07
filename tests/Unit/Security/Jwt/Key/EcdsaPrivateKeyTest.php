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

namespace Unit\Security\Jwt\Key;

use PHPUnit\Framework\TestCase;
use Support\Security\Jwt\JwtKeyFixtures;
use Tuxxedo\Security\Jwt\Algorithm;
use Tuxxedo\Security\Jwt\JwtException;
use Tuxxedo\Security\Jwt\Key\EcdsaPrivateKey;
use Tuxxedo\Security\Jwt\Key\EcdsaPublicKey;
use Tuxxedo\Security\Jwt\Signer\EcdsaSigner;
use Tuxxedo\Security\Jwt\Verifier\EcdsaVerifier;

class EcdsaPrivateKeyTest extends TestCase
{
    public function testParsesP256Pem(): void
    {
        $key = new EcdsaPrivateKey(
            key: JwtKeyFixtures::ecdsaP256PrivatePem(),
        );

        self::assertInstanceOf(
            \OpenSSLAsymmetricKey::class,
            $key->handle,
        );
    }

    public function testParsesP384Pem(): void
    {
        $key = new EcdsaPrivateKey(
            key: JwtKeyFixtures::ecdsaP384PrivatePem(),
        );

        self::assertInstanceOf(
            \OpenSSLAsymmetricKey::class,
            $key->handle,
        );
    }

    public function testParsesP521Pem(): void
    {
        $key = new EcdsaPrivateKey(
            key: JwtKeyFixtures::ecdsaP521PrivatePem(),
        );

        self::assertInstanceOf(
            \OpenSSLAsymmetricKey::class,
            $key->handle,
        );
    }

    public function testStoresKeyIdWhenProvided(): void
    {
        $key = new EcdsaPrivateKey(
            key: JwtKeyFixtures::ecdsaP256PrivatePem(),
            keyId: 'ec-priv-p256',
        );

        self::assertSame('ec-priv-p256', $key->keyId);
    }

    public function testThrowsForInvalidPem(): void
    {
        $this->expectException(JwtException::class);

        new EcdsaPrivateKey(
            key: 'not a pem',
        );
    }

    public function testToPublicYieldsEcdsaPublicKey(): void
    {
        $private = new EcdsaPrivateKey(
            key: JwtKeyFixtures::ecdsaP256PrivatePem(),
        );

        self::assertInstanceOf(
            EcdsaPublicKey::class,
            $private->toPublic(),
        );
    }

    public function testToPublicPreservesKeyId(): void
    {
        $private = new EcdsaPrivateKey(
            key: JwtKeyFixtures::ecdsaP256PrivatePem(),
            keyId: 'ec-priv-p256',
        );

        self::assertSame(
            'ec-priv-p256',
            $private->toPublic()->keyId,
        );
    }

    public function testToPublicYieldsKeyThatVerifiesRoundTripSignature(): void
    {
        $private = new EcdsaPrivateKey(
            key: JwtKeyFixtures::ecdsaP256PrivatePem(),
        );

        $signer = new EcdsaSigner(
            algorithm: Algorithm::ES256,
            key: $private,
        );

        $signature = $signer->sign(
            payload: 'round-trip payload',
        );

        $verifier = new EcdsaVerifier(
            algorithm: Algorithm::ES256,
            key: $private->toPublic(),
        );

        self::assertTrue(
            $verifier->verify(
                payload: 'round-trip payload',
                signature: $signature,
            ),
        );
    }

    public function testThrowsForRsaKey(): void
    {
        $this->expectException(JwtException::class);
        $this->expectExceptionMessage('JWT key must be an EC key');

        (void) new EcdsaPrivateKey(
            key: JwtKeyFixtures::rsaPrivatePem(),
        );
    }

    public function testExposesCurveName(): void
    {
        $key = new EcdsaPrivateKey(
            key: JwtKeyFixtures::ecdsaP384PrivatePem(),
        );

        self::assertSame(
            'secp384r1',
            $key->curve,
        );
    }
}
