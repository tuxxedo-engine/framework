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

namespace Unit\Serializer\Converter;

use Fixture\Serializer\Schedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Serializer\Casting;
use Tuxxedo\Serializer\Converter\TemporalConverter;
use Tuxxedo\Serializer\PropertyContext;
use Tuxxedo\Serializer\SerializerException;
use Tuxxedo\Temporal\Duration;
use Tuxxedo\Temporal\DurationInterface;
use Tuxxedo\Temporal\Instant;
use Tuxxedo\Temporal\InstantInterface;
use Tuxxedo\Temporal\LocalDate;
use Tuxxedo\Temporal\LocalTime;
use Tuxxedo\Temporal\Period;
use Tuxxedo\Temporal\PeriodInterface;
use Tuxxedo\Temporal\TimeZone;
use Tuxxedo\Temporal\TimeZoneInterface;

class TemporalConverterTest extends TestCase
{
    public function testDecodeDefaultsToInstantWithoutType(): void
    {
        $value = new TemporalConverter()->decode('2026-11-08T10:00:00+00:00', self::context(null));

        self::assertInstanceOf(InstantInterface::class, $value);
    }

    public function testDecodeByType(): void
    {
        $converter = new TemporalConverter();

        self::assertInstanceOf(Instant::class, $converter->decode('2026-11-08T10:00:00+00:00', self::context(Instant::class)));
        self::assertInstanceOf(LocalDate::class, $converter->decode('2026-11-08', self::context(LocalDate::class)));
        self::assertInstanceOf(LocalTime::class, $converter->decode('10:00:00', self::context(LocalTime::class)));
    }

    public function testDecodeWithFormat(): void
    {
        $date = new TemporalConverter('d/m/Y')->decode('08/11/2026', self::context(LocalDate::class));

        self::assertInstanceOf(LocalDate::class, $date);
        self::assertSame('2026-11-08', $date->toIso8601());
    }

    public function testDecodeRejectsNonStrings(): void
    {
        try {
            new TemporalConverter()->decode(20261108, self::context(LocalDate::class));

            self::fail('Expected SerializerException was not thrown');
        } catch (SerializerException $exception) {
            self::assertStringContainsString('date and time string', $exception->getMessage());
        }
    }

    public function testDecodeRejectsValuesNotMatchingTheFormat(): void
    {
        try {
            new TemporalConverter('d/m/Y')->decode('2026-11-08', self::context(LocalDate::class));

            self::fail('Expected SerializerException was not thrown');
        } catch (SerializerException $exception) {
            self::assertStringContainsString('"d/m/Y"', $exception->getMessage());
        }
    }

    public function testEncode(): void
    {
        $date = LocalDate::of(2026, 11, 8);

        self::assertSame('2026-11-08', new TemporalConverter()->encode($date, self::context(LocalDate::class)));
        self::assertSame('08/11/2026', new TemporalConverter('d/m/Y')->encode($date, self::context(LocalDate::class)));
    }

    public function testEncodeRejectsNonTemporalValues(): void
    {
        try {
            new TemporalConverter()->encode('2026-11-08', self::context(LocalDate::class));

            self::fail('Expected SerializerException was not thrown');
        } catch (SerializerException $exception) {
            self::assertStringContainsString('date or time value', $exception->getMessage());
        }
    }

    public function testDecodeDuration(): void
    {
        $duration = new TemporalConverter()->decode(
            'PT1H30M',
            self::context(DurationInterface::class),
        );

        self::assertInstanceOf(
            DurationInterface::class,
            $duration,
        );

        self::assertTrue(
            $duration->equals(Duration::fromMinutes(90)),
        );
    }

    public function testDecodeTimeZone(): void
    {
        $zone = new TemporalConverter()->decode(
            'Europe/Copenhagen',
            self::context(TimeZoneInterface::class),
        );

        self::assertInstanceOf(
            TimeZoneInterface::class,
            $zone,
        );

        self::assertSame(
            'Europe/Copenhagen',
            $zone->name,
        );
    }

    public function testDecodePeriod(): void
    {
        $period = new TemporalConverter()->decode(
            '2026-12-06T15:00:00+01:00/2026-12-06T16:00:00+01:00',
            self::context(PeriodInterface::class),
        );

        self::assertInstanceOf(
            PeriodInterface::class,
            $period,
        );

        self::assertSame(
            '2026-12-06T15:00:00+01:00',
            $period->start->toIso8601(),
        );

        self::assertSame(
            '2026-12-06T16:00:00+01:00',
            $period->end->toIso8601(),
        );
    }

    /**
     * @return iterable<string, array{string, class-string, string}>
     */
    public static function invalidValueDataProvider(): iterable
    {
        yield 'duration with days' => [
            'P1D',
            DurationInterface::class,
            'a valid date and time',
        ];

        yield 'unknown time zone' => [
            'Mars/Olympus_Mons',
            TimeZoneInterface::class,
            'a valid date and time',
        ];

        yield 'period without separator' => [
            '2026-12-06T15:00:00+01:00',
            PeriodInterface::class,
            '"start/end"',
        ];

        yield 'inverted period' => [
            '2026-12-06T16:00:00+01:00/2026-12-06T15:00:00+01:00',
            PeriodInterface::class,
            'a valid date and time',
        ];
    }

