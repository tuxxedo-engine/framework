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

namespace Tuxxedo\Serializer\Converter;

use Tuxxedo\Serializer\PropertyContextInterface;
use Tuxxedo\Serializer\SerializerException;
use Tuxxedo\Serializer\ValueConverterInterface;
use Tuxxedo\Uuid\IdentifierInterface;
use Tuxxedo\Uuid\UuidException;

class IdentifierConverter implements ValueConverterInterface
{
    public static function supports(
        string $type,
    ): bool {
        return \is_a($type, IdentifierInterface::class, true);
    }

    public function decode(
        mixed $value,
        PropertyContextInterface $property,
    ): mixed {
        /** @var class-string<IdentifierInterface> $type */
        $type = $property->typeName;

        if (!\is_string($value) || \interface_exists($type)) {
            throw SerializerException::fromInvalidIdentifier($type);
        }

        try {
            return $type::fromString($value);
        } catch (UuidException) {
            throw SerializerException::fromInvalidIdentifier($type);
        }
    }

    public function encode(
        mixed $value,
        PropertyContextInterface $property,
    ): mixed {
        if (!$value instanceof IdentifierInterface) {
            throw SerializerException::fromInvalidIdentifier(IdentifierInterface::class);
        }

        return $value->value;
    }
}
