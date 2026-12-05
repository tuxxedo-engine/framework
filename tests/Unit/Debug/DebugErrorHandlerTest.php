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

namespace Unit\Debug;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Container\Container;
use Tuxxedo\Debug\Config\DebugConfig;
use Tuxxedo\Debug\DebugErrorHandler;

class DebugErrorHandlerTest extends TestCase
{
    protected function tearDown(): void
    {
        /** @var bool $value */
        $value = (new \ReflectionProperty(DebugErrorHandler::class, 'registeredPhpErrorHandler'))->getValue();

        if ($value) {
            DebugErrorHandler::restorePhpErrorHandler();
        }
    }

    private static function makeConfig(
        bool $registerPhpErrorHandler = true,
    ): DebugConfig {
        return new DebugConfig(
            alwaysShow: false,
            rootPath: '/tmp',
            registerPhpErrorHandler: $registerPhpErrorHandler,
        );
    }

    public function testConstructorRegistersErrorHandlerByDefault(): void
    {
        $handler = new DebugErrorHandler(
            container: new Container(),
            config: self::makeConfig(),
        );

        self::expectException(\ErrorException::class);

        $errorReporting = \error_reporting(\E_ALL);

        try {
            \trigger_error('test error', \E_USER_WARNING);
        } finally {
            \error_reporting($errorReporting);
        }
    }

    public function testConstructorSkipsRegistration(): void
    {
        $handler = new DebugErrorHandler(
            container: new Container(),
            config: self::makeConfig(
                registerPhpErrorHandler: false,
            ),
        );

        $property = new \ReflectionProperty(DebugErrorHandler::class, 'registeredPhpErrorHandler');

        self::assertFalse($property->getValue());
    }

    public function testRegisterPhpErrorHandlerConvertsErrorToException(): void
    {
        DebugErrorHandler::registerPhpErrorHandler();

        self::expectException(\ErrorException::class);

        $errorReporting = \error_reporting(\E_ALL);

        try {
            \trigger_error('test error', \E_USER_WARNING);
        } finally {
            \error_reporting($errorReporting);
        }
    }

    public function testRegisterPhpErrorHandlerIgnoresSuppressedErrors(): void
    {
        DebugErrorHandler::registerPhpErrorHandler();

        $errorReporting = \error_reporting(\E_ALL);

        self::expectNotToPerformAssertions();

        try {
            @\trigger_error('test error', \E_USER_WARNING);
        } finally {
            \error_reporting($errorReporting);
        }
    }

    public function testRegisterPhpErrorHandlerIgnoresMaskedErrors(): void
    {
        DebugErrorHandler::registerPhpErrorHandler();

        $errorReporting = \error_reporting(\E_ALL & ~\E_USER_NOTICE);

        self::expectNotToPerformAssertions();

        try {
            \trigger_error('test error', \E_USER_NOTICE);
        } finally {
            \error_reporting($errorReporting);
        }
    }

    public function testRegisterPhpErrorHandlerSetsStaticFlag(): void
    {
        DebugErrorHandler::registerPhpErrorHandler();

        $property = new \ReflectionProperty(DebugErrorHandler::class, 'registeredPhpErrorHandler');

        self::assertTrue($property->getValue());
    }

    public function testRestorePhpErrorHandlerClearsStaticFlag(): void
    {
        DebugErrorHandler::registerPhpErrorHandler();
        DebugErrorHandler::restorePhpErrorHandler();

        $property = new \ReflectionProperty(DebugErrorHandler::class, 'registeredPhpErrorHandler');

        self::assertFalse($property->getValue());
    }

    public function testDestructorRestoresHandlerWhenRegistered(): void
    {
        $handler = new DebugErrorHandler(
            container: new Container(),
            config: self::makeConfig(),
        );

        unset($handler);

        $property = new \ReflectionProperty(DebugErrorHandler::class, 'registeredPhpErrorHandler');

        self::assertFalse($property->getValue());
    }

    public function testDestructorDoesNothingWhenNotRegistered(): void
    {
        $handler = new DebugErrorHandler(
            container: new Container(),
            config: self::makeConfig(
                registerPhpErrorHandler: false,
            ),
        );

        unset($handler);

        $property = new \ReflectionProperty(DebugErrorHandler::class, 'registeredPhpErrorHandler');

        self::assertFalse($property->getValue());
    }
}
