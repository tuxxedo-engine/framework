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

namespace Tuxxedo\Model\MetaData;

use Tuxxedo\Model\Filter\FilterInterface;

interface ModelFilterInterface
{
    /**
     * @var class-string<FilterInterface>
     */
    public string $filter {
        get;
    }

    /**
     * @var array<array-key, mixed>
     */
    public array $arguments {
        get;
    }
}
