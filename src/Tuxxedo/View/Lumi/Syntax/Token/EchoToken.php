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

namespace Tuxxedo\View\Lumi\Syntax\Token;

readonly class EchoToken extends AbstractToken
{
    public null $op2;

    public function __construct(
        public int $line,
        public ?string $op1 = null,
    ) {
        $this->op2 = null;
    }

    public static function syntax(): string
    {
        return '{{';
    }
}
