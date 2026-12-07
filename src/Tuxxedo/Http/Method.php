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

namespace Tuxxedo\Http;

enum Method
{
    case GET;
    case HEAD;
    case POST;
    case PUT;
    case DELETE;
    case CONNECT;
    case OPTIONS;
    case TRACE;
    case PATCH;
    case QUERY;

    public static function from(string $name): static
    {
        return self::tryFrom($name) ?? self::GET;
    }

    public static function tryFrom(string $name): ?static
    {
        foreach (self::cases() as $case) {
            if (\strcasecmp($case->name, $name) === 0) {
                return $case;
            }
        }

        return null;
    }
}
