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

namespace Tuxxedo\Security\Jwt;

use Tuxxedo\Exception;

class JwtException extends Exception
{
    public static function fromMalformedToken(
        string $token,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed JWT: expected 3 dot-separated segments, got "%s"',
                $token,
            ),
        );
    }

    public static function fromInvalidBase64Segment(
        string $segment,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            message: \sprintf(
                'JWT segment "%s" is not valid base64url encoded data',
                $segment,
            ),
            previous: $previous,
        );
    }

    public static function fromJsonEncodeFailure(
        \JsonException $previous,
    ): self {
        return new self(
            message: 'JWT segment JSON encoding failed',
            previous: $previous,
        );
    }

    public static function fromJsonDecodeFailure(
        \JsonException $previous,
    ): self {
        return new self(
            message: 'JWT segment JSON decoding failed',
            previous: $previous,
        );
    }

    public static function fromNonObjectJsonSegment(): self
    {
        return new self(
            message: 'JWT segment did not decode to a JSON object',
        );
    }

    public static function fromMissingHeader(
        string $header,
    ): self {
        return new self(
            message: \sprintf(
                'JWT is missing required header "%s"',
                $header,
            ),
        );
    }

    public static function fromInvalidHeaderValue(
        string $header,
    ): self {
        return new self(
            message: \sprintf(
                'JWT header "%s" has an invalid value',
                $header,
            ),
        );
    }

    public static function fromUnsupportedCriticalHeader(): self
    {
        return new self(
            message: 'JWT header "crit" lists extensions that are not supported',
        );
    }

    public static function fromInvalidPublicKey(
        string $type,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid %s public key: could not be parsed',
                $type,
            ),
        );
    }

    public static function fromKeyTypeMismatch(
        string $expected,
    ): self {
        return new self(
            message: \sprintf(
                'JWT key must be an %s key',
                $expected,
            ),
        );
    }

    public static function fromWeakRsaKey(
        int $minimumBits,
    ): self {
        return new self(
            message: \sprintf(
                'JWT RSA key must be at least %d bits',
                $minimumBits,
            ),
        );
    }

    public static function fromCurveMismatch(
        string $algorithm,
        string $expected,
        string $given,
    ): self {
        return new self(
            message: \sprintf(
                'JWT algorithm "%s" requires curve %s, got %s',
                $algorithm,
                $expected,
                $given,
            ),
        );
    }

    public static function fromInvalidPrivateKey(
        string $type,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid %s private key: could not be parsed',
                $type,
            ),
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromPublicKeyDerivationFailed(
        string $type,
    ): self {
        return new self(
            message: \sprintf(
                'Failed to derive %s public key from private key',
                $type,
            ),
        );
    }

    public static function fromIncompatibleKey(
        string $algorithm,
        string $expected,
        string $given,
    ): self {
        return new self(
            message: \sprintf(
                'JWT algorithm "%s" requires a key of type "%s", got "%s"',
                $algorithm,
                $expected,
                $given,
            ),
        );
    }

    public static function fromUnexpectedAlgorithm(
        string $context,
        string $algorithm,
    ): self {
        return new self(
            message: \sprintf(
                'Unexpected JWT algorithm "%s" in "%s"',
                $algorithm,
                $context,
            ),
        );
    }

    // @codeCoverageIgnoreStart
    public static function fromSigningFailed(
        string $algorithm,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            message: \sprintf(
                'JWT signing with "%s" failed',
                $algorithm,
            ),
            previous: $previous,
        );
    }

    public static function fromVerificationError(
        string $algorithm,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            message: \sprintf(
                'JWT signature verification with "%s" encountered an error',
                $algorithm,
            ),
            previous: $previous,
        );
    }
    // @codeCoverageIgnoreEnd

    public static function fromInvalidSignatureLength(
        string $algorithm,
        int $expected,
        int $given,
    ): self {
        return new self(
            message: \sprintf(
                'JWT signature for "%s" has invalid length: expected %d bytes, got %d',
                $algorithm,
                $expected,
                $given,
            ),
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromInvalidSignature(
        string $algorithm,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            message: \sprintf(
                'JWT signature for "%s" is malformed',
                $algorithm,
            ),
            previous: $previous,
        );
    }

    public static function fromInvalidNumericDateClaim(
        string $claim,
    ): self {
        return new self(
            message: \sprintf(
                'JWT claim "%s" must be a numeric timestamp',
                $claim,
            ),
        );
    }

    public static function fromNegativeLeeway(
        int $seconds,
    ): self {
        return new self(
            message: \sprintf(
                'JWT leeway must not be negative, got %d',
                $seconds,
            ),
        );
    }

    public static function fromExpiredToken(): self
    {
        return new self(
            message: 'JWT has expired',
        );
    }

    public static function fromTokenNotYetValid(): self
    {
        return new self(
            message: 'JWT is not yet valid',
        );
    }

    public static function fromInvalidIssuer(
        string $actual,
    ): self {
        return new self(
            message: \sprintf(
                'JWT issuer "%s" is not permitted',
                $actual,
            ),
        );
    }

    public static function fromInvalidAudience(
        string $expected,
    ): self {
        return new self(
            message: \sprintf(
                'JWT audience does not include "%s"',
                $expected,
            ),
        );
    }

    public static function fromInvalidTokenId(
        string $expected,
        string $actual,
    ): self {
        return new self(
            message: \sprintf(
                'JWT identifier mismatch: expected "%s", got "%s"',
                $expected,
                $actual,
            ),
        );
    }

    public static function fromMissingClaim(
        string $claim,
    ): self {
        return new self(
            message: \sprintf(
                'JWT is missing required claim "%s"',
                $claim,
            ),
        );
    }

    public static function fromSignatureMismatch(): self
    {
        return new self(
            message: 'JWT signature does not match the expected value',
        );
    }

    public static function fromAlgorithmMismatch(
        string $expected,
        string $given,
    ): self {
        return new self(
            message: \sprintf(
                'JWT algorithm mismatch: expected "%s", got "%s"',
                $expected,
                $given,
            ),
        );
    }

    public static function fromClaimPredicateFailed(
        string $claim,
    ): self {
        return new self(
            message: \sprintf(
                'JWT claim "%s" did not satisfy the required predicate',
                $claim,
            ),
        );
    }

    public static function fromNoMatchingKey(
        string $keyId,
    ): self {
        return new self(
            message: \sprintf(
                'JWT key set has no key matching kid "%s"',
                $keyId,
            ),
        );
    }

    public static function fromMissingSignatureConstraint(): self
    {
        return new self(
            message: 'JWT decode requires at least one SignedWith constraint; use parse() for unverified access',
        );
    }

    public static function fromMissingToken(): self
    {
        return new self(
            message: 'No JWT is available on the current request',
        );
    }

    public static function fromMissingJwkField(
        string $field,
    ): self {
        return new self(
            message: \sprintf(
                'JWK is missing required field "%s"',
                $field,
            ),
        );
    }

    public static function fromInvalidJwkField(
        string $field,
    ): self {
        return new self(
            message: \sprintf(
                'JWK field "%s" is not a valid base64url-encoded string',
                $field,
            ),
        );
    }

    public static function fromUnsupportedCurve(
        string $crv,
    ): self {
        return new self(
            message: \sprintf(
                'JWK curve "%s" is not supported',
                $crv,
            ),
        );
    }

    public static function fromInvalidEcCoordinate(
        string $field,
        int $expected,
        int $given,
    ): self {
        return new self(
            message: \sprintf(
                'JWK EC coordinate "%s" has invalid length: expected %d bytes, got %d',
                $field,
                $expected,
                $given,
            ),
        );
    }

    public static function fromUnsupportedKeyType(
        string $kty,
    ): self {
        return new self(
            message: \sprintf(
                'JWK key type "%s" is not supported',
                $kty,
            ),
        );
    }

    public static function fromInvalidOkpKeyLength(
        string $field,
        int $expected,
        int $given,
    ): self {
        return new self(
            message: \sprintf(
                'JWK OKP key material "%s" has invalid length: expected %d bytes, got %d',
                $field,
                $expected,
                $given,
            ),
        );
    }

    public static function fromMalformedJwks(
        string $reason,
    ): self {
        return new self(
            message: \sprintf(
                'JWKS is malformed: %s',
                $reason,
            ),
        );
    }

    public static function fromInvalidSymmetricKeyLength(
        string $algorithm,
        string $expectedBytes,
        int $actualBytes,
    ): self {
        return new self(
            message: \sprintf(
                'JWT algorithm "%s" requires a symmetric key of %s bytes, got %d',
                $algorithm,
                $expectedBytes,
                $actualBytes,
            ),
        );
    }

    public static function fromCryptoFailure(
        \Throwable $previous,
    ): self {
        return new self(
            message: \sprintf(
                'Underlying cryptographic primitive failed: %s',
                $previous->getMessage(),
            ),
            previous: $previous,
        );
    }

    public static function fromInflateLimitExceeded(
        int $maxBytes,
    ): self {
        return new self(
            message: \sprintf(
                'JWE payload could not be inflated within %d bytes',
                $maxBytes,
            ),
        );
    }

    public static function fromInvalidInflateLimit(
        int $value,
    ): self {
        return new self(
            message: \sprintf(
                'JWE inflate limit must be at least 1 byte, got %d',
                $value,
            ),
        );
    }

    public static function fromNonEmptyDirectEncryptedKey(): self
    {
        return new self(
            message: 'JWE direct encryption requires an empty encrypted key',
        );
    }

    public static function fromInvalidInitializationVectorLength(
        int $expectedBytes,
        int $actualBytes,
    ): self {
        return new self(
            message: \sprintf(
                'JWE initialization vector has invalid length: expected %d bytes, got %d',
                $expectedBytes,
                $actualBytes,
            ),
        );
    }

    public static function fromInvalidAuthenticationTagLength(
        int $expectedBytes,
        int $actualBytes,
    ): self {
        return new self(
            message: \sprintf(
                'JWE authentication tag has invalid length: expected %d bytes, got %d',
                $expectedBytes,
                $actualBytes,
            ),
        );
    }

    public static function fromAuthenticationTagMismatch(): self
    {
        return new self(
            message: 'Authentication tag mismatch during content decryption',
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromContentDecryptionFailed(
        string $cipher,
    ): self {
        return new self(
            message: \sprintf(
                'Content decryption with "%s" failed',
                $cipher,
            ),
        );
    }

    public static function fromMissingEncryptionConstraint(): self
    {
        return new self(
            message: 'An EncryptedWith constraint must be provided to decrypt()',
        );
    }

    public static function fromWrongTokenType(
        string $expected,
        string $actual,
    ): self {
        return new self(
            message: \sprintf(
                'Constraint expected a token of type "%s", got "%s"',
                $expected,
                $actual,
            ),
        );
    }

    public static function fromNestedContentTypeMismatch(
        string $expected,
        string $given,
    ): self {
        return new self(
            message: \sprintf(
                'Nested JWT decryption expected outer "cty" header of "%s", got "%s"',
                $expected,
                $given,
            ),
        );
    }

    public static function fromUnsupportedCompression(
        string $value,
    ): self {
        return new self(
            message: \sprintf(
                'Unsupported JWE compression algorithm "%s" (only "DEF" is supported)',
                $value,
            ),
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromCompressionFailure(
        string $context,
    ): self {
        return new self(
            message: \sprintf(
                'JWE payload compression in "%s" failed',
                $context,
            ),
        );
    }

    public static function fromExcessiveNesting(): self
    {
        return new self(
            message: 'Nested JWT structure exceeds the supported depth of one JWS inside one JWE',
        );
    }

    // @codeCoverageIgnoreStart
    public static function fromEncryptionFailure(
        string $context,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            message: \sprintf(
                'JWT encryption in "%s" failed',
                $context,
            ),
            previous: $previous,
        );
    }
    // @codeCoverageIgnoreEnd
}
