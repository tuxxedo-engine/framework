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

namespace Tuxxedo\Security\Jwt\Verifier;

use Tuxxedo\Security\Jwt\Algorithm;
use Tuxxedo\Security\Jwt\JwtException;
use Tuxxedo\Security\Jwt\Key\SymmetricKey;

class HmacVerifier implements VerifierInterface
{
    private readonly string $hashAlgorithm;

    /**
     * @throws JwtException
     */
    public function __construct(
        Algorithm $algorithm,
        private readonly SymmetricKey $key,
    ) {
        [$this->hashAlgorithm, $minimumKeyLength] = match ($algorithm) {
            Algorithm::HS256 => [
                'sha256',
                32,
            ],
            Algorithm::HS384 => [
                'sha384',
                48,
            ],
            Algorithm::HS512 => [
                'sha512',
                64,
            ],
            default => throw JwtException::fromUnexpectedAlgorithm(
                context: self::class,
                algorithm: $algorithm->identifier(),
            ),
        };

        $keyLength = \strlen($this->key->secret);

        if ($keyLength < $minimumKeyLength) {
            throw JwtException::fromInvalidSymmetricKeyLength(
                algorithm: $algorithm->identifier(),
                expectedBytes: 'at least ' . $minimumKeyLength,
                actualBytes: $keyLength,
            );
        }
    }

    public function verify(
        string $payload,
        string $signature,
    ): bool {
        $expected = \hash_hmac(
            algo: $this->hashAlgorithm,
            data: $payload,
            key: $this->key->secret,
            binary: true,
        );

        return \hash_equals($expected, $signature);
    }
}
