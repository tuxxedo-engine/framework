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

namespace Unit\View\Lumi\Library\Standard;

use Fixture\Router\RouteDiscoverer\Support\TestStickyPrefix;
use PHPUnit\Framework\TestCase;
use Support\Http\Request\Context\StubBodyContext;
use Support\Http\Request\Context\StubHeaderContext;
use Support\Http\Request\Context\StubInputContext;
use Support\Http\Request\Context\StubUploadedFilesContext;
use Support\Serializer\SerializerManagerFactory;
use Tuxxedo\Http\Request\Request;
use Tuxxedo\Http\Url\Url;
use Tuxxedo\Router\ArgumentKind;
use Tuxxedo\Router\ArgumentNode;
use Tuxxedo\Router\DispatchableRoute;
use Tuxxedo\Router\Route;
use Tuxxedo\Router\RouteArgument;
use Tuxxedo\Router\RouterException;
use Tuxxedo\Router\StaticRouter;
use Tuxxedo\View\Lumi\Library\Standard\RouteLibrary;

class RouteLibraryTest extends TestCase
{
    private function makeRequest(
        ?DispatchableRoute $route = null,
    ): Request {
        $request = new Request(
            serializerManager: SerializerManagerFactory::create(),
            headers: new StubHeaderContext(),
            cookies: new StubInputContext(),
            get: new StubInputContext(),
            post: new StubInputContext(),
            files: new StubUploadedFilesContext(),
            body: new StubBodyContext(),
        );

        if ($route !== null) {
            return $request->withRoute($route);
        }

        return $request;
    }

    private function makeLibrary(
        ?Request $request = null,
        ?StaticRouter $router = null,
        string $baseUrl = 'https://example.com/',
    ): RouteLibrary {
        return new RouteLibrary(
            request: $request ?? $this->makeRequest(),
            router: $router ?? new StaticRouter(
                routes: [],
            ),
            appUrl: Url::parse($baseUrl),
        );
    }

    private function makeStickyRoute(
        string $name,
        string $path,
    ): Route {
        return new Route(
            method: null,
            path: $path,
            controller: self::class,
            action: 'index',
            name: $name,
            arguments: [
                new RouteArgument(
                    node: new ArgumentNode(
                        name: 'tenant',
                        kind: ArgumentKind::TYPED_IMPLICIT,
                        optional: true,
                        prefixed: true,
                    ),
                    mappedName: null,
                    nativeType: 'string',
                    allowsNull: false,
                    defaultValue: null,
                ),
            ],
            stickyPrefix: TestStickyPrefix::class,
        );
    }

    public function testUrlReturnsFullUrl(): void
    {
        self::assertSame(
            'https://example.com/about',
            $this->makeLibrary()->url('about'),
        );
    }

    public function testUrlStripsLeadingSlashFromPath(): void
    {
        self::assertSame(
            'https://example.com/about',
            $this->makeLibrary()->url('/about'),
        );
    }

    public function testRouteReturnsUrlForNamedRoute(): void
    {
        $library = $this->makeLibrary(
            router: new StaticRouter(
                routes: [
                    new Route(
                        method: null,
                        path: '/home',
                        controller: self::class,
                        action: 'index',
                        name: 'home',
                    ),
                ],
            ),
        );

        self::assertSame('/home', $library->route('home'));
    }

    public function testRouteThrowsForUnknownNamedRoute(): void
    {
        self::expectException(RouterException::class);

        $this->makeLibrary()->route('missing');
    }

    public function testRouteThrowsForCurrentRouteWithoutRoute(): void
    {
        self::expectException(RouterException::class);

        $this->makeLibrary()->route();
    }

    public function testRouteThrowsForCurrentRouteWithArgumentsWithoutRoute(): void
    {
        self::expectException(RouterException::class);

        $this->makeLibrary()->route(
            [
                'page' => '2',
            ],
        );
    }

    public function testRouteReturnsUrlForCurrentRoute(): void
    {
        $library = $this->makeLibrary(
            request: $this->makeRequest(
                route: new DispatchableRoute(
                    route: new Route(
                        method: null,
                        path: '/home',
                        controller: self::class,
                        action: 'index',
                    ),
                ),
            ),
        );

        self::assertSame('/home', $library->route());
    }

    public function testRouteReturnsUrlForCurrentRouteWithNewArguments(): void
    {
        $library = $this->makeLibrary(
            request: $this->makeRequest(
                route: new DispatchableRoute(
                    route: new Route(
                        method: null,
                        path: '/home',
                        controller: self::class,
                        action: 'index',
                    ),
                ),
            ),
        );

        self::assertSame(
            '/home',
            $library->route(
                name: [
                    'extra' => 'value',
                ],
            ),
        );
    }

    public function testRouteKeepsStickyPrefixArgumentsForNamedRoute(): void
    {
        $billing = $this->makeStickyRoute(
            name: 'billing',
            path: '/{?tenant}/billing',
        );

        $library = $this->makeLibrary(
            request: $this->makeRequest(
                route: new DispatchableRoute(
                    route: $this->makeStickyRoute(
                        name: 'home',
                        path: '/{?tenant}/home',
                    ),
                    arguments: [
                        'tenant' => 'acme',
                    ],
                ),
            ),
            router: new StaticRouter(
                routes: [
                    $billing,
                ],
            ),
        );

        self::assertSame('/acme/billing', $library->route('billing'));
        self::assertSame(
            '/billing',
            $library->route(
                name: 'billing',
                args: [
                    'tenant' => null,
                ],
            ),
        );
    }

    public function testRouteDropsArgumentPassedAsNullForCurrentRoute(): void
    {
        $library = $this->makeLibrary(
            request: $this->makeRequest(
                route: new DispatchableRoute(
                    route: $this->makeStickyRoute(
                        name: 'home',
                        path: '/{?tenant}/home',
                    ),
                    arguments: [
                        'tenant' => 'acme',
                    ],
                ),
            ),
        );

        self::assertSame(
            '/home',
            $library->route(
                name: [
                    'tenant' => null,
                ],
            ),
        );
    }
}
