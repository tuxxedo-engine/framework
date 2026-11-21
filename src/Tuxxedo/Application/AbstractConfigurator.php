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

use Tuxxedo\Application\Config\AppConfigInterface;
use Tuxxedo\Cache\CacheException;
use Tuxxedo\Cache\CacheInterface;
use Tuxxedo\Cache\CacheManager;
use Tuxxedo\Cache\CacheManagerInterface;
use Tuxxedo\Cache\Config\CacheConfigInterface;
use Tuxxedo\Config\ConfigException;
use Tuxxedo\Config\ConfigInterface;
use Tuxxedo\Container\ContainerException;
use Tuxxedo\Container\ContainerInterface;
use Tuxxedo\Database\Config\ConnectionManagerConfigInterface;
use Tuxxedo\Database\ConnectionManager;
use Tuxxedo\Database\ConnectionManagerInterface;
use Tuxxedo\File\Storage\Local\Config\LocalStorageConfigInterface;
use Tuxxedo\File\Storage\Local\LocalStorage;
use Tuxxedo\File\Storage\StorageInterface;
use Tuxxedo\Http\Client\HttpClientConfigurator;
use Tuxxedo\Http\Client\HttpClientConfiguratorInterface;
use Tuxxedo\Http\Client\HttpClientInterface;
use Tuxxedo\Logger\Config\LoggerConfigInterface;
use Tuxxedo\Logger\LoggerInterface;
use Tuxxedo\Mail\MailConfigurator;
use Tuxxedo\Mail\MailConfiguratorInterface;
use Tuxxedo\Mail\MailManagerInterface;
use Tuxxedo\View\Lumi\LumiConfigurator;
use Tuxxedo\View\Lumi\LumiConfiguratorInterface;
use Tuxxedo\View\Lumi\LumiViewRenderInterface;
use Tuxxedo\View\ViewRenderInterface;

abstract class AbstractConfigurator implements AbstractConfiguratorInterface
{
    public private(set) ?LumiConfiguratorInterface $lumiConfigurator = null;
    public private(set) bool $useDefaultLumi = false;

    /**
     * @var (\Closure(LumiConfiguratorInterface $configurator): mixed)|null
     */
    public private(set) ?\Closure $lumiCustomizer = null;

    public private(set) ?ConnectionManagerInterface $connectionManager = null;
    public private(set) bool $useDefaultConnectionManager = false;

    /**
     * @var (\Closure(ConnectionManagerInterface $manager): mixed)|null
     */
    public private(set) ?\Closure $connectionManagerCustomizer = null;

    public private(set) ?StorageInterface $storage = null;
    public private(set) bool $useDefaultStorage = false;
    public private(set) ?MailManagerInterface $mailManager = null;
    public private(set) bool $useDefaultMailManager = false;

    /**
     * @var (\Closure(MailConfiguratorInterface $configurator): mixed)|null
     */
    public private(set) ?\Closure $mailManagerCustomizer = null;

    public private(set) ?HttpClientInterface $httpClient = null;
    public private(set) bool $useDefaultHttpClient = false;

    /**
     * @var (\Closure(HttpClientConfiguratorInterface $configurator): mixed)|null
     */
    public private(set) ?\Closure $httpClientCustomizer = null;

    public private(set) ?CacheManagerInterface $cacheManager = null;
    public private(set) bool $useDefaultCache = false;
    public private(set) ?LoggerInterface $logger = null;
    public private(set) bool $useDefaultLogger = false;

    /**
     * @var list<string>
     */
    public private(set) array $serviceFiles = [];

    public function __construct(
        public private(set) ?ConfigInterface $config = null,
        public private(set) ?ContainerInterface $container = null,
    ) {
    }

    protected static function resolveAppConfig(
        ContainerInterface $container,
    ): AppConfigInterface {
        try {
            return $container->resolve(AppConfigInterface::class);
        } catch (ContainerException $exception) {
            throw ConfigException::fromMissingAppConfig(
                previous: $exception,
            );
        }
    }

    public function withLumi(
        LumiConfiguratorInterface $lumiConfigurator,
    ): static {
        $this->lumiConfigurator = $lumiConfigurator;
        $this->useDefaultLumi = false;
        $this->lumiCustomizer = null;

        return $this;
    }

