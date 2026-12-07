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

namespace Tuxxedo\Security\Jwt\Constraint;

use Tuxxedo\Security\Jwt\JwtException;
use Tuxxedo\Security\Jwt\TokenInterface;
use Tuxxedo\Temporal\ClockInterface;

class ValidAt implements ConstraintInterface
{
    /**
     * @throws JwtException
     */
    public function __construct(
        private readonly ClockInterface $clock,
        private readonly int $leewaySeconds = 0,
    ) {
        if ($this->leewaySeconds < 0) {
            throw JwtException::fromNegativeLeeway(
                seconds: $this->leewaySeconds,
            );
        }
    }

    public function check(
        TokenInterface $token,
    ): void {
        $now = $this->clock->now()->toUnixTimestamp();

        $expiresAt = $token->claims->expiresAt;

        if ($expiresAt === null && $token->claims->has('exp')) {
            throw JwtException::fromInvalidNumericDateClaim(
                claim: 'exp',
            );
        }

        if ($expiresAt !== null && $now >= $expiresAt->toUnixTimestamp() + $this->leewaySeconds) {
            throw JwtException::fromExpiredToken();
        }

        $notBefore = $token->claims->notBefore;

        if ($notBefore === null && $token->claims->has('nbf')) {
            throw JwtException::fromInvalidNumericDateClaim(
                claim: 'nbf',
            );
        }

        if ($notBefore !== null && $now + $this->leewaySeconds < $notBefore->toUnixTimestamp()) {
            throw JwtException::fromTokenNotYetValid();
        }
    }
}
