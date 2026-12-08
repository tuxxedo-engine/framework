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

use Fixture\View\Lumi\Lexer\Lexer\IfCloseHandler;
use Fixture\View\Lumi\Lexer\Lexer\IfCloseToken;
use Fixture\View\Lumi\Lexer\Lexer\IfOpenHandler;
use Fixture\View\Lumi\Lexer\Lexer\IfOpenToken;
use Fixture\View\Lumi\Lexer\Lexer\NoopHandler;
use Fixture\View\Lumi\Lexer\Lexer\RawEnterHandler;
use Fixture\View\Lumi\Lexer\Lexer\RawExitHandler;
use Fixture\View\Lumi\Lexer\Lexer\StateLeakingHandler;
use Fixture\View\Lumi\Lexer\Lexer\WrapHandler;
use PHPUnit\Framework\TestCase;
use Support\View\Lumi\Lexer\TokenAssertionsTrait;
use Tuxxedo\View\Lumi\Lexer\Expression\ExpressionLexer;
use Tuxxedo\View\Lumi\Lexer\Handler\TokenHandlerInterface;
use Tuxxedo\View\Lumi\Lexer\Lexer;
use Tuxxedo\View\Lumi\Lexer\LexerException;
use Tuxxedo\View\Lumi\Lexer\LexerState;
use Tuxxedo\View\Lumi\Syntax\TextContext;
use Tuxxedo\View\Lumi\Syntax\Token\TextToken;

class LexerTest extends TestCase
{
    use TokenAssertionsTrait;

    private const string FIXTURE_FILE = __DIR__ . '/../../../../Fixture/View/Lumi/Lexer/Lexer/sample.lumi';

    public function testCreateDefaultExpressionLexerReturnsExpressionLexer(): void
    {
        self::assertInstanceOf(
            ExpressionLexer::class,
            Lexer::createDefaultExpressionLexer(),
        );
    }

    public function testCreateDefaultLexerStateReturnsLexerState(): void
    {
        self::assertInstanceOf(
            LexerState::class,
            Lexer::createDefaultLexerState(),
        );
    }

    public function testCreateWithoutDefaultHandlersExposesProvidedDependencies(): void
    {
        $expressionLexer = new ExpressionLexer();
        $state = new LexerState();

        $lexer = Lexer::createWithoutDefaultHandlers(
            expressionLexer: $expressionLexer,
            state: $state,
        );

        self::assertSame($expressionLexer, $lexer->expressionLexer);
        self::assertSame($state, $lexer->state);
    }

    public function testCreateWithoutDefaultHandlersFallsBackToDefaults(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers();

        self::assertInstanceOf(ExpressionLexer::class, $lexer->expressionLexer);
        self::assertInstanceOf(LexerState::class, $lexer->state);
    }

    public function testCreateDefaultHandlersReturnsTokenHandlerInstances(): void
    {
        $handlers = Lexer::createDefaultHandlers();

        self::assertNotEmpty($handlers);

        foreach ($handlers as $handler) {
            self::assertInstanceOf(TokenHandlerInterface::class, $handler);
        }
    }

    public function testCreateWithDefaultHandlersConstructsLexer(): void
    {
        $lexer = Lexer::createWithDefaultHandlers();

        self::assertInstanceOf(Lexer::class, $lexer);
        self::assertInstanceOf(ExpressionLexer::class, $lexer->expressionLexer);
        self::assertInstanceOf(LexerState::class, $lexer->state);
    }

    public function testCreateWithDefaultHandlersAcceptsAdditionalHandlers(): void
    {
        $lexer = Lexer::createWithDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        self::assertInstanceOf(Lexer::class, $lexer);
    }

    public function testEmptyInputProducesEmptyTokenStream(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers();

        $stream = $lexer->tokenizeByString('');

        self::assertSame([], $stream->tokens);
    }

    public function testPlainTextWithNoHandlersBecomesSingleTextToken(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers();

        $stream = $lexer->tokenizeByString('hello world');

        self::assertCount(1, $stream->tokens);
        self::assertInstanceOf(TextToken::class, $stream->tokens[0]);
        self::assertSame('hello world', $stream->tokens[0]->op1);
        self::assertSame(1, $stream->tokens[0]->line);
    }

