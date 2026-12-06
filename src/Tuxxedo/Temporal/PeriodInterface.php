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

namespace Tuxxedo\Temporal;

interface PeriodInterface extends Iso8601Interface, Rfc9557Interface
{
    public InstantInterface $start {
        get;
    }

    public InstantInterface $end {
        get;
    }

    public function contains(
        InstantInterface $instant,
    ): bool;

    public function overlaps(
        PeriodInterface $other,
    ): bool;

    public function length(): DurationInterface;
}
