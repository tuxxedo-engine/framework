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

namespace Unit\View\Lumi\Parser;

use Fixture\View\Lumi\Parser\Parser\BarHandler;
use Fixture\View\Lumi\Parser\Parser\BarNode;
use Fixture\View\Lumi\Parser\Parser\BarToken;
use Fixture\View\Lumi\Parser\Parser\FooHandler;
use Fixture\View\Lumi\Parser\Parser\FooNode;
use Fixture\View\Lumi\Parser\Parser\FooToken;
use Fixture\View\Lumi\Parser\Parser\MultiNodeHandler;
use Fixture\View\Lumi\Parser\Parser\NestingDepthRecordingHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\View\Lumi\Lexer\TokenStream;
use Tuxxedo\View\Lumi\Parser\Expression\ExpressionParser;
use Tuxxedo\View\Lumi\Parser\Handler\ParserHandlerInterface;
use Tuxxedo\View\Lumi\Parser\Parser;
use Tuxxedo\View\Lumi\Parser\ParserException;
use Tuxxedo\View\Lumi\Parser\ParserState;
use Tuxxedo\View\Lumi\Syntax\Token\ElseIfToken;
use Tuxxedo\View\Lumi\Syntax\Token\ElseToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndBlockToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndForEachToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndForToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndIfToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndWhileToken;
use Tuxxedo\View\Lumi\Syntax\Token\IdentifierToken;
use Tuxxedo\View\Lumi\Syntax\Token\TokenInterface;
use Tuxxedo\View\Lumi\Syntax\Token\WhileToken;

class ParserTest extends TestCase
{
    public function testCreateDefaultExpressionParserReturnsExpressionParser(): void
    {
        self::assertInstanceOf(
            ExpressionParser::class,
            Parser::createDefaultExpressionParser(),
        );
    }

    public function testCreateDefaultParserStateReturnsParserState(): void
    {
        self::assertInstanceOf(
            ParserState::class,
            Parser::createDefaultParserState(),
        );
    }

    public function testCreateWithoutDefaultHandlersExposesProvidedDependencies(): void
    {
        $expressionParser = new ExpressionParser();
        $state = new ParserState();

        $parser = Parser::createWithoutDefaultHandlers(
            expressionParser: $expressionParser,
            state: $state,
        );

        self::assertSame($expressionParser, $parser->expressionParser);
        self::assertSame($state, $parser->state);
    }

    public function testCreateWithoutDefaultHandlersFallsBackToDefaults(): void
    {
        $parser = Parser::createWithoutDefaultHandlers();

        self::assertInstanceOf(ExpressionParser::class, $parser->expressionParser);
        self::assertInstanceOf(ParserState::class, $parser->state);
    }

    public function testCreateWithoutDefaultHandlersStartsWithEmptyHandlerMap(): void
    {
        $parser = Parser::createWithoutDefaultHandlers();

        self::assertSame([], $parser->handlers);
    }

