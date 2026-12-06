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

namespace Unit\Model\Hydrator\Coercer;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Model\Attribute\Column\DateTimeFormat;
use Tuxxedo\Model\Hydrator\Coercer\InstantCoercer;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Temporal\Instant;
use Tuxxedo\Temporal\InstantInterface;
use Tuxxedo\Temporal\TimeZone;

class InstantCoercerTest extends TestCase
{
    public function testHydrateWithExplicitDateTimeFormatProducesInstant(): void
    {
        $coercer = new InstantCoercer(format: 'Y-m-d H:i:s');

        $instant = $coercer->hydrate(value: '2026-07-16 10:30:45');

        self::assertInstanceOf(InstantInterface::class, $instant);
        self::assertSame('2026-07-16 10:30:45', $instant->format('Y-m-d H:i:s'));
    }

    public function testHydrateWithDefaultFormatAcceptsSqlDateTime(): void
    {
        $coercer = new InstantCoercer();

        $instant = $coercer->hydrate(value: '2026-07-16 10:30:45');

        self::assertInstanceOf(InstantInterface::class, $instant);
        self::assertSame('2026-07-16 10:30:45', $coercer->dehydrate($instant));
    }

    public function testHydrateWithDateTimeFormatEnumProducesInstant(): void
    {
        $coercer = new InstantCoercer(format: DateTimeFormat::UNIX);

        $instant = $coercer->hydrate(value: '1721126400');

        self::assertInstanceOf(InstantInterface::class, $instant);
        self::assertSame(1721126400, $instant->toUnixTimestamp());
    }

    public function testDehydrateRoundTripsAgainstFormat(): void
    {
        $coercer = new InstantCoercer(format: 'Y-m-d H:i:s');

        $rehydrated = $coercer->dehydrate(
            value: $coercer->hydrate(value: '2026-07-16 10:30:45'),
        );

        self::assertSame('2026-07-16 10:30:45', $rehydrated);
    }

    public function testDehydrateOnInstantProducedElsewhereProducesFormattedString(): void
    {
        $coercer = new InstantCoercer(format: 'Y-m-d');
        $instant = Instant::parse(input: '2026-07-16T00:00:00Z');

        self::assertSame('2026-07-16', $coercer->dehydrate(value: $instant));
    }

    public function testHydrateRejectsNonStringInput(): void
    {
        $coercer = new InstantCoercer();

        $caught = null;

        try {
            $coercer->hydrate(value: 1_721_126_400);
        } catch (ModelException $exception) {
            $caught = $exception;
        }

        self::assertInstanceOf(ModelException::class, $caught);
    }

    public function testHydrateRejectsStringNotMatchingFormat(): void
    {
        $coercer = new InstantCoercer(format: 'Y-m-d H:i:s');

        $caught = null;

        try {
            $coercer->hydrate(value: 'not a date');
        } catch (ModelException $exception) {
            $caught = $exception;
        }

        self::assertInstanceOf(ModelException::class, $caught);
    }

    public function testDehydrateRejectsNonInstantValue(): void
    {
        $coercer = new InstantCoercer();

        $caught = null;

        try {
            $coercer->dehydrate(value: 'not an instant');
        } catch (ModelException $exception) {
            $caught = $exception;
        }

        self::assertInstanceOf(ModelException::class, $caught);
    }

    public function testOffsetFormatIsWrittenInUtc(): void
    {
        $coercer = new InstantCoercer(format: 'Y-m-d\TH:i:sP');

        $rehydrated = $coercer->dehydrate(
            value: $coercer->hydrate(value: '2026-07-16T10:30:45+02:00'),
        );

        self::assertSame('2026-07-16T08:30:45+00:00', $rehydrated);
    }

    public function testDefaultFormatStoresInUtc(): void
    {
        $coercer = new InstantCoercer();
        $instant = Instant::parse(input: '2026-07-16T13:00:00+02:00[Europe/Copenhagen]');

        self::assertSame('2026-07-16 11:00:00', $coercer->dehydrate(value: $instant));
    }

    public function testDefaultFormatReadsAsUtcRegardlessOfDefaultTimeZone(): void
    {
        $coercer = new InstantCoercer();
        $original = Instant::parse(input: '2026-07-16T13:00:00+02:00[Europe/Copenhagen]');
        $defaultTimeZone = \date_default_timezone_get();

        \date_default_timezone_set('America/New_York');

        try {
            $rehydrated = $coercer->hydrate(
                value: $coercer->dehydrate(value: $original),
            );
        } finally {
            \date_default_timezone_set($defaultTimeZone);
        }

        self::assertTrue($rehydrated->equals($original));
        self::assertSame('UTC', $rehydrated->toDateTime()->getTimezone()->getName());
    }

    public function testForceTimeZoneAppliesAfterReadingUtc(): void
    {
        $coercer = new InstantCoercer(
            forceTimeZone: TimeZone::parse(input: 'Europe/Copenhagen'),
        );

        $instant = $coercer->hydrate(value: '2026-07-16 11:00:00');

        self::assertSame('2026-07-16 13:00:00', $instant->format('Y-m-d H:i:s'));
        self::assertSame('Europe/Copenhagen', $instant->toDateTime()->getTimezone()->getName());
    }

    public function testForceTimeZoneConvertsHydratedInstant(): void
    {
        $coercer = new InstantCoercer(
            format: 'Y-m-d\TH:i:sP',
            forceTimeZone: TimeZone::parse(input: 'America/New_York'),
        );

        $instant = $coercer->hydrate(value: '2026-07-16T10:30:45+00:00');

        self::assertSame(
            'America/New_York',
            $instant->toDateTime()->getTimezone()->getName(),
        );
    }

    public function testForceTimeZoneNullPassesThroughFormatZone(): void
    {
        $coercer = new InstantCoercer(format: 'Y-m-d\TH:i:sP');

        $instant = $coercer->hydrate(value: '2026-07-16T10:30:45+02:00');

        self::assertSame(
            '+02:00',
            $instant->toDateTime()->getTimezone()->getName(),
        );
    }
}
