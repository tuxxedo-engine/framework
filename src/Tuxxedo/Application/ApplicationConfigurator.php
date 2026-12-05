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

namespace Tuxxedo\Application;

use Tuxxedo\Config\Config;
use Tuxxedo\Config\ConfigInterface;
use Tuxxedo\Container\Container;
use Tuxxedo\Container\ContainerInterface;
use Tuxxedo\Debug\Config\DebugConfigInterface;
use Tuxxedo\Debug\DebugErrorHandler;
use Tuxxedo\Env\EnvInterface;
use Tuxxedo\Event\EventsManager;
use Tuxxedo\Event\EventsManagerInterface;
use Tuxxedo\Http\Kernel\Dispatcher;
use Tuxxedo\Http\Kernel\DispatcherInterface;
use Tuxxedo\Http\Kernel\ErrorHandlerInterface;
use Tuxxedo\Http\Kernel\Kernel;
use Tuxxedo\Http\Kernel\KernelInterface;
use Tuxxedo\Http\Request\Middleware\MiddlewareInterface;
use Tuxxedo\Http\Response\ResponseEmitter;
use Tuxxedo\Http\Response\ResponseEmitterInterface;
use Tuxxedo\Http\Url\Url;
use Tuxxedo\Http\Url\UrlException;
use Tuxxedo\Http\Url\UrlInterface;
use Tuxxedo\Router\DynamicRouter;
use Tuxxedo\Router\RouterInterface;
use Tuxxedo\Router\StaticRouter;

class ApplicationConfigurator extends AbstractConfigurator implements ApplicationConfiguratorInterface
{
    public private(set) ?string $defaultRouterDirectory = null;
    public private(set) ?string $defaultRouterBaseNamespace = null;
    public private(set) bool $defaultRouterStrictMode = true;
    public private(set) ?RouterInterface $router = null;

    public private(set) array $middleware = [];
    public private(set) array $exceptionHandlers = [];
    public private(set) array $defaultExceptionHandlers = [];

    /**
     * @var list<string>
     */
    public private(set) array $routeFiles = [];

    final public function __construct(
        public private(set) string $appName = '',
        public private(set) string $appVersion = '',
        public private(set) Environment $appEnvironment = Environment::PRODUCTION,
        public private(set) UrlInterface $appUrl = new Url(
            path: '/',
        ),
        ?ConfigInterface $config = null,
        ?ContainerInterface $container = null,
    ) {
        parent::__construct(
            config: $config,
            container: $container,
        );
    }

    public static function createFromConfigFile(
        string $file,
        ?ContainerInterface $container = null,
        ?EnvInterface $env = null,
    ): static {
        $container ??= new Container();

        if ($env !== null) {
            $container->singleton($env);
        }

        $config = Config::createFromFile($container, $file);
        $appConfig = self::resolveAppConfig($container);

        return new static(
            appName: $appConfig->name,
            appVersion: $appConfig->version,
            appEnvironment: $appConfig->environment,
            appUrl: self::parseAppUrl($appConfig->url),
            container: $container,
            config: $config,
        );
    }

    public static function createFromConfigDirectory(
        string $directory,
        ?ContainerInterface $container = null,
        ?EnvInterface $env = null,
    ): static {
        $container ??= new Container();

        if ($env !== null) {
            $container->singleton($env);
        }

        $config = Config::createFromDirectory($container, $directory);
        $appConfig = self::resolveAppConfig($container);

        return new static(
            appName: $appConfig->name,
            appVersion: $appConfig->version,
            appEnvironment: $appConfig->environment,
            appUrl: self::parseAppUrl($appConfig->url),
            container: $container,
            config: $config,
        );
    }

    public function withAppName(
        string $name,
    ): self {
        $this->appName = $name;

        return $this;
    }

    public function withAppVersion(
        string $version,
    ): self {
        $this->appVersion = $version;

        return $this;
    }

    public function withAppEnvironment(
        Environment $environment,
    ): self {
        $this->appEnvironment = $environment;

        return $this;
    }

    public function withAppUrl(
        UrlInterface|string $url,
    ): self {
        $this->appUrl = $url instanceof UrlInterface
            ? $url
            : self::parseAppUrl($url);

        return $this;
    }

    public function withDefaultRouter(
        string $directory,
        string $baseNamespace = '\App\Controllers\\',
        bool $strictMode = true,
    ): self {
        $this->router = null;
        $this->routeFiles = [];
        $this->defaultRouterDirectory = $directory;
        $this->defaultRouterBaseNamespace = $baseNamespace;
        $this->defaultRouterStrictMode = $strictMode;

        return $this;
    }

    public function withRouter(
        RouterInterface $router,
    ): self {
        $this->router = $router;
        $this->routeFiles = [];
        $this->defaultRouterDirectory = null;
        $this->defaultRouterBaseNamespace = null;

        return $this;
    }

    public function withRouteFile(
        string $file,
    ): self {
        $this->router = null;
        $this->defaultRouterDirectory = null;
        $this->defaultRouterBaseNamespace = null;
        $this->routeFiles[] = $file;

        return $this;
    }

    public function withoutRouteFiles(): self
    {
        $this->routeFiles = [];

        return $this;
    }

    public function withoutMiddleware(): self
    {
        $this->middleware = [];

        return $this;
    }

    public function withMiddleware(
        \Closure|string|MiddlewareInterface $middleware,
    ): self {
        $this->middleware[] = $middleware;

        return $this;
    }

    public function withoutExceptionHandlers(): self
    {
        $this->exceptionHandlers = [];

        return $this;
    }

