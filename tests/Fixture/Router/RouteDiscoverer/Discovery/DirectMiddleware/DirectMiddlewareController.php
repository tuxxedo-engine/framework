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

namespace Fixture\Router\RouteDiscoverer\Discovery\DirectMiddleware;

use Fixture\Router\RouteDiscoverer\Support\AnotherMiddleware;
use Fixture\Router\RouteDiscoverer\Support\TestMiddleware;
use Tuxxedo\Http\Request\Middleware\CacheControl;
use Tuxxedo\Http\Request\Middleware\HttpsRequired;
use Tuxxedo\Http\Request\Middleware\OutputCapture;
use Tuxxedo\Router\Attribute\Middleware;
use Tuxxedo\Router\Attribute\Route\Get;

#[Middleware(middleware: TestMiddleware::class)]
#[OutputCapture]
class DirectMiddlewareController
{
    #[Get(path: '/direct')]
    #[HttpsRequired]
    #[Middleware(middleware: AnotherMiddleware::class)]
    #[CacheControl(maxAge: 60)]
    public function action(): void
    {
    }
}
