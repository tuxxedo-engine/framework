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

namespace Unit\View\Lumi\Lexer\Handler\Block;

use PHPUnit\Framework\TestCase;
use Support\View\Lumi\Lexer\TokenAssertionsTrait;
use Tuxxedo\View\Lumi\Lexer\Expression\ExpressionLexer;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\BlockHandlerState;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\EndLumiBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\LumiBlockHandler;
use Tuxxedo\View\Lumi\Lexer\LexerException;
use Tuxxedo\View\Lumi\Lexer\LexerState;
use Tuxxedo\View\Lumi\Lexer\TextCapture;
use Tuxxedo\View\Lumi\Syntax\Token\TokenInterface;

class LumiBlockHandlerTest extends TestCase
{
    use TokenAssertionsTrait;

    private LumiBlockHandler $lumiHandler;
    private EndLumiBlockHandler $endLumiHandler;
    private ExpressionLexer $expressionLexer;
    private LexerState $state;

    protected function setUp(): void
    {
        $this->lumiHandler = new LumiBlockHandler();
        $this->endLumiHandler = new EndLumiBlockHandler();
        $this->expressionLexer = new ExpressionLexer();
        $this->state = new LexerState();
    }

    public function testLumiHandlerDirectiveIsLumi(): void
    {
        self::assertSame(
            'lumi',
            $this->lumiHandler->directive,
        );
    }

    public function testLumiHandlerLexReturnsNoTokens(): void
    {
        self::assertSame(
            [],
            $this->lexLumi(
                line: 1,
                theme: 'php',
            ),
        );
    }

    public function testLumiHandlerLexBeginsCaptureWithTheme(): void
    {
        $this->lexLumi(
            line: 2,
            theme: 'php',
        );

        $capture = $this->state->capture;

        self::assertNotNull($capture);
        self::assertSame('lumi', $capture->directive);
        self::assertSame('endlumi', $capture->endDirective);
        self::assertSame('{%', $capture->endSequence);
        self::assertSame(2, $capture->line);
        self::assertSame(
            [
                'theme' => 'php',
            ],
            $capture->context,
        );
    }

    public function testLumiHandlerLexThrowsWhenACaptureIsAlreadyOpen(): void
    {
        $this->state->beginCapture(
            new TextCapture(
                directive: 'raw',
                endDirective: 'endraw',
                endSequence: '{%',
                line: 1,
            ),
        );

        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 3: "lumi" cannot start inside "raw" opened on line 1');

        $this->lexLumi(
            line: 3,
            theme: 'php',
        );
    }

    public function testLumiHandlerLexThrowsOnEmptyThemeAtTheOpeningTag(): void
    {
        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 4: invalid highlight theme ""');

        $this->lexLumi(
            line: 4,
            theme: '',
        );
    }

    public function testLumiHandlerLexThrowsOnThemeContainingDigits(): void
    {
        $this->expectException(LexerException::class);

        $this->lexLumi(
            line: 1,
            theme: 'php5',
        );
    }

    public function testLumiHandlerLexThrowsOnThemeContainingSpecialCharacters(): void
    {
        $this->expectException(LexerException::class);

        $this->lexLumi(
            line: 1,
            theme: 'html-tag',
        );
    }

    public function testLumiHandlerLexDoesNotBeginCaptureOnInvalidTheme(): void
    {
        try {
            $this->lexLumi(
                line: 1,
                theme: 'php5',
            );

            self::fail('An invalid theme must throw');
        } catch (LexerException) {
        }

        self::assertNull($this->state->capture);
    }

    public function testEndLumiHandlerDirectiveIsEndLumi(): void
    {
        self::assertSame(
            'endlumi',
            $this->endLumiHandler->directive,
        );
    }

    public function testEndLumiHandlerLexEmitsLumiTokenWithThemeAndSource(): void
    {
        $this->lexLumi(
            line: 1,
            theme: 'php',
        );

        $this->state->appendCapture('echo "hello";');

        $tokens = $this->lexEndLumi(
            line: 2,
        );

        self::assertCount(1, $tokens);

        $this->assertLumiToken(
            token: $tokens[0],
            expectedLine: 2,
            expectedOp1: 'php',
            expectedOp2: 'echo "hello";',
        );
    }

    public function testEndLumiHandlerLexAcceptsMixedCaseTheme(): void
    {
        $this->lexLumi(
            line: 1,
            theme: 'Html',
        );

        $this->state->appendCapture('<div></div>');

        $tokens = $this->lexEndLumi(
            line: 1,
        );

        $this->assertLumiToken(
            token: $tokens[0],
            expectedLine: 1,
            expectedOp1: 'Html',
            expectedOp2: '<div></div>',
        );
    }

    public function testEndLumiHandlerLexEndsCapture(): void
    {
        $this->lexLumi(
            line: 1,
            theme: 'php',
        );

        $this->state->appendCapture('content');

        $this->lexEndLumi(
            line: 2,
        );

        self::assertNull($this->state->capture);
        self::assertSame('', $this->state->captureBuffer);
    }

    public function testEndLumiHandlerLexThrowsWhenNoCaptureIsOpen(): void
    {
        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 9: "endlumi" has no matching opening tag');

        $this->lexEndLumi(
            line: 9,
        );
    }

    public function testEndLumiHandlerEmitsSourceAccumulatedDuringLumiState(): void
    {
        $this->lexLumi(
            line: 1,
            theme: 'php',
        );

        $this->state->appendCapture('echo ');
        $this->state->appendCapture('"hello";');

        $tokens = $this->lexEndLumi(
            line: 3,
        );

        self::assertCount(1, $tokens);

        $this->assertLumiToken(
            token: $tokens[0],
            expectedLine: 3,
            expectedOp1: 'php',
            expectedOp2: 'echo "hello";',
        );
    }

    /**
     * @return TokenInterface[]
     */
    private function lexLumi(
        int $line,
        string $theme,
    ): array {
        return $this->lumiHandler->lex(
            startingLine: $line,
            expression: $theme,
            expressionLexer: $this->expressionLexer,
            state: $this->state,
            blockState: BlockHandlerState::EXPRESSIVE,
        );
    }

    /**
     * @return TokenInterface[]
     */
    private function lexEndLumi(
        int $line,
    ): array {
        return $this->endLumiHandler->lex(
            startingLine: $line,
            expression: '',
            expressionLexer: $this->expressionLexer,
            state: $this->state,
            blockState: BlockHandlerState::STANDALONE,
        );
    }
}
