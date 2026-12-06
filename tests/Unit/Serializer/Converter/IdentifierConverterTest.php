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

use Fixture\Serializer\Ticket;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Serializer\Casting;
use Tuxxedo\Serializer\Converter\IdentifierConverter;
use Tuxxedo\Serializer\PropertyContext;
use Tuxxedo\Serializer\SerializerException;
use Tuxxedo\Uuid\IdentifierInterface;
use Tuxxedo\Uuid\Ulid;
use Tuxxedo\Uuid\Uuid;

class IdentifierConverterTest extends TestCase
{
    public function testDecodeUuid(): void
    {
        $uuid = new IdentifierConverter()->decode(
            'F47AC10B-58CC-4372-A567-0E02B2C3D479',
            self::context(Uuid::class),
        );

        self::assertInstanceOf(
            Uuid::class,
            $uuid,
        );

        self::assertSame(
            'f47ac10b-58cc-4372-a567-0e02b2c3d479',
            $uuid->value,
        );
    }

    public function testDecodeUlid(): void
    {
        $ulid = new IdentifierConverter()->decode(
            '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            self::context(Ulid::class),
        );

        self::assertInstanceOf(
            Ulid::class,
            $ulid,
        );

        self::assertSame(
            '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            $ulid->value,
        );
    }

    /**
     * @return iterable<string, array{mixed, class-string}>
     */
    public static function invalidValueDataProvider(): iterable
    {
        yield 'malformed uuid' => [
            'not-a-uuid',
            Uuid::class,
        ];

        yield 'malformed ulid' => [
            'not-a-ulid',
            Ulid::class,
        ];

        yield 'non string' => [
            [
                'value' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            ],
            Ulid::class,
        ];

        yield 'interface type' => [
            'f47ac10b-58cc-4372-a567-0e02b2c3d479',
            IdentifierInterface::class,
        ];
    }

    /**
     * @param class-string $type
     */
    #[DataProvider('invalidValueDataProvider')]
    public function testDecodeRejectsInvalidValues(
        mixed $value,
        string $type,
    ): void {
        try {
            new IdentifierConverter()->decode(
                $value,
                self::context($type),
            );

            self::fail('Expected SerializerException was not thrown');
        } catch (SerializerException $exception) {
            self::assertStringContainsString(
                '"' . $type . '" identifier',
                $exception->getMessage(),
            );
        }
    }

    public function testEncode(): void
    {
        self::assertSame(
            '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            new IdentifierConverter()->encode(
                new Ulid(
                    value: '01ARZ3NDEKTSV4RRFFQ69G5FAV',
                ),
                self::context(Ulid::class),
            ),
        );
    }

    public function testEncodeRejectsNonIdentifiers(): void
    {
        $this->expectException(SerializerException::class);

        new IdentifierConverter()->encode(
            '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            self::context(Ulid::class),
        );
    }

    public function testSupports(): void
    {
        self::assertTrue(
            IdentifierConverter::supports(Uuid::class),
        );

        self::assertTrue(
            IdentifierConverter::supports(Ulid::class),
        );

        self::assertFalse(
            IdentifierConverter::supports(\stdClass::class),
        );
    }

    private static function context(
        string $typeName,
    ): PropertyContext {
        return new PropertyContext(
            className: Ticket::class,
            propertyName: 'id',
            path: 'id',
            typeName: $typeName,
            nullable: false,
            casting: Casting::STRICT,
        );
    }
}