    /**
     * @param (\Closure(LumiConfiguratorInterface $configurator): mixed)|null $customizer
     */
    public function withDefaultLumi(
        ?\Closure $customizer = null,
    ): static {
        $this->useDefaultLumi = true;
        $this->lumiCustomizer = $customizer;
        $this->lumiConfigurator = null;

        return $this;
    }

    public function withConnectionManager(
        ConnectionManagerInterface $connectionManager,
    ): static {
        $this->connectionManager = $connectionManager;
        $this->useDefaultConnectionManager = false;
        $this->connectionManagerCustomizer = null;

        return $this;
    }

    /**
     * @param (\Closure(ConnectionManagerInterface $manager): mixed)|null $customizer
     */
    public function withDefaultConnectionManager(
        ?\Closure $customizer = null,
    ): static {
        $this->useDefaultConnectionManager = true;
        $this->connectionManagerCustomizer = $customizer;
        $this->connectionManager = null;

        return $this;
    }

    public function withStorage(
        StorageInterface $storage,
    ): static {
        $this->storage = $storage;
        $this->useDefaultStorage = false;

        return $this;
    }

    public function withDefaultStorage(): static
    {
        $this->useDefaultStorage = true;
        $this->storage = null;

        return $this;
    }

    public function withMailManager(
        MailManagerInterface $mailManager,
    ): static {
        $this->mailManager = $mailManager;
        $this->useDefaultMailManager = false;
        $this->mailManagerCustomizer = null;

        return $this;
    }

    /**
     * @param (\Closure(MailConfiguratorInterface $configurator): mixed)|null $customizer
     */
    public function withDefaultMailManager(
        ?\Closure $customizer = null,
    ): static {
        $this->useDefaultMailManager = true;
        $this->mailManagerCustomizer = $customizer;
        $this->mailManager = null;

        return $this;
    }

    public function withHttpClient(
        HttpClientInterface $httpClient,
    ): static {
        $this->httpClient = $httpClient;
        $this->useDefaultHttpClient = false;
        $this->httpClientCustomizer = null;

        return $this;
    }

    /**
     * @param (\Closure(HttpClientConfiguratorInterface $configurator): mixed)|null $customizer
     */
    public function withDefaultHttpClient(
        ?\Closure $customizer = null,
    ): static {
        $this->useDefaultHttpClient = true;
        $this->httpClientCustomizer = $customizer;
        $this->httpClient = null;

        return $this;
    }

    public function withCache(
        CacheManagerInterface $cacheManager,
    ): static {
        $this->cacheManager = $cacheManager;
        $this->useDefaultCache = false;

        return $this;
    }

    public function withDefaultCache(): static
    {
        $this->useDefaultCache = true;
        $this->cacheManager = null;

        return $this;
    }

    public function withLogger(
        LoggerInterface $logger,
    ): static {
        $this->logger = $logger;
        $this->useDefaultLogger = false;

        return $this;
    }

    public function withDefaultLogger(): static
    {
        $this->useDefaultLogger = true;
        $this->logger = null;

        return $this;
    }

    public function withServiceFile(
        string $file,
    ): static {
        $this->serviceFiles[] = $file;

        return $this;
    }

    public function withoutServiceFiles(): static
    {
        $this->serviceFiles = [];

        return $this;
    }

    protected function registerLumi(
        ContainerInterface $container,
    ): void {
        if ($this->lumiConfigurator !== null) {
            $lumiConfigurator = $this->lumiConfigurator;

            $container->singletonLazy(
                LumiViewRenderInterface::class,
                static fn (): LumiViewRenderInterface => $lumiConfigurator->build(),
            );

            $container->alias(
                ViewRenderInterface::class,
                LumiViewRenderInterface::class,
            );

            return;
        }

        if (!$this->useDefaultLumi) {
            return;
        }

        $customizer = $this->lumiCustomizer;

        $container->singletonLazy(
            LumiViewRenderInterface::class,
            static function (ContainerInterface $container) use ($customizer): LumiViewRenderInterface {
                $lumi = LumiConfigurator::fromConfig($container);

                if ($customizer !== null) {
                    $customizer($lumi);
                }

                return $lumi->build();
            },
        );

        $container->alias(
            ViewRenderInterface::class,
            LumiViewRenderInterface::class,
        );
    }

