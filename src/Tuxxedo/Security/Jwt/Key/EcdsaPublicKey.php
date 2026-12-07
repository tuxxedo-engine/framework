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

class EcdsaPublicKey implements KeyInterface
{
    public readonly \OpenSSLAsymmetricKey $handle;
    public readonly string $curve;

    /**
     * @throws JwtException
     */
    public function __construct(
        \OpenSSLAsymmetricKey|string $key,
        public readonly ?string $keyId = null,
    ) {
        if (\is_string($key)) {
            $parsed = \openssl_pkey_get_public($key);

            if ($parsed === false) {
                throw JwtException::fromInvalidPublicKey(
                    type: 'ECDSA',
                );
            }

            $key = $parsed;
        }

        $details = \openssl_pkey_get_details($key);

        if ($details === false) {
            // @codeCoverageIgnoreStart
            throw JwtException::fromInvalidPublicKey(
                type: 'ECDSA',
            );
            // @codeCoverageIgnoreEnd
        }

        $ec = $details['ec'] ?? null;
        $curve = \is_array($ec)
            ? $ec['curve_name'] ?? null
            : null;

        if (($details['type'] ?? null) !== \OPENSSL_KEYTYPE_EC || !\is_string($curve)) {
            throw JwtException::fromKeyTypeMismatch(
                expected: 'EC',
            );
        }

        $this->handle = $key;
        $this->curve = $curve;
    }
}