    /**
     * @param class-string $type
     */
    #[DataProvider('invalidValueDataProvider')]
    public function testDecodeRejectsInvalidValues(
        string $value,
        string $type,
        string $message,
    ): void {
        try {
            new TemporalConverter()->decode(
                $value,
                self::context($type),
            );

            self::fail('Expected SerializerException was not thrown');
        } catch (SerializerException $exception) {
            self::assertStringContainsString(
                $message,
                $exception->getMessage(),
            );
        }
    }

    public function testDecodeRejectsFormatForDuration(): void
    {
        try {
            new TemporalConverter('H:i')->decode(
                'PT1H',
                self::context(DurationInterface::class),
            );

            self::fail('Expected SerializerException was not thrown');
        } catch (SerializerException $exception) {
            self::assertStringContainsString(
                '"' . DurationInterface::class . '" cannot be used with a format',
                $exception->getMessage(),
            );
        }
    }

    public function testEncodeDurationTimeZoneAndPeriod(): void
    {
        $converter = new TemporalConverter();

        self::assertSame(
            'PT1H30M',
            $converter->encode(
                Duration::fromMinutes(90),
                self::context(DurationInterface::class),
            ),
        );

        self::assertSame(
            'Europe/Copenhagen',
            $converter->encode(
                TimeZone::parse('Europe/Copenhagen'),
                self::context(TimeZoneInterface::class),
            ),
        );

        self::assertSame(
            '2026-12-06T15:00:00+01:00/2026-12-06T16:00:00+01:00',
            $converter->encode(
                Period::of(
                    start: Instant::parse('2026-12-06T15:00:00+01:00'),
                    end: Instant::parse('2026-12-06T16:00:00+01:00'),
                ),
                self::context(PeriodInterface::class),
            ),
        );
    }

    public function testEncodeRejectsFormatForDuration(): void
    {
        try {
            new TemporalConverter('H:i')->encode(
                Duration::fromMinutes(90),
                self::context(DurationInterface::class),
            );

            self::fail('Expected SerializerException was not thrown');
        } catch (SerializerException $exception) {
            self::assertStringContainsString(
                '"' . Duration::class . '" cannot be used with a format',
                $exception->getMessage(),
            );
        }
    }

    public function testEncodeRejectsNonTemporalObjects(): void
    {
        try {
            new TemporalConverter()->encode(
                new \stdClass(),
                self::context(LocalDate::class),
            );

            self::fail('Expected SerializerException was not thrown');
        } catch (SerializerException $exception) {
            self::assertStringContainsString(
                'date or time value',
                $exception->getMessage(),
            );
        }
    }

    public function testDecodePeriodWithZoneSuffixes(): void
    {
        $period = new TemporalConverter()->decode(
            '2026-12-06T15:00:00+01:00[Europe/Copenhagen]/2026-12-06T16:00:00+01:00[Europe/Copenhagen]',
            self::context(PeriodInterface::class),
        );

        self::assertInstanceOf(
            PeriodInterface::class,
            $period,
        );

        self::assertSame(
            'Europe/Copenhagen',
            $period->end->toDateTime()->getTimezone()->getName(),
        );
    }

    public function testEncodeLosslessUsesRfc9557(): void
    {
        $converter = new TemporalConverter(
            lossless: true,
        );

        self::assertSame(
            '2026-12-06T15:00:00.123456789+01:00[Europe/Copenhagen]',
            $converter->encode(
                Instant::parse('2026-12-06T15:00:00.123456789+01:00[Europe/Copenhagen]'),
                self::context(InstantInterface::class),
            ),
        );

        self::assertSame(
            '2026-12-06T15:00:00.5+01:00/2026-12-06T16:00:00+01:00',
            $converter->encode(
                Period::of(
                    start: Instant::parse('2026-12-06T15:00:00.5+01:00'),
                    end: Instant::parse('2026-12-06T16:00:00+01:00'),
                ),
                self::context(PeriodInterface::class),
            ),
        );

        self::assertSame(
            'PT1H30M',
            $converter->encode(
                Duration::fromMinutes(90),
                self::context(DurationInterface::class),
            ),
        );
    }

    public function testEncodeDefaultKeepsIso8601(): void
    {
        self::assertSame(
            '2026-12-06T15:00:00+01:00',
            new TemporalConverter()->encode(
                Instant::parse('2026-12-06T15:00:00.123456789+01:00[Europe/Copenhagen]'),
                self::context(InstantInterface::class),
            ),
        );
    }

    public function testSupports(): void
    {
        self::assertTrue(
            TemporalConverter::supports(Duration::class),
        );

        self::assertTrue(
            TemporalConverter::supports(TimeZoneInterface::class),
        );

        self::assertTrue(
            TemporalConverter::supports(PeriodInterface::class),
        );

        self::assertFalse(
            TemporalConverter::supports(\stdClass::class),
        );
    }

    private static function context(
        ?string $typeName,
    ): PropertyContext {
        return new PropertyContext(
            className: Schedule::class,
            propertyName: 'day',
            path: 'day',
            typeName: $typeName,
            nullable: false,
            casting: Casting::STRICT,
        );
    }
}