    protected function registerConnectionManager(
        ContainerInterface $container,
    ): void {
        if ($this->connectionManager !== null) {
            $connectionManager = $this->connectionManager;

            $container->singletonLazy(
                ConnectionManagerInterface::class,
                static fn (): ConnectionManagerInterface => $connectionManager,
            );

            return;
        }

        if (!$this->useDefaultConnectionManager) {
            return;
        }

        $customizer = $this->connectionManagerCustomizer;

        $container->singletonLazy(
            ConnectionManagerInterface::class,
            static function (ContainerInterface $container) use ($customizer): ConnectionManagerInterface {
                $manager = ConnectionManager::createFromConfig(
                    container: $container,
                    config: $container->resolve(ConnectionManagerConfigInterface::class),
                );

                if ($customizer !== null) {
                    $customizer($manager);
                }

                return $manager;
            },
        );
    }

    protected function registerStorage(
        ContainerInterface $container,
    ): void {
        if ($this->storage !== null) {
            $storage = $this->storage;

            $container->singletonLazy(
                StorageInterface::class,
                static fn (): StorageInterface => $storage,
            );

            return;
        }

        if (!$this->useDefaultStorage) {
            return;
        }

        $container->singletonLazy(
            StorageInterface::class,
            static fn (ContainerInterface $container): StorageInterface => new LocalStorage(
                config: $container->resolve(LocalStorageConfigInterface::class),
            ),
        );
    }

    protected function registerMailManager(
        ContainerInterface $container,
    ): void {
        if ($this->mailManager !== null) {
            $mailManager = $this->mailManager;

            $container->singletonLazy(
                MailManagerInterface::class,
                static fn (): MailManagerInterface => $mailManager,
            );

            return;
        }

        if (!$this->useDefaultMailManager) {
            return;
        }

        $customizer = $this->mailManagerCustomizer;

        $container->singletonLazy(
            MailManagerInterface::class,
            static function (ContainerInterface $container) use ($customizer): MailManagerInterface {
                $configurator = MailConfigurator::fromConfig($container);

                if ($customizer !== null) {
                    $customizer($configurator);
                }

                return $configurator->build();
            },
        );
    }

    protected function registerHttpClient(
        ContainerInterface $container,
    ): void {
        if ($this->httpClient !== null) {
            $httpClient = $this->httpClient;

            $container->singletonLazy(
                HttpClientInterface::class,
                static fn (): HttpClientInterface => $httpClient,
            );

            return;
        }

        if (!$this->useDefaultHttpClient) {
            return;
        }

        $customizer = $this->httpClientCustomizer;

        $container->singletonLazy(
            HttpClientInterface::class,
            static function (ContainerInterface $container) use ($customizer): HttpClientInterface {
                $configurator = HttpClientConfigurator::fromConfig($container);

                if ($customizer !== null) {
                    $customizer($configurator);
                }

                return $configurator->build();
            },
        );
    }

    protected function registerLogger(
        ContainerInterface $container,
    ): void {
        if ($this->logger !== null) {
            $logger = $this->logger;

            $container->singletonLazy(
                LoggerInterface::class,
                static fn (): LoggerInterface => $logger,
            );

            return;
        }

        if (!$this->useDefaultLogger) {
            return;
        }

        $container->singletonLazy(
            LoggerInterface::class,
            static fn (ContainerInterface $container): LoggerInterface => $container->resolve(LoggerConfigInterface::class)->createLogger($container),
        );
    }

    protected function registerCache(
        ContainerInterface $container,
    ): void {
        if ($this->cacheManager !== null) {
            $cacheManager = $this->cacheManager;

            $container->singletonLazy(
                CacheManagerInterface::class,
                static fn (): CacheManagerInterface => $cacheManager,
            );

            $container->alias(
                CacheInterface::class,
                CacheManagerInterface::class,
            );

            return;
        }

        if (!$this->useDefaultCache) {
            return;
        }

        $container->singletonLazy(
            CacheManagerInterface::class,
            static function (ContainerInterface $container): CacheManagerInterface {
                if (!$container->isBound(CacheConfigInterface::class)) {
                    throw CacheException::fromMissingConfig();
                }

                return CacheManager::createFromConfig(
                    container: $container,
                    config: $container->resolve(CacheConfigInterface::class),
                );
            },
        );

        $container->alias(
            CacheInterface::class,
            CacheManagerInterface::class,
        );
    }

    protected function loadServiceFiles(
        ContainerInterface $container,
    ): void {
        foreach ($this->serviceFiles as $serviceFile) {
            $container->callFile($serviceFile);
        }
    }
}
