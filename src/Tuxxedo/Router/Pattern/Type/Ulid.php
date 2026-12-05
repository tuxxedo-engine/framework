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

namespace Tuxxedo\Router\Pattern\Type;

use Tuxxedo\Router\Pattern\TypePatternInterface;

class Ulid implements TypePatternInterface
{
    public private(set) string $name = 'ulid';
    public private(set) string $regex = '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}';
}
