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

use Tuxxedo\Exception;

class RouterException extends Exception
{
    public static function fromInvalidClassLikeStructure(
        string $className,
    ): self {
        return new self(
            message: \sprintf(
                '"%s" must be a class',
                $className,
            ),
        );
    }

    public static function fromNonInstantiableMethod(
        string $className,
        string $method,
    ): self {
        return new self(
            message: \sprintf(
                '%s::%s() must not be static or abstract',
                $className,
                $method,
            ),
        );
    }

    public static function fromEmptyPath(
        string $className,
        string $method,
    ): self {
        return new self(
            message: \sprintf(
                '%s::%s() has an empty path without a #[Controller] attribute',
                $className,
                $method,
            ),
        );
    }

    /**
     * @param string[] $names
     */
    public static function fromNotAllArgumentNamesAreUnique(
        string $className,
        string $method,
        array $names,
    ): self {
        return new self(
            message: \sprintf(
                '%s::%s() has a path with non-unique arguments: %s',
                $className,
                $method,
                \join(', ', \array_map(static fn (string $name): string => '"' . $name . '"', $names)),
            ),
        );
    }

    public static function fromHasNoType(
        string $className,
        string $method,
        string $parameter,
    ): self {
        return new self(
            message: \sprintf(
                '%s::%s() with parameter $%s has no type',
                $className,
                $method,
                $parameter,
            ),
        );
    }

    public static function fromUnsupportedNativeType(
        string $className,
        string $method,
        string $parameter,
        string $type,
    ): self {
        return new self(
            message: \sprintf(
                '%s::%s() with parameter $%s (%s) is not supported',
                $className,
                $method,
                $parameter,
                $type,
            ),
        );
    }

    public static function fromUnsupportedType(
        string $className,
        string $method,
        string $parameter,
    ): self {
        return new self(
            message: \sprintf(
                '%s::%s() with parameter $%s has an unsupported type',
                $className,
                $method,
                $parameter,
            ),
        );
    }

    public static function fromOptionalArgumentHasNoDefaultValue(
        string $className,
        string $method,
        string $parameter,
    ): self {
        return new self(
            message: \sprintf(
                '%s::%s() with parameter $%s has no default value',
                $className,
                $method,
                $parameter,
            ),
        );
    }

    public static function fromInvalidUrlArgument(
        string $path,
    ): self {
        return new self(
            message: \sprintf(
                'Generated URL "%s" does not match its route',
                $path,
            ),
        );
    }

    public static function fromInvalidNamedRoute(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Named route "%s" not found',
                $name,
            ),
        );
    }

    public static function fromNoCurrentRoute(): self
    {
        return new self(
            message: 'The current route was requested, but the request has no route',
        );
    }

    public static function fromDuplicateRouteName(
        string $className,
        string $method,
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                '%s::%s() has a route with a non-unique name "%s"',
                $className,
                $method,
                $name,
            ),
        );
    }

    public static function fromArgumentHasNoMatchingParameter(
        string $className,
        string $method,
        string $argument,
    ): self {
        return new self(
            message: \sprintf(
                '%s::%s() has a path argument {%s} that does not match any parameter',
                $className,
                $method,
                $argument,
            ),
        );
    }

    public static function fromRouteArgumentClaimedTwice(
        string $className,
        string $method,
        string $argument,
    ): self {
        return new self(
            message: \sprintf(
                '%s::%s() has a path argument {%s} claimed by more than one parameter attribute',
                $className,
                $method,
                $argument,
            ),
        );
    }

    public static function fromRouteFileNotFound(
        string $path,
    ): self {
        return new self(
            message: \sprintf(
                'Route file "%s" does not exist',
                $path,
            ),
        );
    }

    public static function fromRouteFileInvalidReturn(
        string $path,
    ): self {
        return new self(
            message: \sprintf(
                'Route file "%s" must return a Closure(RouteBuilderInterface): list<RouteInterface>',
                $path,
            ),
        );
    }
}
