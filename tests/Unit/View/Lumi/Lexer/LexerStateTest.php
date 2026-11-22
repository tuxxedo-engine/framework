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

namespace Unit\View\Lumi\Lexer;

use PHPUnit\Framework\TestCase;
use Tuxxedo\View\Lumi\Lexer\LexerException;
use Tuxxedo\View\Lumi\Lexer\LexerState;
use Tuxxedo\View\Lumi\Lexer\TextCapture;

class LexerStateTest extends TestCase
{
    public function testStartsWithoutCapture(): void
    {
        $state = new LexerState();

        self::assertNull($state->capture);
        self::assertSame('', $state->captureBuffer);
    }

    public function testCaptureCollectsTextUntilItEnds(): void
    {
        $state = new LexerState();
        $capture = $this->capture(
            line: 2,
        );

        $state->beginCapture($capture);
        $state->appendCapture('one ');
        $state->appendCapture('two');

        self::assertSame($capture, $state->capture);
        self::assertSame('one two', $state->captureBuffer);

        self::assertSame(
            'one two',
            $state->endCapture(
                directive: 'endverbatim',
                line: 3,
            ),
        );

        self::assertNull($state->capture);
        self::assertSame('', $state->captureBuffer);
    }

    public function testBeginCaptureThrowsWhileAnotherCaptureIsOpen(): void
    {
        $state = new LexerState();

        $state->beginCapture(
            $this->capture(
                line: 1,
            ),
        );

        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 5: "verbatim" cannot start inside "verbatim" opened on line 1');

        $state->beginCapture(
            $this->capture(
                line: 5,
            ),
        );
    }

    public function testEndCaptureThrowsWithoutAnOpenCapture(): void
    {
        $state = new LexerState();

        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 4: "endverbatim" has no matching opening tag');

        $state->endCapture(
            directive: 'endverbatim',
            line: 4,
        );
    }

    public function testEndCaptureThrowsForAnotherEndDirective(): void
    {
        $state = new LexerState();

        $state->beginCapture(
            $this->capture(
                line: 1,
            ),
        );

        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 6: "endraw" has no matching opening tag');

        $state->endCapture(
            directive: 'endraw',
            line: 6,
        );
    }

    public function testResetClearsAnOpenCapture(): void
    {
        $state = new LexerState();

        $state->beginCapture(
            $this->capture(
                line: 1,
            ),
        );

        $state->appendCapture('text');
        $state->reset();

        self::assertNull($state->capture);
        self::assertSame('', $state->captureBuffer);
    }

    private function capture(
        int $line,
    ): TextCapture {
        return new TextCapture(
            directive: 'verbatim',
            endDirective: 'endverbatim',
            endSequence: '{%',
            line: $line,
        );
    }
}
