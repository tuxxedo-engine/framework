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

namespace Unit\View\Lumi\Parser\Handler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Support\View\Lumi\Parser\NodeAssertionsTrait;
use Tuxxedo\View\Lumi\Lexer\TokenStream;
use Tuxxedo\View\Lumi\Parser\Handler\DoWhileParserHandler;
use Tuxxedo\View\Lumi\Parser\Handler\TextParserHandler;
use Tuxxedo\View\Lumi\Parser\Handler\WhileParserHandler;
use Tuxxedo\View\Lumi\Parser\Parser;
use Tuxxedo\View\Lumi\Parser\ParserException;
use Tuxxedo\View\Lumi\Syntax\Node\DoWhileNode;
use Tuxxedo\View\Lumi\Syntax\Node\IdentifierNode;
use Tuxxedo\View\Lumi\Syntax\Node\NodeInterface;
use Tuxxedo\View\Lumi\Syntax\Node\TextNode;
use Tuxxedo\View\Lumi\Syntax\Node\WhileNode;
use Tuxxedo\View\Lumi\Syntax\Token\DoToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndBlockToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndWhileToken;
use Tuxxedo\View\Lumi\Syntax\Token\IdentifierToken;
use Tuxxedo\View\Lumi\Syntax\Token\TextToken;
use Tuxxedo\View\Lumi\Syntax\Token\TokenInterface;
use Tuxxedo\View\Lumi\Syntax\Token\WhileToken;

class DoWhileParserHandlerTest extends TestCase
{
    use NodeAssertionsTrait;

