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

namespace Unit\Router;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Http\Method;
use Tuxxedo\Router\ArgumentKind;
use Tuxxedo\Router\ArgumentNode;
use Tuxxedo\Router\DispatchableRoute;
use Tuxxedo\Router\DispatchableRouteInterface;
use Tuxxedo\Router\Route;
use Tuxxedo\Router\RouteArgument;
use Tuxxedo\Router\RouteArgumentInterface;
use Tuxxedo\Router\RouterException;

class DispatchableRouteTest extends TestCase
{
    /**
     * @param RouteArgumentInterface[] $arguments
     */
    private function makeRoute(
        string $path = '/home',
        array $arguments = [],
        ?string $regexPath = null,
    ): Route {
        return new Route(
            method: Method::GET,
            path: $path,
            controller: static::class,
            action: 'index',
            regexPath: $regexPath,
            arguments: $arguments,
        );
    }

    private function makeArgument(
        string $name,
        bool $optional = false,
        ?string $mappedName = null,
    ): RouteArgument {
        return new RouteArgument(
            node: new ArgumentNode(
                name: $name,
                kind: ArgumentKind::TYPED_IMPLICIT,
                optional: $optional,
            ),
            mappedName: $mappedName,
            nativeType: 'string',
            allowsNull: false,
            defaultValue: null,
        );
    }

    public function testConstructorExposesRoute(): void
    {
        $route = $this->makeRoute();

        $dispatchable = new DispatchableRoute(route: $route);

        self::assertSame($route, $dispatchable->route);
    }

    public function testConstructorExposesArguments(): void
    {
        $dispatchable = new DispatchableRoute(
            route: $this->makeRoute(),
            arguments: [
                'id' => '1',
            ],
        );

        self::assertSame(
            [
                'id' => '1',
            ],
            $dispatchable->arguments,
        );
    }

    public function testConstructorDefaultsArgumentsToEmptyArray(): void
    {
        $dispatchable = new DispatchableRoute(
            route: $this->makeRoute(),
        );

        self::assertSame([], $dispatchable->arguments);
    }

    public function testImplementsDispatchableRouteInterface(): void
    {
        self::assertInstanceOf(
            DispatchableRouteInterface::class,
            new DispatchableRoute(
                route: $this->makeRoute(),
            ),
        );
    }

    public function testAsUrlReturnsPathDirectlyWhenRouteHasNoArguments(): void
    {
        $dispatchable = new DispatchableRoute(
            route: $this->makeRoute(),
        );

        self::assertSame('/home', $dispatchable->asUrl());
    }

    public function testAsUrlInterpolatesRequiredArgument(): void
    {
        $route = $this->makeRoute(
            path: '/users/{id}',
            arguments: [
                $this->makeArgument('id'),
            ],
        );

        $dispatchable = new DispatchableRoute(
            route: $route,
            arguments: [
                'id' => '42',
            ],
        );

        self::assertSame('/users/42', $dispatchable->asUrl());
    }

    public function testAsUrlInterpolatesMultipleRequiredArguments(): void
    {
        $route = $this->makeRoute(
            path: '/users/{id}/posts/{slug}',
            arguments: [
                $this->makeArgument('id'),
                $this->makeArgument('slug'),
            ],
        );

        $dispatchable = new DispatchableRoute(
            route: $route,
            arguments: [
                'id' => '3',
                'slug' => 'hello-world',
            ],
        );

        self::assertSame('/users/3/posts/hello-world', $dispatchable->asUrl());
    }

    public function testAsUrlReturnsNullWhenRequiredArgumentMissing(): void
    {
        $route = $this->makeRoute(
            path: '/users/{id}',
            arguments: [
                $this->makeArgument('id'),
            ],
        );

        $dispatchable = new DispatchableRoute(
            route: $route,
            arguments: [],
        );

        self::assertNull($dispatchable->asUrl());
    }

    public function testAsUrlOmitsOptionalArgumentWhenMissing(): void
    {
        $route = $this->makeRoute(
            path: '/posts/{?page}',
            arguments: [
                $this->makeArgument(
                    name: 'page',
                    optional: true,
                ),
            ],
        );

        $dispatchable = new DispatchableRoute(
            route: $route,
            arguments: [],
        );

        self::assertSame('/posts', $dispatchable->asUrl());
    }

    public function testAsUrlOmitsOptionalArgumentMatchedAsEmptyString(): void
    {
        $route = $this->makeRoute(
            path: '/{?language}/posts/{id}',
            arguments: [
                $this->makeArgument(
                    name: 'language',
                    optional: true,
                ),
                $this->makeArgument(
                    name: 'id',
                ),
            ],
        );

        $dispatchable = new DispatchableRoute(
            route: $route,
            arguments: [
                'language' => '',
                'id' => '7',
            ],
        );

        self::assertSame('/posts/7', $dispatchable->asUrl());
    }

