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

namespace Tuxxedo\Http\Request\Context;

use Tuxxedo\Http\Header;
use Tuxxedo\Http\HeaderInterface;
use Tuxxedo\Http\HttpException;
use Tuxxedo\Http\WeightedHeader;
use Tuxxedo\Http\WeightedHeaderInterface;
use Tuxxedo\Reflection\EnumHydrator;

class EnvironmentHeaderContext implements HeaderContextInterface
{
    /**
     * @var array<string, string>
     */
    private array $headers = [];

    /**
     * @var array<string, string>
     */
    private array $index = [];

    protected bool $lazilyLoaded = false;

    protected function lazyLoad(): void
    {
        if ($this->lazilyLoaded) {
            return;
        }

        foreach ($_SERVER as $name => $value) {
            if (\str_starts_with($name, 'HTTP_COOKIE') || !\is_scalar($value)) {
                continue;
            }

            if (\str_starts_with($name, 'HTTP_')) {
                $name = \substr($name, 5);
            } elseif ($name !== 'CONTENT_TYPE' && $name !== 'CONTENT_LENGTH') {
                continue;
            }

            $name = \str_replace(' ', '-', \ucwords(\str_replace('_', ' ', \strtolower($name))));
            $this->headers[$name] = (string) $value;
            $this->index[\strtolower($name)] = $name;
        }

        $this->lazilyLoaded = true;
    }

    public function all(): array
    {
        $this->lazyLoad();

        $headers = [];

        foreach ($this->headers as $name => $value) {
            $headers[] = match (true) {
                $this->isWeightedValue($value) => new WeightedHeader(
                    name: $name,
                    value: $value,
                ),
                default => new Header(
                    name: $name,
                    value: $value,
                ),
            };
        }

        return $headers;
    }

    public function has(string $name): bool
    {
        $this->lazyLoad();

        $name = $this->index[\strtolower($name)] ?? $name;

        return \array_key_exists($name, $this->headers);
    }

    public function get(
        string $name,
    ): HeaderInterface {
        $this->lazyLoad();

        $name = $this->index[\strtolower($name)] ?? $name;

        if (!\array_key_exists($name, $this->headers)) {
            throw HttpException::fromInternalServerError();
        }

        if ($this->isWeightedValue($this->headers[$name])) {
            return new WeightedHeader(
                name: $name,
                value: $this->headers[$name],
            );
        }

        return new Header(
            name: $name,
            value: $this->headers[$name],
        );
    }

    public function isWeighted(
        string $name,
    ): bool {
        $this->lazyLoad();

        $name = $this->index[\strtolower($name)] ?? $name;

        if (!\array_key_exists($name, $this->headers)) {
            return false;
        }

        return $this->isWeightedValue($this->headers[$name]);
    }

    public function isWeightedValue(
        HeaderInterface|WeightedHeaderInterface|string $value,
    ): bool {
        if (!\is_string($value)) {
            $value = $value->value;
        }

        return \preg_match('/;\s*[qv]=("?)[0-9.]+\1/', $value) === 1;
    }

    public function getWeighted(
        string $name,
    ): WeightedHeaderInterface {
        $this->lazyLoad();

        $name = $this->index[\strtolower($name)] ?? $name;

        if (
            !\array_key_exists($name, $this->headers) ||
            !$this->isWeightedValue($this->headers[$name])
        ) {
            throw HttpException::fromInternalServerError();
        }

        return new WeightedHeader(
            name: $name,
            value: $this->headers[$name],
        );
    }

    public function int(string $name): int
    {
        $this->lazyLoad();

        $name = $this->index[\strtolower($name)] ?? $name;

        if (!\array_key_exists($name, $this->headers)) {
            throw HttpException::fromInternalServerError();
        }

        return (int) $this->headers[$name];
    }

    public function bool(string $name): bool
    {
        $this->lazyLoad();

        $name = $this->index[\strtolower($name)] ?? $name;

        if (!\array_key_exists($name, $this->headers)) {
            throw HttpException::fromInternalServerError();
        }

        return (bool) $this->headers[$name];
    }

    public function float(string $name): float
    {
        $this->lazyLoad();

        $name = $this->index[\strtolower($name)] ?? $name;

        if (!\array_key_exists($name, $this->headers)) {
            throw HttpException::fromInternalServerError();
        }

        return (float) $this->headers[$name];
    }

    public function string(string $name): string
    {
        $this->lazyLoad();

        $name = $this->index[\strtolower($name)] ?? $name;

        if (!\array_key_exists($name, $this->headers)) {
            throw HttpException::fromInternalServerError();
        }

        return $this->headers[$name];
    }

    /**
     * @template TEnum of \UnitEnum
     *
     * @param class-string<TEnum> $enum
     * @return TEnum&\UnitEnum
     *
     * @throws HttpException
     */
    public function enum(string $name, string $enum): object
    {
        if (!\enum_exists($enum)) {
            throw HttpException::fromInternalServerError(); // @codeCoverageIgnore
        }

        $this->lazyLoad();

        $name = $this->index[\strtolower($name)] ?? $name;

        if (!\array_key_exists($name, $this->headers)) {
            throw HttpException::fromInternalServerError();
        }

        $case = EnumHydrator::hydrateCaseInsensitive(
            enumClass: $enum,
            value: $this->headers[$name],
        );

        if ($case === null) {
            throw HttpException::fromInternalServerError();
        }

        return $case;
    }
}
