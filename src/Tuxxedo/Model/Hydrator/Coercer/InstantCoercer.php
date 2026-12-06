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

namespace Tuxxedo\Model\Hydrator\Coercer;

use Tuxxedo\Model\Attribute\Column\DateTimeFormat;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Temporal\Instant;
use Tuxxedo\Temporal\InstantInterface;
use Tuxxedo\Temporal\TimeZone;
use Tuxxedo\Temporal\TimeZoneInterface;

class InstantCoercer implements CoercerInterface
{
    private readonly string $formatString;

    public function __construct(
        DateTimeFormat|string $format = DateTimeFormat::DEFAULT,
        private readonly ?TimeZoneInterface $forceTimeZone = null,
    ) {
        $this->formatString = $format instanceof DateTimeFormat
            ? $format->value
            : $format;
    }

    public function hydrate(
        string|int|float|bool $value,
    ): InstantInterface {
        if (!\is_string($value)) {
            throw ModelException::fromCoercionFailure(
                coercerClass: static::class,
                expectedType: 'string',
                actualType: \get_debug_type($value),
            );
        }

        $dateTime = \DateTimeImmutable::createFromFormat($this->formatString, $value, TimeZone::utc()->dateTimeZone);

        if ($dateTime === false) {
            throw ModelException::fromCoercionFailure(
                coercerClass: static::class,
                expectedType: \sprintf(
                    'string matching format "%s"',
                    $this->formatString,
                ),
                actualType: \sprintf(
                    'string "%s"',
                    $value,
                ),
            );
        }

        $instant = Instant::fromDateTime(
            dateTime: $dateTime,
        );

        if ($this->forceTimeZone !== null) {
            $instant = $instant->withTimeZone(timeZone: $this->forceTimeZone);
        }

        return $instant;
    }

    public function dehydrate(
        mixed $value,
    ): string {
        if (!$value instanceof InstantInterface) {
            throw ModelException::fromCoercionFailure(
                coercerClass: static::class,
                expectedType: InstantInterface::class,
                actualType: \get_debug_type($value),
            );
        }

        return $value->withTimeZone(timeZone: TimeZone::utc())->format($this->formatString);
    }
}
