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

use Tuxxedo\Router\Compiler\PathCompiler;

readonly class DispatchableRoute implements DispatchableRouteInterface
{
    /**
     * @param array<string, string> $arguments
     */
    public function __construct(
        public RouteInterface $route,
        public array $arguments = [],
    ) {
    }

    public function asUrl(): ?string
    {
        if ($this->route->arguments === []) {
            return $this->route->path;
        }

        foreach ($this->route->arguments as $routeArgument) {
            if (
                !$routeArgument->node->optional &&
                !\array_key_exists($routeArgument->node->name, $this->arguments) &&
                (
                    $routeArgument->mappedName === null ||
                    !\array_key_exists($routeArgument->mappedName, $this->arguments)
                )
            ) {
                return null;
            }
        }

        $path = $this->substitute(
            encode: false,
        );

        if (
            $path !== null &&
            $this->route->regexPath !== null &&
            \preg_match($this->route->regexPath, $path) !== 1
        ) {
            throw RouterException::fromInvalidUrlArgument(
                path: $path,
            );
        }

        return $this->substitute(
            encode: true,
        );
    }

    private function substitute(
        bool $encode,
    ): ?string {
        return \preg_replace_callback(
            PathCompiler::ARGUMENT_REGEX,
            function (array $matches) use ($encode): string {
                $name = $matches[3];
                $value = $this->arguments[$name] ?? null;

                if ($value === null) {
                    foreach ($this->route->arguments as $routeArgument) {
                        if (
                            $routeArgument->node->name === $name &&
                            $routeArgument->mappedName !== null &&
                            \array_key_exists($routeArgument->mappedName, $this->arguments)
                        ) {
                            $value = $this->arguments[$routeArgument->mappedName];

                            break;
                        }
                    }
                }

                if ($value === null || $value === '') {
                    return '';
                }

                return $matches[1] . ($encode
                    ? \rawurlencode($value)
                    : $value);
            },
            $this->route->path,
        );
    }
}
