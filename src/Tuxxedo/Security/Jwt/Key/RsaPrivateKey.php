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

namespace Tuxxedo\Security\Jwt\Key;

use Tuxxedo\Security\Jwt\JwtException;

class RsaPrivateKey implements KeyInterface
{
    private const int MINIMUM_BITS = 2048;

    public readonly \OpenSSLAsymmetricKey $handle;

    /**
     * @throws JwtException
     */
    public function __construct(
        \OpenSSLAsymmetricKey|string $key,
        #[\SensitiveParameter] ?string $passphrase = null,
        public readonly ?string $keyId = null,
    ) {
        if (\is_string($key)) {
            $parsed = \openssl_pkey_get_private($key, $passphrase);

            if ($parsed === false) {
                throw JwtException::fromInvalidPrivateKey(
                    type: 'RSA',
                );
            }

            $key = $parsed;
        }

        $details = \openssl_pkey_get_details($key);

        if ($details === false) {
            // @codeCoverageIgnoreStart
            throw JwtException::fromInvalidPrivateKey(
                type: 'RSA',
            );
            // @codeCoverageIgnoreEnd
        }

        if (($details['type'] ?? null) !== \OPENSSL_KEYTYPE_RSA) {
            throw JwtException::fromKeyTypeMismatch(
                expected: 'RSA',
            );
        }

        $bits = $details['bits'] ?? null;

        if (!\is_int($bits) || $bits < self::MINIMUM_BITS) {
            throw JwtException::fromWeakRsaKey(
                minimumBits: self::MINIMUM_BITS,
            );
        }

        $this->handle = $key;
    }

    /**
     * @throws JwtException
     */
    public function toPublic(): RsaPublicKey
    {
        $details = \openssl_pkey_get_details($this->handle);

        if ($details === false || !isset($details['key']) || !\is_string($details['key'])) {
            // @codeCoverageIgnoreStart
            throw JwtException::fromPublicKeyDerivationFailed(
                type: 'RSA',
            );
            // @codeCoverageIgnoreEnd
        }

        return new RsaPublicKey(
            key: $details['key'],
            keyId: $this->keyId,
        );
    }
}