    public function testHandlerIsKeyedByTokenClass(): void
    {
        $fooHandler = new FooHandler();

        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                $fooHandler,
            ],
        );

        self::assertArrayHasKey(FooToken::class, $parser->handlers);
        self::assertSame($fooHandler, $parser->handlers[FooToken::class]);
    }

    public function testEmptyTokenStreamProducesEmptyNodeStream(): void
    {
        $parser = Parser::createWithoutDefaultHandlers();

        $nodes = $parser->parse(
            stream: new TokenStream(
                tokens: [],
            ),
        );

        self::assertSame([], $nodes->nodes);
    }

    public function testSingleTokenIsDispatchedToMatchingHandler(): void
    {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new FooHandler(),
            ],
        );

        $nodes = $parser->parse(
            stream: new TokenStream(
                tokens: [
                    new FooToken(
                        line: 1,
                    ),
                ],
            ),
        );

        self::assertCount(1, $nodes->nodes);
        self::assertInstanceOf(FooNode::class, $nodes->nodes[0]);
    }

    public function testMultipleTokensAreDispatchedInOrder(): void
    {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new FooHandler(),
                new BarHandler(),
            ],
        );

        $nodes = $parser->parse(
            stream: new TokenStream(
                tokens: [
                    new FooToken(
                        line: 1,
                    ),
                    new BarToken(
                        line: 2,
                    ),
                    new FooToken(
                        line: 3,
                    ),
                ],
            ),
        );

        self::assertCount(3, $nodes->nodes);
        self::assertInstanceOf(FooNode::class, $nodes->nodes[0]);
        self::assertInstanceOf(BarNode::class, $nodes->nodes[1]);
        self::assertInstanceOf(FooNode::class, $nodes->nodes[2]);
    }

    public function testHandlerCanReturnMultipleNodes(): void
    {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new MultiNodeHandler(),
            ],
        );

        $nodes = $parser->parse(
            stream: new TokenStream(
                tokens: [
                    new BarToken(
                        line: 1,
                    ),
                ],
            ),
        );

        self::assertCount(3, $nodes->nodes);
        self::assertInstanceOf(FooNode::class, $nodes->nodes[0]);
        self::assertInstanceOf(BarNode::class, $nodes->nodes[1]);
        self::assertInstanceOf(FooNode::class, $nodes->nodes[2]);
    }

    public function testUnknownTokenThrowsParserException(): void
    {
        $parser = Parser::createWithoutDefaultHandlers();

        self::expectException(ParserException::class);

        $parser->parse(
            stream: new TokenStream(
                tokens: [
                    new FooToken(
                        line: 1,
                    ),
                ],
            ),
        );
    }

    public function testEachHandlerInvocationRunsOneNestingLevelDeeper(): void
    {
        $state = new ParserState();
        $handler = new NestingDepthRecordingHandler();

        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                $handler,
            ],
            state: $state,
        );

        $parser->parse(
            stream: new TokenStream(
                tokens: [
                    new FooToken(
                        line: 1,
                    ),
                    new FooToken(
                        line: 2,
                    ),
                ],
            ),
        );

        self::assertSame(
            [
                1,
                1,
            ],
            $handler->depths,
        );

        self::assertSame(0, $state->nestingDepth);
    }

    public function testCreateDefaultHandlersReturnsParserHandlerInstances(): void
    {
        $handlers = Parser::createDefaultHandlers();

        self::assertNotEmpty($handlers);

        foreach ($handlers as $handler) {
            self::assertInstanceOf(ParserHandlerInterface::class, $handler);
        }
    }

    public function testCreateWithDefaultHandlersConstructsParser(): void
    {
        $parser = Parser::createWithDefaultHandlers();

        self::assertInstanceOf(Parser::class, $parser);
        self::assertInstanceOf(ExpressionParser::class, $parser->expressionParser);
        self::assertInstanceOf(ParserState::class, $parser->state);
    }

    public function testCreateWithDefaultHandlersAcceptsAdditionalHandlers(): void
    {
        $parser = Parser::createWithDefaultHandlers(
            handlers: [
                new FooHandler(),
            ],
        );

        self::assertArrayHasKey(FooToken::class, $parser->handlers);
    }

    public function testStateUnwindsWhenALoopBodyThrows(): void
    {
        $parser = Parser::createWithDefaultHandlers();

        try {
            $parser->parse(
                stream: new TokenStream(
                    tokens: [
                        new WhileToken(
                            line: 1,
                        ),
                        new IdentifierToken(
                            line: 1,
                            op1: 'a',
                        ),
                        new EndToken(
                            line: 1,
                        ),
                        new EndBlockToken(
                            line: 2,
                        ),
                        new EndWhileToken(
                            line: 3,
                        ),
                    ],
                ),
            );

            self::fail('A stray endblock must throw');
        } catch (ParserException) {
        }

        self::assertSame(0, $parser->state->loopDepth);
        self::assertSame(0, $parser->state->nestingDepth);
    }

    /**
     * @return \Generator<string, array{0: TokenInterface, 1: string}>
     */
    public static function unmatchedClosingTagDataProvider(): \Generator
    {
        yield 'endwhile' => [
            new EndWhileToken(
                line: 2,
            ),
            'Syntax error on line 2: "endwhile" without an open "while"',
        ];

        yield 'endif' => [
            new EndIfToken(
                line: 2,
            ),
            'Syntax error on line 2: "endif" without an open "if"',
        ];

        yield 'else' => [
            new ElseToken(
                line: 2,
            ),
            'Syntax error on line 2: "else" without an open "if"',
        ];

        yield 'elseif' => [
            new ElseIfToken(
                line: 2,
            ),
            'Syntax error on line 2: "elseif" without an open "if"',
        ];

        yield 'endfor' => [
            new EndForToken(
                line: 2,
            ),
            'Syntax error on line 2: "endfor" without an open "for"',
        ];

        yield 'endforeach' => [
            new EndForEachToken(
                line: 2,
            ),
            'Syntax error on line 2: "endforeach" without an open "foreach"',
        ];

        yield 'endblock' => [
            new EndBlockToken(
                line: 2,
            ),
            'Syntax error on line 2: "endblock" without an open "block"',
        ];
    }

    #[DataProvider('unmatchedClosingTagDataProvider')]
    public function testUnmatchedClosingTagNamesItsOpener(
        TokenInterface $token,
        string $expectedMessage,
    ): void {
        $parser = Parser::createWithoutDefaultHandlers();

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage($expectedMessage);

        $parser->parse(
            stream: new TokenStream(
                tokens: [
                    $token,
                ],
            ),
        );
    }
}
