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

namespace Tuxxedo\Model\Attribute;

use Tuxxedo\Model\Filter\FilterInterface;

#[\Attribute(flags: \Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
readonly class Filter
{
    /**
     * @param class-string<FilterInterface> $filter
     * @param array<array-key, mixed> $arguments
     */
    public function __construct(
        public string $filter,
        public array $arguments = [],
    ) {
    }
}
