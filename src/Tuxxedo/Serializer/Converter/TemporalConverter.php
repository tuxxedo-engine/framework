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
use Tuxxedo\Temporal\Duration;
use Tuxxedo\Temporal\DurationInterface;
use Tuxxedo\Temporal\FormattableInterface;
use Tuxxedo\Temporal\Instant;
use Tuxxedo\Temporal\InstantInterface;
use Tuxxedo\Temporal\Iso8601Interface;
use Tuxxedo\Temporal\LocalDate;
use Tuxxedo\Temporal\LocalDateInterface;
use Tuxxedo\Temporal\LocalTime;
use Tuxxedo\Temporal\LocalTimeInterface;
use Tuxxedo\Temporal\Period;
use Tuxxedo\Temporal\PeriodInterface;
use Tuxxedo\Temporal\Rfc9557Interface;
use Tuxxedo\Temporal\TemporalException;
use Tuxxedo\Temporal\TimeZone;
use Tuxxedo\Temporal\TimeZoneInterface;

class TemporalConverter implements ValueConverterInterface
{
    public function __construct(
        public readonly ?string $format = null,
        public readonly bool $lossless = false,
    ) {
    }

    public static function supports(
        string $type,
    ): bool {
        return \is_a($type, Iso8601Interface::class, true) ||
            \is_a($type, TimeZoneInterface::class, true);
    }

    public function decode(
        mixed $value,
        PropertyContextInterface $property,
    ): mixed {
        if (!\is_string($value)) {
            throw SerializerException::fromInvalidValue('a date and time string');
        }

        $type = $property->typeName ?? InstantInterface::class;

        if ($this->format !== null && !\is_a($type, FormattableInterface::class, true)) {
            throw SerializerException::fromUnformattableType($type);
        }

        try {
            if (\is_a($type, DurationInterface::class, true)) {
                return Duration::fromIso8601DurationString($value);
            }

            if (\is_a($type, TimeZoneInterface::class, true)) {
                return TimeZone::parse($value);
            }

            if (\is_a($type, PeriodInterface::class, true)) {
                return self::parsePeriod($value);
            }

            if (\is_a($type, LocalDateInterface::class, true)) {
                if ($this->format === null) {
                    return LocalDate::parse($value);
                }

                $dateTime = $this->parseFormatted($value);

                return LocalDate::of(
                    year: (int) $dateTime->format('Y'),
                    month: (int) $dateTime->format('n'),
                    day: (int) $dateTime->format('j'),
                );
            }

            if (\is_a($type, LocalTimeInterface::class, true)) {
                if ($this->format === null) {
                    return LocalTime::parse($value);
                }

                $dateTime = $this->parseFormatted($value);

                return LocalTime::of(
                    hour: (int) $dateTime->format('G'),
                    minute: (int) $dateTime->format('i'),
                    second: (int) $dateTime->format('s'),
                );
            }

            if ($this->format === null) {
                return Instant::parse($value);
            }

            return Instant::fromDateTime($this->parseFormatted($value));
        } catch (TemporalException) {
            throw SerializerException::fromInvalidValue('a valid date and time');
        }
    }

    public function encode(
        mixed $value,
        PropertyContextInterface $property,
    ): mixed {
        if (!\is_object($value)) {
            throw SerializerException::fromInvalidValue('a date or time value');
        }

        return $this->encodeValue($value);
    }

    /**
     * @throws SerializerException
     */
    public function encodeValue(
        object $value,
    ): string {
        if ($this->format !== null) {
            if (!$value instanceof FormattableInterface) {
                throw SerializerException::fromUnformattableType($value::class);
            }

            return $value->format($this->format);
        }

        if ($this->lossless && $value instanceof Rfc9557Interface) {
            return $value->toRfc9557();
        }

        if ($value instanceof Iso8601Interface) {
            return $value->toIso8601();
        }

        if ($value instanceof TimeZoneInterface) {
            return $value->name;
        }

        throw SerializerException::fromInvalidValue('a date or time value');
    }

    /**
     * @throws TemporalException
     * @throws SerializerException
     */
    private static function parsePeriod(
        string $value,
    ): PeriodInterface {
        $parts = \preg_split('#/(?![^\[\]]*\])#', $value);

        if ($parts === false || \sizeof($parts) !== 2) {
            throw SerializerException::fromInvalidPeriod();
        }

        return Period::of(
            start: Instant::parse($parts[0]),
            end: Instant::parse($parts[1]),
        );
    }

    /**
     * @throws SerializerException
     */
    private function parseFormatted(
        string $value,
    ): \DateTimeImmutable {
        $dateTime = \DateTimeImmutable::createFromFormat('!' . $this->format, $value);

        if ($dateTime === false) {
            throw SerializerException::fromInvalidValue(
                \sprintf(
                    'a date and time in the format "%s"',
                    $this->format,
                ),
            );
        }

        return $dateTime;
    }
}
