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

namespace Fixture\Serializer;

use Tuxxedo\Temporal\DurationInterface;
use Tuxxedo\Temporal\PeriodInterface;
use Tuxxedo\Temporal\TimeZoneInterface;

class Timetable
{
    public function __construct(
        public readonly DurationInterface $length,
        public readonly TimeZoneInterface $zone,
        public readonly PeriodInterface $window,
    ) {
    }
}
