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

namespace Unit\Validator\Rule\UuidV4;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Support\Validator\RuleTestingTrait;
use Tuxxedo\Validator\CommonViolationCode;
use Tuxxedo\Validator\Rule\UuidV4\UuidV4Rule;
use Tuxxedo\Validator\Rule\UuidV4\UuidV4ViolationCode;
use Tuxxedo\Validator\ViolationCodeInterface;

class UuidV4RuleTest extends TestCase
{
    use RuleTestingTrait;

    /**
     * @return \Generator<array{0: mixed, 1: (ViolationCodeInterface&\BackedEnum)|null}>
     */
    public static function providesCases(): \Generator
    {
        yield 'valid v4' => [
            '550e8400-e29b-41d4-a716-446655440000',
            null,
        ];

        yield 'v7 fails' => [
            '018f8c46-3f00-7000-8000-abcdef012345',
            UuidV4ViolationCode::INVALID_FORMAT,
        ];

        yield 'bad format' => [
            'not-a-uuid',
            UuidV4ViolationCode::INVALID_FORMAT,
        ];

        yield 'trailing newline fails' => [
            "550e8400-e29b-41d4-a716-446655440000\n",
            UuidV4ViolationCode::INVALID_FORMAT,
        ];

        yield 'wrong type' => [
            42,
            CommonViolationCode::WRONG_TYPE,
        ];

        yield 'null skipped' => [
            null,
            null,
        ];
    }

    #[DataProvider('providesCases')]
    public function testCheck(
        mixed $value,
        ?ViolationCodeInterface $expected,
    ): void {
        $result = $this->runRule(
            rule: new UuidV4Rule(),
            value: $value,
        );

        if ($expected === null) {
            self::assertNull($result);

            return;
        }

        self::assertNotNull($result);
        self::assertSame($expected, $result->code);
    }
}
