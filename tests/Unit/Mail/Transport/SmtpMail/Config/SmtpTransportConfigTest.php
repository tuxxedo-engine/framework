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

namespace Unit\Mail\Transport\SmtpMail\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Mail\MailException;
use Tuxxedo\Mail\Transport\SmtpMail\Config\SmtpTransportConfig;

class SmtpTransportConfigTest extends TestCase
{
    /**
     * @return array<string, array{int, int, int, int}>
     */
    public static function invalidValueProvider(): array
    {
        return [
            'connect timeout zero' => [
                587,
                0,
                30,
                0,
            ],
            'connect timeout negative' => [
                587,
                -1,
                30,
                0,
            ],
            'read timeout zero' => [
                587,
                30,
                0,
                0,
            ],
            'reuse limit negative' => [
                587,
                30,
                30,
                -1,
            ],
            'port zero' => [
                0,
                30,
                30,
                0,
            ],
            'port above range' => [
                65536,
                30,
                30,
                0,
            ],
        ];
    }

    #[DataProvider('invalidValueProvider')]
    public function testRejectsInvalidValue(
        int $port,
        int $connectTimeout,
        int $readTimeout,
        int $reuseLimit,
    ): void {
        $this->expectException(MailException::class);

        new SmtpTransportConfig(
            port: $port,
            connectTimeout: $connectTimeout,
            readTimeout: $readTimeout,
            reuseLimit: $reuseLimit,
        );
    }

    public function testAcceptsDefaultsAndBoundaryValues(): void
    {
        $defaults = new SmtpTransportConfig();

        self::assertSame(587, $defaults->port);

        $lowest = new SmtpTransportConfig(
            port: 1,
            connectTimeout: 1,
            readTimeout: 1,
            reuseLimit: 0,
        );

        self::assertSame(1, $lowest->port);

        $highest = new SmtpTransportConfig(
            port: 65535,
        );

        self::assertSame(65535, $highest->port);
    }
}
