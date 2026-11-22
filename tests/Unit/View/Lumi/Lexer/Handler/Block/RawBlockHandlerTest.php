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
use Tuxxedo\View\Lumi\Lexer\Handler\Block\EndRawBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\RawBlockHandler;
use Tuxxedo\View\Lumi\Lexer\LexerException;
use Tuxxedo\View\Lumi\Lexer\LexerState;
use Tuxxedo\View\Lumi\Lexer\TextCapture;
use Tuxxedo\View\Lumi\Syntax\TextContext;
use Tuxxedo\View\Lumi\Syntax\Token\TokenInterface;

class RawBlockHandlerTest extends TestCase
{
    use TokenAssertionsTrait;

    private RawBlockHandler $rawHandler;
    private EndRawBlockHandler $endRawHandler;
    private ExpressionLexer $expressionLexer;
    private LexerState $state;

    protected function setUp(): void
    {
        $this->rawHandler = new RawBlockHandler();
        $this->endRawHandler = new EndRawBlockHandler();
        $this->expressionLexer = new ExpressionLexer();
        $this->state = new LexerState();
    }

    public function testRawHandlerDirectiveIsRaw(): void
    {
        self::assertSame(
            'raw',
            $this->rawHandler->directive,
        );
    }

    public function testRawHandlerLexReturnsNoTokens(): void
    {
        self::assertSame(
            [],
            $this->lexRaw(
                line: 1,
            ),
        );
    }

    public function testRawHandlerLexBeginsCapture(): void
    {
        $this->lexRaw(
            line: 3,
        );

        $capture = $this->state->capture;

        self::assertNotNull($capture);
        self::assertSame('raw', $capture->directive);
        self::assertSame('endraw', $capture->endDirective);
        self::assertSame('{%', $capture->endSequence);
        self::assertSame(3, $capture->line);
        self::assertSame([], $capture->context);
    }

    public function testRawHandlerLexThrowsWhenACaptureIsAlreadyOpen(): void
    {
        $this->state->beginCapture(
            new TextCapture(
                directive: 'lumi',
                endDirective: 'endlumi',
                endSequence: '{%',
                line: 1,
            ),
        );

        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 4: "raw" cannot start inside "lumi" opened on line 1');

        $this->lexRaw(
            line: 4,
        );
    }

    public function testEndRawHandlerDirectiveIsEndRaw(): void
    {
        self::assertSame(
            'endraw',
            $this->endRawHandler->directive,
        );
    }

    public function testEndRawHandlerLexEmitsTextTokenWithRawContext(): void
    {
        $this->lexRaw(
            line: 1,
        );

        $this->state->appendCapture('captured raw content');

        $tokens = $this->lexEndRaw(
            line: 5,
        );

        self::assertCount(1, $tokens);

        $this->assertTextToken(
            token: $tokens[0],
            expectedLine: 5,
            expectedOp1: 'captured raw content',
            expectedOp2: TextContext::RAW->name,
        );
    }

    public function testEndRawHandlerLexEndsCapture(): void
    {
        $this->lexRaw(
            line: 1,
        );

        $this->state->appendCapture('content');

        $this->lexEndRaw(
            line: 2,
        );

        self::assertNull($this->state->capture);
        self::assertSame('', $this->state->captureBuffer);
    }

    public function testEndRawHandlerLexThrowsWhenNoCaptureIsOpen(): void
    {
        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 7: "endraw" has no matching opening tag');

        $this->lexEndRaw(
            line: 7,
        );
    }

    public function testEndRawHandlerEmitsBufferAccumulatedDuringRawState(): void
    {
        $this->lexRaw(
            line: 1,
        );

        $this->state->appendCapture('first chunk ');
        $this->state->appendCapture('second chunk');

        $tokens = $this->lexEndRaw(
            line: 3,
        );

        self::assertCount(1, $tokens);

        $this->assertTextToken(
            token: $tokens[0],
            expectedLine: 3,
            expectedOp1: 'first chunk second chunk',
            expectedOp2: TextContext::RAW->name,
        );
    }

    /**
     * @return TokenInterface[]
     */
    private function lexRaw(
        int $line,
    ): array {
        return $this->rawHandler->lex(
            startingLine: $line,
            expression: '',
            expressionLexer: $this->expressionLexer,
            state: $this->state,
            blockState: BlockHandlerState::STANDALONE,
        );
    }

    /**
     * @return TokenInterface[]
     */
    private function lexEndRaw(
        int $line,
    ): array {
        return $this->endRawHandler->lex(
            startingLine: $line,
            expression: '',
            expressionLexer: $this->expressionLexer,
            state: $this->state,
            blockState: BlockHandlerState::STANDALONE,
        );
    }
}
