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

namespace Tuxxedo\Router;

interface DispatchableRouteInterface
{
    public RouteInterface $route {
        get;
    }

    /**
     * @var array<string, string>
     */
    public array $arguments {
        get;
    }

    /**
     * @throws RouterException
     */
    public function asUrl(): ?string;
}
