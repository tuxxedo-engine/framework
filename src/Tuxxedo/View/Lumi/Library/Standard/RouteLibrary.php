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

namespace Tuxxedo\View\Lumi\Library\Standard;

use Tuxxedo\Http\HttpException;
use Tuxxedo\Http\Kernel\Resolver\AppUrl;
use Tuxxedo\Http\Request\RequestInterface;
use Tuxxedo\Http\Url\UrlInterface;
use Tuxxedo\Router\DispatchableRoute;
use Tuxxedo\Router\RouterException;
use Tuxxedo\Router\RouterInterface;
use Tuxxedo\View\Lumi\Library\Attribute\LumiFunction;

class RouteLibrary
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RouterInterface $router,
        #[AppUrl]
        private readonly UrlInterface $appUrl,
    ) {
    }

    #[LumiFunction('url')]
    public function url(
        string $path,
    ): string {
        return (string) $this->appUrl->append($path);
    }

    /**
     * @param string|array<string, string|null>|null $name
     * @param array<string, string|null> $args
     */
    #[LumiFunction('route')]
    public function route(
        string|array|null $name = null,
        array $args = [],
    ): string {
        if (\is_array($name)) {
            $args = $name;
            $name = null;
        }

        if ($name === null) {
            if (!$this->request->hasRoute()) {
                throw RouterException::fromNoCurrentRoute();
            }

            $currentRoute = $this->request->route;

            if ($args !== []) {
                return (new DispatchableRoute(
                    route: $currentRoute->route,
                    arguments: \array_filter(
                        \array_merge($currentRoute->arguments, $args),
                        static fn (?string $value): bool => $value !== null,
                    ),
                ))->asUrl() ?? throw HttpException::fromInternalServerError();
            }

            return $currentRoute->asUrl() ?? throw HttpException::fromInternalServerError();
        }

        return $this->router->findByName(
            name: $name,
            arguments: $args,
            current: $this->request->hasRoute()
                ? $this->request->route
                : null,
        )?->asUrl() ?? throw RouterException::fromInvalidNamedRoute(
            name: $name,
        );
    }
}