    public function withExceptionHandler(
        string $exceptionClass,
        \Closure|string|ErrorHandlerInterface $handler,
    ): self {
        $this->exceptionHandlers[$exceptionClass] ??= [];
        $this->exceptionHandlers[$exceptionClass][] = $handler;

        return $this;
    }

    public function withoutDefaultExceptionHandlers(): self
    {
        $this->defaultExceptionHandlers = [];

        return $this;
    }

    public function withDefaultExceptionHandler(
        \Closure|string|ErrorHandlerInterface $handler,
    ): self {
        $this->defaultExceptionHandlers[] = $handler;

        return $this;
    }

    public function build(): KernelInterface
    {
        $container = $this->container ?? new Container();

        $container->singleton($container);
        $container->singleton($this->config ?? Config::class);

        if (!$container->isBound(ResponseEmitterInterface::class)) {
            $container->singleton(ResponseEmitter::class);
        }

        if (!$container->isBound(DispatcherInterface::class)) {
            $container->singleton(Dispatcher::class);
        }

        if (!$container->isBound(EventsManagerInterface::class)) {
            $container->singleton(EventsManager::class);
        }

        if ($this->router !== null) {
            $container->singleton($this->router);
        } elseif ($this->routeFiles !== []) {
            $container->singletonLazy(
                RouterInterface::class,
                fn (ContainerInterface $container): RouterInterface => StaticRouter::createFromRouteFiles(
                    container: $container,
                    files: $this->routeFiles,
                ),
            );
        } elseif (
            ($defaultRouterDirectory = $this->defaultRouterDirectory) !== null &&
            ($defaultRouterBaseNamespace = $this->defaultRouterBaseNamespace) !== null
        ) {
            $container->singletonLazy(
                RouterInterface::class,
                fn (ContainerInterface $container): RouterInterface => DynamicRouter::createFromDirectory(
                    container: $container,
                    directory: $defaultRouterDirectory,
                    baseNamespace: $defaultRouterBaseNamespace,
                    strictMode: $this->defaultRouterStrictMode,
                ),
            );
        } else {
            $container->singletonLazy(
                RouterInterface::class,
                static fn (): RouterInterface => new StaticRouter(
                    routes: [],
                ),
            );
        }

        $this->registerLumi($container);
        $this->registerConnectionManager($container);
        $this->registerStorage($container);
        $this->registerMailManager($container);
        $this->registerHttpClient($container);
        $this->registerCache($container);
        $this->registerLogger($container);

        $container->singletonLazy(
            KernelInterface::class,
            function (ContainerInterface $container): KernelInterface {
                $defaultExceptionHandlers = $this->defaultExceptionHandlers;

                if (
                    $this->appEnvironment === Environment::DEVELOPMENT &&
                    $container->isBound(DebugConfigInterface::class)
                ) {
                    $defaultExceptionHandlers = [
                        new DebugErrorHandler(
                            container: $container,
                            config: $container->resolve(DebugConfigInterface::class),
                        ),
                        ...$defaultExceptionHandlers,
                    ];
                }

                return $container->resolve(
                    Kernel::class,
                    [
                        'appName' => $this->appName,
                        'appVersion' => $this->appVersion,
                        'appEnvironment' => $this->appEnvironment,
                        'appUrl' => $this->appUrl,
                        'middleware' => self::narrowMiddleware($container, $this->middleware),
                        'exceptionHandlers' => self::narrowExceptionHandlers($container, $this->exceptionHandlers),
                        'defaultExceptionHandlers' => self::narrowErrorHandlers($container, $defaultExceptionHandlers),
                    ],
                );
            },
        );

        $kernel = $container->resolve(KernelInterface::class);

        $this->loadServiceFiles($container);

        return $kernel;
    }

    /**
     * @throws UrlException
     */
    private static function parseAppUrl(
        string $url,
    ): UrlInterface {
        return $url === ''
            ? new Url(path: '/')
            : Url::parse($url);
    }

    /**
     * @param array<(\Closure(): MiddlewareInterface)|class-string<MiddlewareInterface>|MiddlewareInterface> $middleware
     * @return list<(\Closure(): MiddlewareInterface)|MiddlewareInterface>
     */
    private static function narrowMiddleware(
        ContainerInterface $container,
        array $middleware,
    ): array {
        $narrowed = [];

        foreach ($middleware as $entry) {
            $narrowed[] = \is_string($entry)
                ? static fn (): MiddlewareInterface => $container->resolve($entry)
                : $entry;
        }

        return $narrowed;
    }

    /**
     * @param array<(\Closure(): ErrorHandlerInterface)|class-string<ErrorHandlerInterface>|ErrorHandlerInterface> $handlers
     * @return list<(\Closure(): ErrorHandlerInterface)|ErrorHandlerInterface>
     */
    private static function narrowErrorHandlers(
        ContainerInterface $container,
        array $handlers,
    ): array {
        $narrowed = [];

        foreach ($handlers as $handler) {
            $narrowed[] = \is_string($handler)
                ? static fn (): ErrorHandlerInterface => $container->resolve($handler)
                : $handler;
        }

        return $narrowed;
    }

    /**
     * @param array<class-string<\Throwable>, array<(\Closure(): ErrorHandlerInterface)|class-string<ErrorHandlerInterface>|ErrorHandlerInterface>> $exceptionHandlers
     * @return array<class-string<\Throwable>, list<(\Closure(): ErrorHandlerInterface)|ErrorHandlerInterface>>
     */
    private static function narrowExceptionHandlers(
        ContainerInterface $container,
        array $exceptionHandlers,
    ): array {
        $narrowed = [];

        foreach ($exceptionHandlers as $exceptionClass => $handlers) {
            $narrowed[$exceptionClass] = self::narrowErrorHandlers($container, $handlers);
        }

        return $narrowed;
    }
}
