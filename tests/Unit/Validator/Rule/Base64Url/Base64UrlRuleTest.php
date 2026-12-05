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

namespace Unit\Validator\Rule\Base64Url;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Support\Validator\RuleTestingTrait;
use Tuxxedo\Validator\CommonViolationCode;
use Tuxxedo\Validator\Rule\Base64Url\Base64UrlRule;
use Tuxxedo\Validator\Rule\Base64Url\Base64UrlViolationCode;
use Tuxxedo\Validator\ViolationCodeInterface;

class Base64UrlRuleTest extends TestCase
{
    use RuleTestingTrait;

    /**
     * @return \Generator<array{0: mixed, 1: (ViolationCodeInterface&\BackedEnum)|null}>
     */
    public static function providesCases(): \Generator
    {
        yield 'valid unpadded url-safe' => [
            \rtrim(\strtr(\base64_encode('hello world'), '+/', '-_'), '='),
            null,
        ];

        yield 'empty string is valid' => [
            '',
            null,
        ];

        yield 'contains disallowed characters' => [
            'not*valid',
            Base64UrlViolationCode::INVALID_FORMAT,
        ];

        yield 'trailing newline fails' => [
            "aGVsbG8\n",
            Base64UrlViolationCode::INVALID_FORMAT,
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
            rule: new Base64UrlRule(),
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