    public function testAsUrlIncludesOptionalArgumentWhenProvided(): void
    {
        $route = $this->makeRoute(
            path: '/posts/{?page}',
            arguments: [
                $this->makeArgument(
                    name: 'page',
                    optional: true,
                ),
            ],
        );

        $dispatchable = new DispatchableRoute(
            route: $route,
            arguments: [
                'page' => '2',
            ],
        );

        self::assertSame('/posts/2', $dispatchable->asUrl());
    }

    public function testAsUrlResolvesArgumentViaMappedName(): void
    {
        $route = $this->makeRoute(
            path: '/users/{userId}',
            arguments: [
                $this->makeArgument(
                    name: 'userId',
                    mappedName: 'id',
                ),
            ],
        );

        $dispatchable = new DispatchableRoute(
            route: $route,
            arguments: [
                'id' => '9',
            ],
        );

        self::assertSame('/users/9', $dispatchable->asUrl());
    }

    public function testAsUrlReturnsNullWhenRequiredMappedArgumentMissing(): void
    {
        $route = $this->makeRoute(
            path: '/users/{userId}',
            arguments: [
                $this->makeArgument(
                    name: 'userId',
                    mappedName: 'id',
                ),
            ],
        );

        $dispatchable = new DispatchableRoute(
            route: $route,
            arguments: [],
        );

        self::assertNull($dispatchable->asUrl());
    }

    public function testAsUrlPrefersNodeNameOverMappedName(): void
    {
        $route = $this->makeRoute(
            path: '/users/{userId}',
            arguments: [
                $this->makeArgument(
                    name: 'userId',
                    mappedName: 'id',
                ),
            ],
        );

        $dispatchable = new DispatchableRoute(
            route: $route,
            arguments: [
                'userId' => '5',
                'id' => '99',
            ],
        );

        self::assertSame('/users/5', $dispatchable->asUrl());
    }

    public function testAsUrlEncodesArgumentValue(): void
    {
        $dispatchable = new DispatchableRoute(
            route: $this->makeRoute(
                path: '/search/{q}',
                arguments: [
                    $this->makeArgument('q'),
                ],
                regexPath: '#^/search/(?<q>[^/]+)$#D',
            ),
            arguments: [
                'q' => 'a b?x=1#y',
            ],
        );

        self::assertSame(
            '/search/a%20b%3Fx%3D1%23y',
            $dispatchable->asUrl(),
        );
    }

    public function testAsUrlFillsPlaceholderNotPrecededBySlash(): void
    {
        $dispatchable = new DispatchableRoute(
            route: $this->makeRoute(
                path: '/file-{id}',
                arguments: [
                    $this->makeArgument('id'),
                ],
                regexPath: '#^/file-(?<id>[^/]+)$#D',
            ),
            arguments: [
                'id' => '7',
            ],
        );

        self::assertSame(
            '/file-7',
            $dispatchable->asUrl(),
        );
    }

    public function testAsUrlThrowsForValueContainingSlash(): void
    {
        $dispatchable = new DispatchableRoute(
            route: $this->makeRoute(
                path: '/profile/{slug}',
                arguments: [
                    $this->makeArgument('slug'),
                ],
                regexPath: '#^/profile/(?<slug>[^/]+)$#D',
            ),
            arguments: [
                'slug' => 'a/b',
            ],
        );

        $this->expectException(RouterException::class);
        $this->expectExceptionMessage('does not match its route');

        $dispatchable->asUrl();
    }

    public function testAsUrlThrowsForValueThatWouldMakeAProtocolRelativeUrl(): void
    {
        $dispatchable = new DispatchableRoute(
            route: $this->makeRoute(
                path: '/{lang}',
                arguments: [
                    $this->makeArgument('lang'),
                ],
                regexPath: '#^/(?<lang>[^/]+)$#D',
            ),
            arguments: [
                'lang' => '/evil.example',
            ],
        );

        $this->expectException(RouterException::class);
        $this->expectExceptionMessage('does not match its route');

        $dispatchable->asUrl();
    }

    public function testAsUrlThrowsForValueFailingConstraint(): void
    {
        $dispatchable = new DispatchableRoute(
            route: $this->makeRoute(
                path: '/users/{id:\\d+}',
                arguments: [
                    $this->makeArgument('id'),
                ],
                regexPath: '#^/users/(?<id>\\d+)$#D',
            ),
            arguments: [
                'id' => 'abc',
            ],
        );

        $this->expectException(RouterException::class);
        $this->expectExceptionMessage('does not match its route');

        $dispatchable->asUrl();
    }
}
