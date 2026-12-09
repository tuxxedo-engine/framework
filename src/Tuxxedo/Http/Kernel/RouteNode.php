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

namespace Tuxxedo\Http\Kernel;

use Tuxxedo\Container\ContainerInterface;
use Tuxxedo\Http\HttpException;
use Tuxxedo\Http\Request\Middleware\MiddlewareInterface;
use Tuxxedo\Http\Request\Middleware\MiddlewareNode;
use Tuxxedo\Http\Request\RequestInterface;
use Tuxxedo\Http\Response\ResponseInterface;
use Tuxxedo\Router\RouterInterface;

readonly class RouteNode implements MiddlewareInterface
{
    public function __construct(
        private RouterInterface $router,
        private DispatcherInterface $dispatcher,
        private ContainerInterface $container,
    ) {
    }

    public function handle(
        RequestInterface $request,
        MiddlewareInterface $next,
    ): ResponseInterface {
        $dispatchableRoute = $this->router->findByRequest(
            request: $request,
        );

        if ($dispatchableRoute === null) {
            throw HttpException::fromNotFound();
        }

        $request = $request->withRoute($dispatchableRoute);

        $this->container->singleton($request);

        $node = new DispatchNode(
            dispatchableRoute: $dispatchableRoute,
            dispatcher: $this->dispatcher,
            container: $this->container,
        );

        foreach (\array_reverse($dispatchableRoute->route->middleware) as $middleware) {
            $node = new MiddlewareNode(
                container: $this->container,
                current: $middleware,
                next: $node,
            );
        }

        return $node->handle($request, $node);
    }
}