    private DoWhileParserHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new DoWhileParserHandler();
    }

    /**
     * @return \Generator<string, array{0: list<string>, 1: string}>
     */
    public static function nestingDataProvider(): \Generator
    {
        yield 'do-while' => [
            [
                'do',
                't',
                'while:a',
            ],
            'do(a)[t]',
        ];

        yield 'while' => [
            [
                'while:a',
                't',
                'endwhile',
            ],
            'while(a)[t]',
        ];

        yield 'do-while inside while' => [
            [
                'while:a',
                'do',
                't',
                'while:b',
                'endwhile',
            ],
            'while(a)[do(b)[t]]',
        ];

        yield 'while inside do-while' => [
            [
                'do',
                'while:a',
                't',
                'endwhile',
                'while:b',
            ],
            'do(b)[while(a)[t]]',
        ];

        yield 'do-while inside do-while' => [
            [
                'do',
                'do',
                't',
                'while:a',
                'while:b',
            ],
            'do(b)[do(a)[t]]',
        ];

        yield 'while inside while' => [
            [
                'while:a',
                'while:b',
                't',
                'endwhile',
                'endwhile',
            ],
            'while(a)[while(b)[t]]',
        ];

        yield 'do-while inside while inside do-while' => [
            [
                'do',
                'while:a',
                'do',
                't',
                'while:b',
                'endwhile',
                'while:c',
            ],
            'do(c)[while(a)[do(b)[t]]]',
        ];

        yield 'while inside do-while inside while' => [
            [
                'while:a',
                'do',
                'while:b',
                't',
                'endwhile',
                'while:c',
                'endwhile',
            ],
            'while(a)[do(c)[while(b)[t]]]',
        ];

        yield 'do-while inside while inside while' => [
            [
                'while:a',
                'while:b',
                'do',
                't',
                'while:c',
                'endwhile',
                'endwhile',
            ],
            'while(a)[while(b)[do(c)[t]]]',
        ];

        yield 'do-while inside do-while inside do-while' => [
            [
                'do',
                'do',
                'do',
                't',
                'while:a',
                'while:b',
                'while:c',
            ],
            'do(c)[do(b)[do(a)[t]]]',
        ];

        yield 'while inside do-while inside do-while' => [
            [
                'do',
                'do',
                'while:a',
                't',
                'endwhile',
                'while:b',
                'while:c',
            ],
            'do(c)[do(b)[while(a)[t]]]',
        ];

        yield 'do-while inside do-while inside while' => [
            [
                'while:a',
                'do',
                'do',
                't',
                'while:b',
                'while:c',
                'endwhile',
            ],
            'while(a)[do(c)[do(b)[t]]]',
        ];

        yield 'while inside while inside do-while' => [
            [
                'do',
                'while:a',
                'while:b',
                't',
                'endwhile',
                'endwhile',
                'while:c',
            ],
            'do(c)[while(a)[while(b)[t]]]',
        ];

        yield 'siblings around the triple' => [
            [
                'do',
                'while:a',
                'do',
                't',
                'while:b',
                'u',
                'endwhile',
                'v',
                'while:c',
            ],
            'do(c)[while(a)[do(b)[t], u], v]',
        ];

        yield 'sibling do-while and while' => [
            [
                'do',
                't',
                'while:a',
                'while:b',
                'u',
                'endwhile',
            ],
            'do(a)[t], while(b)[u]',
        ];

        yield 'sibling do-whiles inside while' => [
            [
                'while:a',
                'do',
                't',
                'while:b',
                'do',
                'u',
                'while:c',
                'endwhile',
            ],
            'while(a)[do(b)[t], do(c)[u]]',
        ];

        yield 'four levels' => [
            [
                'do',
                'while:a',
                'do',
                'while:b',
                't',
                'endwhile',
                'while:c',
                'endwhile',
                'while:d',
            ],
            'do(d)[while(a)[do(c)[while(b)[t]]]]',
        ];

        yield 'ambiguous while is read as a loop header' => [
            [
                'while:h',
                'do',
                'x',
                'while:a',
                'y',
                'endwhile',
                'while:b',
                'endwhile',
            ],
            'while(h)[do(b)[x, while(a)[y]]]',
        ];
    }

    /**
     * @param list<string> $markup
     */
    #[DataProvider('nestingDataProvider')]
    public function testLoopsNestAsExpected(
        array $markup,
        string $expected,
    ): void {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new TextParserHandler(),
                new WhileParserHandler(),
                new DoWhileParserHandler(),
            ],
        );

        $nodes = $parser->parse(
            stream: new TokenStream(
                tokens: self::tokens($markup),
            ),
        )->nodes;

        self::assertSame(
            $expected,
            self::describe($nodes),
        );
    }

    /**
     * @return \Generator<string, array{0: list<string>, 1: string}>
     */
    public static function loopErrorDataProvider(): \Generator
    {
        yield 'unterminated do-while' => [
            [
                'do',
                't',
            ],
            'Syntax error on line 1: "do" has no matching "while"',
        ];

        yield 'unterminated while' => [
            [
                'while:a',
                't',
            ],
            'Syntax error on line 1: "while" has no matching "endwhile"',
        ];

        yield 'unterminated do-while inside while' => [
            [
                'while:a',
                'do',
                't',
                'endwhile',
            ],
            'Syntax error on line 2: "do" has no matching "while"',
        ];

        yield 'missing terminator around an inner while' => [
            [
                'do',
                'while:a',
                't',
                'endwhile',
            ],
            'Syntax error on line 1: "do" has no matching "while"',
        ];

        yield 'missing endwhile of an outer while' => [
            [
                'while:a',
                'while:b',
                't',
                'endwhile',
            ],
            'Syntax error on line 1: "while" has no matching "endwhile"',
        ];

        yield 'unterminated while after a do-while' => [
            [
                'do',
                'while:a',
                't',
                'endwhile',
                'while:b',
                'while:c',
                'u',
            ],
            'Syntax error on line 6: "while" has no matching "endwhile"',
        ];

        yield 'stray endwhile after a while' => [
            [
                'while:a',
                't',
                'endwhile',
                'endwhile',
            ],
            'Syntax error on line 4: "endwhile" without an open "while"',
        ];

        yield 'do as the last tag' => [
            [
                'while:a',
                'endwhile',
                'do',
            ],
            'Syntax error on line 3: "do" has no matching "while"',
        ];

        yield 'do-while terminator after the endwhile of its while' => [
            [
                'while:a',
                'do',
                't',
                'endwhile',
                'while:b',
            ],
            'Syntax error on line 2: "do" has no matching "while"',
        ];
    }

    /**
     * @param list<string> $markup
     */
    #[DataProvider('loopErrorDataProvider')]
    public function testLoopErrorsNameTheBrokenTag(
        array $markup,
        string $expectedMessage,
    ): void {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new TextParserHandler(),
                new WhileParserHandler(),
                new DoWhileParserHandler(),
            ],
        );

        self::expectException(ParserException::class);
        self::expectExceptionMessage($expectedMessage);

        $parser->parse(
            stream: new TokenStream(
                tokens: self::tokens($markup),
            ),
        );
    }

    public function testParsesDoWhileWithBody(): void
    {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new TextParserHandler(),
            ],
        );

        $nodes = $this->handler->parse(
            parser: $parser,
            stream: new TokenStream(
                tokens: [
                    new DoToken(
                        line: 1,
                    ),
                    new TextToken(
                        line: 2,
                        op1: 'inside',
                    ),
                    new WhileToken(
                        line: 3,
                    ),
                    new IdentifierToken(
                        line: 3,
                        op1: 'running',
                    ),
                    new EndToken(
                        line: 3,
                    ),
                ],
            ),
        );

        self::assertCount(1, $nodes);

        $this->assertDoWhileNode(
            node: $nodes[0],
            expectedBodyCount: 1,
        );

        self::assertInstanceOf(DoWhileNode::class, $nodes[0]);

        $this->assertIdentifierNode(
            node: $nodes[0]->operand,
            expectedName: 'running',
        );

        $this->assertTextNode(
            node: $nodes[0]->body[0],
            expectedText: 'inside',
        );
    }

    public function testParsesDoWhileWithInnerWhileLoopInBody(): void
    {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new TextParserHandler(),
                new WhileParserHandler(),
            ],
        );

        $nodes = $this->handler->parse(
            parser: $parser,
            stream: new TokenStream(
                tokens: [
                    new DoToken(
                        line: 1,
                    ),
                    new TextToken(
                        line: 2,
                        op1: 'before',
                    ),
                    new WhileToken(
                        line: 3,
                    ),
                    new IdentifierToken(
                        line: 3,
                        op1: 'x',
                    ),
                    new EndToken(
                        line: 3,
                    ),
                    new TextToken(
                        line: 4,
                        op1: 'inner',
                    ),
                    new EndWhileToken(
                        line: 5,
                    ),
                    new TextToken(
                        line: 6,
                        op1: 'after',
                    ),
                    new WhileToken(
                        line: 7,
                    ),
                    new IdentifierToken(
                        line: 7,
                        op1: 'y',
                    ),
                    new EndToken(
                        line: 7,
                    ),
                ],
            ),
        );

        self::assertCount(1, $nodes);

        $this->assertDoWhileNode(
            node: $nodes[0],
            expectedBodyCount: 3,
        );

        self::assertInstanceOf(DoWhileNode::class, $nodes[0]);

        $this->assertIdentifierNode(
            node: $nodes[0]->operand,
            expectedName: 'y',
        );

        $this->assertTextNode(
            node: $nodes[0]->body[0],
            expectedText: 'before',
        );

        $this->assertWhileNode(
            node: $nodes[0]->body[1],
            expectedBodyCount: 1,
        );

        $this->assertTextNode(
            node: $nodes[0]->body[2],
            expectedText: 'after',
        );
    }

    public function testThrowsOnEmptyConditionExpression(): void
    {
        $parser = Parser::createWithoutDefaultHandlers();

        self::expectException(ParserException::class);

        $this->handler->parse(
            parser: $parser,
            stream: new TokenStream(
                tokens: [
                    new DoToken(
                        line: 1,
                    ),
                    new WhileToken(
                        line: 2,
                    ),
                    new EndToken(
                        line: 2,
                    ),
                ],
            ),
        );
    }

    public function testParsesNestedDoWhileInBody(): void
    {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new TextParserHandler(),
                new DoWhileParserHandler(),
            ],
        );

        $nodes = $this->handler->parse(
            parser: $parser,
            stream: new TokenStream(
                tokens: [
                    new DoToken(
                        line: 1,
                    ),
                    new TextToken(
                        line: 2,
                        op1: 'a',
                    ),
                    new DoToken(
                        line: 3,
                    ),
                    new TextToken(
                        line: 4,
                        op1: 'b',
                    ),
                    new WhileToken(
                        line: 5,
                    ),
                    new IdentifierToken(
                        line: 5,
                        op1: 'y',
                    ),
                    new EndToken(
                        line: 5,
                    ),
                    new TextToken(
                        line: 6,
                        op1: 'c',
                    ),
                    new WhileToken(
                        line: 7,
                    ),
                    new IdentifierToken(
                        line: 7,
                        op1: 'z',
                    ),
                    new EndToken(
                        line: 7,
                    ),
                ],
            ),
        );

        self::assertCount(1, $nodes);

        $this->assertDoWhileNode(
            node: $nodes[0],
            expectedBodyCount: 3,
        );

        self::assertInstanceOf(DoWhileNode::class, $nodes[0]);

        $this->assertIdentifierNode(
            node: $nodes[0]->operand,
            expectedName: 'z',
        );

        $this->assertTextNode(
            node: $nodes[0]->body[0],
            expectedText: 'a',
        );

        $this->assertDoWhileNode(
            node: $nodes[0]->body[1],
            expectedBodyCount: 1,
        );

        $this->assertTextNode(
            node: $nodes[0]->body[2],
            expectedText: 'c',
        );
    }

    public function testDoWhileInsideWhileInsideDoWhileEndsAtTheOuterTerminator(): void
    {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new TextParserHandler(),
                new WhileParserHandler(),
                new DoWhileParserHandler(),
            ],
        );

        $nodes = $this->handler->parse(
            parser: $parser,
            stream: new TokenStream(
                tokens: [
                    new DoToken(
                        line: 1,
                    ),
                    new WhileToken(
                        line: 2,
                    ),
                    new IdentifierToken(
                        line: 2,
                        op1: 'i',
                    ),
                    new EndToken(
                        line: 2,
                    ),
                    new DoToken(
                        line: 3,
                    ),
                    new TextToken(
                        line: 4,
                        op1: 'x',
                    ),
                    new WhileToken(
                        line: 5,
                    ),
                    new IdentifierToken(
                        line: 5,
                        op1: 'inner',
                    ),
                    new EndToken(
                        line: 5,
                    ),
                    new EndWhileToken(
                        line: 6,
                    ),
                    new WhileToken(
                        line: 7,
                    ),
                    new IdentifierToken(
                        line: 7,
                        op1: 'outer',
                    ),
                    new EndToken(
                        line: 7,
                    ),
                ],
            ),
        );

        self::assertCount(1, $nodes);

        $this->assertDoWhileNode(
            node: $nodes[0],
            expectedBodyCount: 1,
        );

        self::assertInstanceOf(DoWhileNode::class, $nodes[0]);

        $this->assertIdentifierNode(
            node: $nodes[0]->operand,
            expectedName: 'outer',
        );

        $loop = $nodes[0]->body[0];

        $this->assertWhileNode(
            node: $loop,
            expectedBodyCount: 1,
        );

        self::assertInstanceOf(WhileNode::class, $loop);

        $this->assertIdentifierNode(
            node: $loop->operand,
            expectedName: 'i',
        );

        $inner = $loop->body[0];

        $this->assertDoWhileNode(
            node: $inner,
            expectedBodyCount: 1,
        );

        self::assertInstanceOf(DoWhileNode::class, $inner);

        $this->assertIdentifierNode(
            node: $inner->operand,
            expectedName: 'inner',
        );
    }

    public function testThrowsOnUnterminatedDoWhile(): void
    {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new TextParserHandler(),
            ],
        );

        self::expectException(ParserException::class);
        self::expectExceptionMessage('Syntax error on line 1: "do" has no matching "while"');

        $this->handler->parse(
            parser: $parser,
            stream: new TokenStream(
                tokens: [
                    new DoToken(
                        line: 1,
                    ),
                    new TextToken(
                        line: 2,
                        op1: 'inside',
                    ),
                ],
            ),
        );
    }

    public function testLoopDepthUnwindsWhenTheBodyThrows(): void
    {
        $parser = Parser::createWithoutDefaultHandlers(
            handlers: [
                new TextParserHandler(),
            ],
        );

        try {
            $this->handler->parse(
                parser: $parser,
                stream: new TokenStream(
                    tokens: [
                        new DoToken(
                            line: 1,
                        ),
                        new EndBlockToken(
                            line: 2,
                        ),
                        new WhileToken(
                            line: 3,
                        ),
                        new IdentifierToken(
                            line: 3,
                            op1: 'a',
                        ),
                        new EndToken(
                            line: 3,
                        ),
                    ],
                ),
            );

            self::fail('A stray endblock must throw');
        } catch (ParserException) {
        }

        self::assertSame(0, $parser->state->loopDepth);
    }

    /**
     * @param list<string> $markup
     * @return list<TokenInterface>
     */
    private static function tokens(
        array $markup,
    ): array {
        $tokens = [];

        foreach ($markup as $line => $part) {
            if ($part === 'do') {
                $tokens[] = new DoToken(
                    line: $line + 1,
                );

                continue;
            }

            if ($part === 'endwhile') {
                $tokens[] = new EndWhileToken(
                    line: $line + 1,
                );

                continue;
            }

            if (\str_starts_with($part, 'while:')) {
                $tokens[] = new WhileToken(
                    line: $line + 1,
                );

                $tokens[] = new IdentifierToken(
                    line: $line + 1,
                    op1: \substr($part, 6),
                );

                $tokens[] = new EndToken(
                    line: $line + 1,
                );

                continue;
            }

            $tokens[] = new TextToken(
                line: $line + 1,
                op1: $part,
            );
        }

        return $tokens;
    }

    /**
     * @param array<NodeInterface> $nodes
     */
    private static function describe(
        array $nodes,
    ): string {
        $parts = [];

        foreach ($nodes as $node) {
            $parts[] = match (true) {
                $node instanceof DoWhileNode => 'do(' . self::describeCondition($node->operand) . ')[' . self::describe($node->body) . ']',
                $node instanceof WhileNode => 'while(' . self::describeCondition($node->operand) . ')[' . self::describe($node->body) . ']',
                $node instanceof TextNode => $node->text,
                default => $node::class,
            };
        }

        return \join(', ', $parts);
    }

    private static function describeCondition(
        NodeInterface $operand,
    ): string {
        return $operand instanceof IdentifierNode
            ? $operand->name
            : $operand::class;
    }
}
