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

namespace Tuxxedo\Session\Adapter;

use Tuxxedo\Container\DefaultFactory;
use Tuxxedo\Http\SameSite;
use Tuxxedo\Session\Config\SessionConfigInterface;
use Tuxxedo\Session\SessionAdapterInterface;
use Tuxxedo\Session\SessionException;

#[DefaultFactory(PhpSessionAdapter::createFromConfig(...))]
class PhpSessionAdapter implements SessionAdapterInterface
{
    private bool $started = false;

    /**
     * @throws SessionException
     */
    final public function __construct(
        private readonly int $lifetime = 3600,
        private readonly string $path = '/',
        private readonly string $domain = '',
        private readonly bool $httpOnly = true,
        private readonly bool $secure = false,
        private readonly SameSite $sameSite = SameSite::STRICT,
    ) {
        if ($this->sameSite === SameSite::NONE && !$this->secure) {
            throw SessionException::fromSameSiteNoneRequiresSecure();
        }
    }

    public static function createFromConfig(
        SessionConfigInterface $config,
    ): static {
        return new static(
            lifetime: $config->lifetime,
            path: $config->path,
            domain: $config->domain,
            httpOnly: $config->httpOnly,
            secure: $config->secure,
            sameSite: $config->sameSite,
        );
    }

    /**
     * @throws SessionException
     */
    private function startCheck(): void
    {
        if ($this->started) {
            return;
        }

        $this->start();
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    public function start(): static
    {
        if (!$this->started) {
            \session_set_cookie_params(
                lifetime_or_options: [
                    'lifetime' => $this->lifetime,
                    'path' => $this->path,
                    'domain' => $this->domain,
                    'httponly' => $this->httpOnly,
                    'secure' => $this->secure,
                    'samesite' => $this->sameSite->value,
                ],
            ) or throw SessionException::fromCannotStart();

            \session_start(
                options: [
                    'use_strict_mode' => true,
                ],
            ) or throw SessionException::fromCannotStart();

            $this->started = true;
        }

        return $this;
    }

    public function stop(): static
    {
        if ($this->started) {
            $name = \session_name();

            if ($name === false) {
                throw SessionException::fromCannotStop(); // @codeCoverageIgnore
            }

            \session_destroy() or throw SessionException::fromCannotStop();

            \setcookie(
                $name,
                '',
                [
                    'expires' => 1,
                    'path' => $this->path,
                    'domain' => $this->domain,
                    'secure' => $this->secure,
                    'httponly' => $this->httpOnly,
                    'samesite' => $this->sameSite->value,
                ],
            ) or throw SessionException::fromCannotStop();

            $this->started = false;
        }

        return $this;
    }

    public function restart(): static
    {
        return $this->stop()->start();
    }

    public function unset(): static
    {
        $this->startCheck();

        \session_unset();

        return $this;
    }

    public function getIdentifier(): string
    {
        $this->startCheck();

        $identifier = \session_id();

        if ($identifier === false) {
            throw SessionException::fromCannotFetchIdentifier(); // @codeCoverageIgnore
        }

        return $identifier;
    }

    public function regenerateIdentifier(): static
    {
        $this->startCheck();

        if (!\session_regenerate_id(true)) {
            throw SessionException::fromCannotRegenerateIdentifier(); // @codeCoverageIgnore
        }

        return $this;
    }

    public function remove(
        string $name,
    ): void {
        $this->startCheck();

        unset($_SESSION[$name]);
    }

    public function has(
        string $name,
    ): bool {
        $this->startCheck();

        return \array_key_exists($name, $_SESSION);
    }

    public function set(
        string $name,
        mixed $value,
    ): static {
        $this->startCheck();

        if ($value instanceof \UnitEnum) {
            $value = $value->name;
        }

        $_SESSION[$name] = $value;

        return $this;
    }

    public function all(): array
    {
        $this->startCheck();

        return $_SESSION;
    }

    public function getRaw(
        string $name,
        mixed $default = null,
    ): mixed {
        $this->startCheck();

        if (!\array_key_exists($name, $_SESSION)) {
            return $default;
        }

        return $_SESSION[$name];
    }
}