    public function testDuplicateStartingSequenceThrowsLexerException(): void
    {
        $this->expectException(LexerException::class);

        Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
                new IfOpenHandler(),
            ],
        );
    }

    public function testSingleHandlerProducesExpectedToken(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('{if user.isActive}');

        self::assertCount(1, $stream->tokens);
        self::assertInstanceOf(IfOpenToken::class, $stream->tokens[0]);
        self::assertSame('user.isActive', $stream->tokens[0]->op1);
        self::assertSame(1, $stream->tokens[0]->line);
    }

    public function testTextSurroundingSingleHandlerEmitsAdjacentTextTokens(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('before {if x} after');

        self::assertCount(3, $stream->tokens);

        self::assertInstanceOf(TextToken::class, $stream->tokens[0]);
        self::assertSame('before ', $stream->tokens[0]->op1);

        self::assertInstanceOf(IfOpenToken::class, $stream->tokens[1]);
        self::assertSame('x', $stream->tokens[1]->op1);

        self::assertInstanceOf(TextToken::class, $stream->tokens[2]);
        self::assertSame(' after', $stream->tokens[2]->op1);
    }

    public function testIfOpenAndCloseHandlersComposeAroundBodyText(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
                new IfCloseHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('{if user.isActive}Something{/if}');

        self::assertCount(3, $stream->tokens);

        self::assertInstanceOf(IfOpenToken::class, $stream->tokens[0]);
        self::assertSame('user.isActive', $stream->tokens[0]->op1);
        self::assertSame(1, $stream->tokens[0]->line);

        self::assertInstanceOf(TextToken::class, $stream->tokens[1]);
        self::assertSame('Something', $stream->tokens[1]->op1);
        self::assertSame(1, $stream->tokens[1]->line);

        self::assertInstanceOf(IfCloseToken::class, $stream->tokens[2]);
        self::assertSame(1, $stream->tokens[2]->line);
    }

    public function testIfBlockTracksLinesAcrossMultilineBody(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
                new IfCloseHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString("{if user.isActive}\n    Something\n{/if}");

        self::assertCount(3, $stream->tokens);

        self::assertInstanceOf(IfOpenToken::class, $stream->tokens[0]);
        self::assertSame(1, $stream->tokens[0]->line);

        self::assertInstanceOf(TextToken::class, $stream->tokens[1]);
        self::assertSame("\n    Something\n", $stream->tokens[1]->op1);

        self::assertInstanceOf(IfCloseToken::class, $stream->tokens[2]);
        self::assertSame(3, $stream->tokens[2]->line);
    }

    public function testHandlerDispatchedAfterLeadingNewlinesReportsCorrectLine(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString("\n\n{if x}");

        self::assertCount(2, $stream->tokens);

        self::assertInstanceOf(TextToken::class, $stream->tokens[0]);
        self::assertSame("\n\n", $stream->tokens[0]->op1);

        self::assertInstanceOf(IfOpenToken::class, $stream->tokens[1]);
        self::assertSame(3, $stream->tokens[1]->line);
    }

    public function testEscapedStartingSequenceIsEmittedAsLiteralText(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('\\{if x}');

        self::assertCount(1, $stream->tokens);
        self::assertInstanceOf(TextToken::class, $stream->tokens[0]);
        self::assertSame('{if x}', $stream->tokens[0]->op1);
    }

    public function testEscapedBackslashBeforeStartingSequenceKeepsTag(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('C:\\Users\\\\{if x}');

        self::assertCount(2, $stream->tokens);
        self::assertInstanceOf(TextToken::class, $stream->tokens[0]);
        self::assertSame('C:\\Users\\', $stream->tokens[0]->op1);
        self::assertInstanceOf(IfOpenToken::class, $stream->tokens[1]);
    }

    public function testOddBackslashesBeforeStartingSequenceEscapeTagAndKeepPairs(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('\\\\\\{if x}');

        self::assertCount(1, $stream->tokens);
        self::assertInstanceOf(TextToken::class, $stream->tokens[0]);
        self::assertSame('\\{if x}', $stream->tokens[0]->op1);
    }

    public function testBackslashesNotBeforeStartingSequenceAreKept(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('a\\\\b {if x}');

        self::assertCount(2, $stream->tokens);
        self::assertInstanceOf(TextToken::class, $stream->tokens[0]);
        self::assertSame('a\\\\b ', $stream->tokens[0]->op1);
    }

    public function testUnclosedTagThrowsLexerException(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 2: "{if " is not closed, write "\\{if " for a literal "{if "');

        $lexer->tokenizeByString("text\n{if user.isActive");
    }

    public function testUnknownTagSuggestsTheClosestTag(): void
    {
        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 1: unknown tag "iff", did you mean "if"?');

        Lexer::createWithDefaultHandlers()->tokenizeByString('{% iff x %}');
    }

    public function testUnknownTagWithoutACloseMatchHasNoSuggestion(): void
    {
        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 1: unknown tag "nonsense"');

        Lexer::createWithDefaultHandlers()->tokenizeByString('{% nonsense %}');
    }

    public function testHandlerLeavingACaptureOpenThrowsLexerException(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new StateLeakingHandler(),
            ],
        );

        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 1: "leak" has no matching "endleak"');

        $lexer->tokenizeByString('{leak}');
    }

    public function testTokenizeByFileProducesSameTokensAsTokenizeByString(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
                new IfCloseHandler(),
            ],
        );

        $stream = $lexer->tokenizeByFile(self::FIXTURE_FILE);

        self::assertCount(5, $stream->tokens);

        self::assertInstanceOf(TextToken::class, $stream->tokens[0]);
        self::assertSame('Hello ', $stream->tokens[0]->op1);

        self::assertInstanceOf(IfOpenToken::class, $stream->tokens[1]);
        self::assertSame('user.isActive', $stream->tokens[1]->op1);

        self::assertInstanceOf(TextToken::class, $stream->tokens[2]);
        self::assertSame('World', $stream->tokens[2]->op1);

        self::assertInstanceOf(IfCloseToken::class, $stream->tokens[3]);

        self::assertInstanceOf(TextToken::class, $stream->tokens[4]);
        self::assertSame('!', $stream->tokens[4]->op1);
    }

    public function testTextAsRawRoundTripEmitsRawMarkedTextTokenAndPreservesAdjacentText(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new RawEnterHandler(),
                new RawExitHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('prefix{raw}body{endraw}suffix');

        self::assertCount(3, $stream->tokens);

        $this->assertTextToken(
            token: $stream->tokens[0],
            expectedLine: 1,
            expectedOp1: 'prefix',
        );

        $this->assertTextToken(
            token: $stream->tokens[1],
            expectedLine: 1,
            expectedOp1: 'body',
            expectedOp2: TextContext::RAW->name,
        );

        $this->assertTextToken(
            token: $stream->tokens[2],
            expectedLine: 1,
            expectedOp1: 'suffix',
        );
    }

    public function testNoopHandlerInsideRawBlockIsAbsorbedIntoRawBuffer(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new RawEnterHandler(),
                new RawExitHandler(),
                new NoopHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('{raw}{noop}body{endraw}');

        self::assertCount(1, $stream->tokens);

        $this->assertTextToken(
            token: $stream->tokens[0],
            expectedLine: 1,
            expectedOp1: '{noop}body',
            expectedOp2: TextContext::RAW->name,
        );
    }

    public function testUnterminatedHandlerInsideRawBlockReportsTheOpenCapture(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new RawEnterHandler(),
                new RawExitHandler(),
                new WrapHandler(),
            ],
        );

        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 1: "raw" has no matching "endraw"');

        $lexer->tokenizeByString('{raw}{wrap unterminated content');
    }

    public function testUnterminatedRawTagReportsItsOpeningLine(): void
    {
        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 2: "raw" has no matching "endraw"');

        Lexer::createWithDefaultHandlers()->tokenizeByString("a\n{% raw %}b");
    }

    public function testUnterminatedLumiTagReportsItsOpeningLine(): void
    {
        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 1: "lumi" has no matching "endlumi"');

        Lexer::createWithDefaultHandlers()->tokenizeByString('{% lumi php %}echo 1;');
    }

    public function testStrayEndRawTagThrowsLexerException(): void
    {
        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 1: "endraw" has no matching opening tag');

        Lexer::createWithDefaultHandlers()->tokenizeByString('a{% endraw %}');
    }

    public function testInvalidLumiThemeIsReportedAtTheOpeningTag(): void
    {
        $this->expectException(LexerException::class);
        $this->expectExceptionMessage('Syntax error on line 1: invalid highlight theme "php5"');

        Lexer::createWithDefaultHandlers()->tokenizeByString("{% lumi php5 %}\necho 1;\n{% endlumi %}");
    }

    public function testLexerStartsCleanAfterAFailedCapture(): void
    {
        $lexer = Lexer::createWithDefaultHandlers();

        try {
            $lexer->tokenizeByString('{% raw %}a');

            self::fail('An unterminated raw tag must throw');
        } catch (LexerException) {
        }

        $stream = $lexer->tokenizeByString('b');

        self::assertCount(1, $stream->tokens);

        $this->assertTextToken(
            token: $stream->tokens[0],
            expectedLine: 1,
            expectedOp1: 'b',
        );
    }

    public function testNonEndSequenceMatchInsideRawBlockIsTreatedAsRawText(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new RawEnterHandler(),
                new RawExitHandler(),
                new NoopHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('{raw}text{noop}{endraw}');

        self::assertCount(1, $stream->tokens);

        $this->assertTextToken(
            token: $stream->tokens[0],
            expectedLine: 1,
            expectedOp1: 'text{noop}',
            expectedOp2: TextContext::RAW->name,
        );
    }

    public function testEscapedStartingSequenceAfterMultibyteTextIsEmittedAsLiteralText(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString('æø\\{if x}');

        self::assertCount(1, $stream->tokens);
        self::assertInstanceOf(TextToken::class, $stream->tokens[0]);
        self::assertSame('æø{if x}', $stream->tokens[0]->op1);
    }

    public function testMultibyteTextAroundTokensIsPreserved(): void
    {
        $lexer = Lexer::createWithoutDefaultHandlers(
            handlers: [
                new IfOpenHandler(),
            ],
        );

        $stream = $lexer->tokenizeByString("Grüße 日本\n{if x}");

        self::assertCount(2, $stream->tokens);
        self::assertInstanceOf(TextToken::class, $stream->tokens[0]);
        self::assertSame("Grüße 日本\n", $stream->tokens[0]->op1);
        self::assertInstanceOf(IfOpenToken::class, $stream->tokens[1]);
        self::assertSame(2, $stream->tokens[1]->line);
    }
}
