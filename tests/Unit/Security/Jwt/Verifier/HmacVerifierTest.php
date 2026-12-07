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

namespace Unit\Security\Jwt\Verifier;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Support\Security\Jwt\JwtKeyFixtures;
use Tuxxedo\Security\Jwt\Algorithm;
use Tuxxedo\Security\Jwt\JwtException;
use Tuxxedo\Security\Jwt\Key\SymmetricKey;
use Tuxxedo\Security\Jwt\Signer\HmacSigner;
use Tuxxedo\Security\Jwt\Verifier\HmacVerifier;

class HmacVerifierTest extends TestCase
{
    private function makeKey(): SymmetricKey
    {
        return new SymmetricKey(
            secret: JwtKeyFixtures::hmacSecretBytes(),
        );
    }

    public function testVerifyAcceptsSignatureFromPairedSigner(): void
    {
        $payload = 'the payload';
        $signature = (new HmacSigner(
            algorithm: Algorithm::HS256,
            key: $this->makeKey(),
        ))->sign(
            payload: $payload,
        );

        $verifier = new HmacVerifier(
            algorithm: Algorithm::HS256,
            key: $this->makeKey(),
        );

        self::assertTrue(
            $verifier->verify(
                payload: $payload,
                signature: $signature,
            ),
        );
    }

    public function testVerifyRejectsTamperedSignature(): void
    {
        $payload = 'the payload';
        $signature = (new HmacSigner(
            algorithm: Algorithm::HS256,
            key: $this->makeKey(),
        ))->sign(
            payload: $payload,
        );

        $tampered = $signature;
        $tampered[0] = $tampered[0] === "\x00"
            ? "\x01"
            : "\x00";

        $verifier = new HmacVerifier(
            algorithm: Algorithm::HS256,
            key: $this->makeKey(),
        );

        self::assertFalse(
            $verifier->verify(
                payload: $payload,
                signature: $tampered,
            ),
        );
    }

    public function testVerifyRejectsWrongPayload(): void
    {
        $signature = (new HmacSigner(
            algorithm: Algorithm::HS256,
            key: $this->makeKey(),
        ))->sign(
            payload: 'original',
        );

        $verifier = new HmacVerifier(
            algorithm: Algorithm::HS256,
            key: $this->makeKey(),
        );

        self::assertFalse(
            $verifier->verify(
                payload: 'different',
                signature: $signature,
            ),
        );
    }

    public function testVerifyRejectsSignatureFromDifferentSecret(): void
    {
        $signature = (new HmacSigner(
            algorithm: Algorithm::HS256,
            key: new SymmetricKey(
                secret: \str_repeat('o', 32),
            ),
        ))->sign(
            payload: 'payload',
        );

        $verifier = new HmacVerifier(
            algorithm: Algorithm::HS256,
            key: $this->makeKey(),
        );

        self::assertFalse(
            $verifier->verify(
                payload: 'payload',
                signature: $signature,
            ),
        );
    }

    public function testVerifyRejectsSignatureFromDifferentHmacAlgorithm(): void
    {
        $signature = (new HmacSigner(
            algorithm: Algorithm::HS512,
            key: $this->makeKey(),
        ))->sign(
            payload: 'payload',
        );

        $verifier = new HmacVerifier(
            algorithm: Algorithm::HS256,
            key: $this->makeKey(),
        );

        self::assertFalse(
            $verifier->verify(
                payload: 'payload',
                signature: $signature,
            ),
        );
    }

    public function testConstructorThrowsForNonHmacAlgorithm(): void
    {
        $this->expectException(JwtException::class);

        new HmacVerifier(
            algorithm: Algorithm::RS256,
            key: $this->makeKey(),
        );
    }

    /**
     * @return \Generator<string, array{Algorithm, int}>
     */
    public static function shortKeyDataProvider(): \Generator
    {
        yield 'empty key' => [
            Algorithm::HS256,
            0,
        ];

        yield 'HS256 with 31 bytes' => [
            Algorithm::HS256,
            31,
        ];

        yield 'HS384 with 47 bytes' => [
            Algorithm::HS384,
            47,
        ];

        yield 'HS512 with 63 bytes' => [
            Algorithm::HS512,
            63,
        ];
    }

    #[DataProvider('shortKeyDataProvider')]
    public function testConstructorThrowsForKeyShorterThanHashOutput(
        Algorithm $algorithm,
        int $length,
    ): void {
        $this->expectException(JwtException::class);
        $this->expectExceptionMessage('bytes, got ' . $length);

        (void) new HmacVerifier(
            algorithm: $algorithm,
            key: new SymmetricKey(
                secret: \str_repeat('k', $length),
            ),
        );
    }

    /**
     * @return \Generator<string, array{Algorithm, int}>
     */
    public static function minimumKeyDataProvider(): \Generator
    {
        yield 'HS256' => [
            Algorithm::HS256,
            32,
        ];

        yield 'HS384' => [
            Algorithm::HS384,
            48,
        ];

        yield 'HS512' => [
            Algorithm::HS512,
            64,
        ];
    }

    #[DataProvider('minimumKeyDataProvider')]
    public function testConstructorAcceptsKeyOfExactlyHashOutputLength(
        Algorithm $algorithm,
        int $length,
    ): void {
        self::expectNotToPerformAssertions();

        (void) new HmacVerifier(
            algorithm: $algorithm,
            key: new SymmetricKey(
                secret: \str_repeat('k', $length),
            ),
        );
    }
}
