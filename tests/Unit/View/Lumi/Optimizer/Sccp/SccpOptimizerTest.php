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

namespace Unit\View\Lumi\Optimizer\Sccp;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\View\Lumi\Library\Directive\DirectivesInterface;
use Tuxxedo\View\Lumi\Library\Directive\MutableDirectives;
use Tuxxedo\View\Lumi\Optimizer\OptimizerResultInterface;
use Tuxxedo\View\Lumi\Optimizer\Sccp\SccpOptimizer;
use Tuxxedo\View\Lumi\Parser\NodeStream;
use Tuxxedo\View\Lumi\Syntax\Node\ArrayAccessNode;
use Tuxxedo\View\Lumi\Syntax\Node\AssignmentNode;
use Tuxxedo\View\Lumi\Syntax\Node\BinaryOpNode;
use Tuxxedo\View\Lumi\Syntax\Node\BlockNode;
use Tuxxedo\View\Lumi\Syntax\Node\CallDispatch;
use Tuxxedo\View\Lumi\Syntax\Node\CommentNode;
use Tuxxedo\View\Lumi\Syntax\Node\ConcatNode;
use Tuxxedo\View\Lumi\Syntax\Node\ConditionalBranchNode;
use Tuxxedo\View\Lumi\Syntax\Node\ConditionalNode;
use Tuxxedo\View\Lumi\Syntax\Node\DeclareNode;
use Tuxxedo\View\Lumi\Syntax\Node\DoWhileNode;
use Tuxxedo\View\Lumi\Syntax\Node\EchoNode;
use Tuxxedo\View\Lumi\Syntax\Node\FunctionCallNode;
use Tuxxedo\View\Lumi\Syntax\Node\GroupNode;
use Tuxxedo\View\Lumi\Syntax\Node\IdentifierNode;
use Tuxxedo\View\Lumi\Syntax\Node\LiteralNode;
use Tuxxedo\View\Lumi\Syntax\Node\NodeInterface;
use Tuxxedo\View\Lumi\Syntax\Node\PropertyAccessNode;
use Tuxxedo\View\Lumi\Syntax\Node\TernaryNode;
use Tuxxedo\View\Lumi\Syntax\Node\TextNode;
use Tuxxedo\View\Lumi\Syntax\Node\UnaryOpNode;
use Tuxxedo\View\Lumi\Syntax\Node\WhileNode;
use Tuxxedo\View\Lumi\Syntax\Node\YieldNode;
use Tuxxedo\View\Lumi\Syntax\Operator\AssignmentSymbol;
use Tuxxedo\View\Lumi\Syntax\Operator\BinarySymbol;
use Tuxxedo\View\Lumi\Syntax\Operator\UnarySymbol;
use Tuxxedo\View\Lumi\Syntax\TextContext;
use Tuxxedo\View\Lumi\Syntax\Type;

class SccpOptimizerTest extends TestCase
{
    private SccpOptimizer $optimizer;

    protected function setUp(): void
    {
        $this->optimizer = new SccpOptimizer();
    }

    /**
     * @param NodeInterface[] $nodes
     */
    private function optimize(
        array $nodes,
        ?DirectivesInterface $directives = null,
    ): OptimizerResultInterface {
        return $this->optimizer->optimize(
            stream: new NodeStream(
                nodes: $nodes,
            ),
            directives: $directives ?? MutableDirectives::createWithDefaults(),
        );
    }

    public function testOptimizeReturnsOptimizerResult(): void
    {
        $result = $this->optimize(
            nodes: [],
        );

        self::assertInstanceOf(OptimizerResultInterface::class, $result);
    }

    public function testOptimizeWithEmptyStreamYieldsEmptyStream(): void
    {
        $result = $this->optimize(
            nodes: [],
        );

        self::assertSame([], $result->stream->nodes);
        self::assertFalse($result->changed);
    }

    public function testUnknownNodeIsKeptUnchanged(): void
    {
        $node = new CommentNode(
            text: 'kept',
        );

        $result = $this->optimize(
            nodes: [
                $node,
            ],
        );

        self::assertSame(
            [
                $node,
            ],
            $result->stream->nodes,
        );

        self::assertFalse($result->changed);
    }

    public function testDirectiveNodeIsKeptInStream(): void
    {
        $declare = new DeclareNode(
            directive: LiteralNode::createString('lumi.autoescape'),
            value: LiteralNode::createBool(false),
        );

        $result = $this->optimize(
            nodes: [
                $declare,
            ],
        );

        self::assertSame(
            [
                $declare,
            ],
            $result->stream->nodes,
        );
    }

    public function testAssignmentWithoutComputedValueIsKeptAsIs(): void
    {
        $node = new AssignmentNode(
            name: new IdentifierNode(
                name: 'x',
            ),
            value: new IdentifierNode(
                name: 'y',
            ),
            operator: AssignmentSymbol::ASSIGN,
        );

        $result = $this->optimize(
            nodes: [
                $node,
            ],
        );

        self::assertSame(
            [
                $node,
            ],
            $result->stream->nodes,
        );

        self::assertFalse($result->changed);
    }

    public function testAssignmentWithComputedLiteralValueIsRewrittenToLiteral(): void
    {
        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'x',
                    ),
                    value: LiteralNode::createInt(1),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'x',
                    ),
                    value: LiteralNode::createInt(2),
                    operator: AssignmentSymbol::ADD,
                ),
            ],
        );

        self::assertCount(2, $result->stream->nodes);
        self::assertInstanceOf(AssignmentNode::class, $result->stream->nodes[1]);
        self::assertSame(AssignmentSymbol::ASSIGN, $result->stream->nodes[1]->operator);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[1]->value);
        self::assertSame('3', $result->stream->nodes[1]->value->operand);
        self::assertTrue($result->changed);
    }

    public function testCompoundAssignmentChainIsFoldedToRuntimeValues(): void
    {
        $assign = static fn (AssignmentSymbol $operator, LiteralNode $value): AssignmentNode => new AssignmentNode(
            name: new IdentifierNode(
                name: 'n',
            ),
            value: $value,
            operator: $operator,
        );

        $result = $this->optimize(
            nodes: [
                $assign(AssignmentSymbol::ASSIGN, LiteralNode::createInt(0)),
                $assign(AssignmentSymbol::ADD, LiteralNode::createInt(5)),
                $assign(AssignmentSymbol::SUBTRACT, LiteralNode::createInt(1)),
                $assign(AssignmentSymbol::MULTIPLY, LiteralNode::createInt(3)),
            ],
        );

        $values = [];

        foreach ($result->stream->nodes as $node) {
            self::assertInstanceOf(AssignmentNode::class, $node);
            self::assertSame(AssignmentSymbol::ASSIGN, $node->operator);
            self::assertInstanceOf(LiteralNode::class, $node->value);

            $values[] = $node->value->operand;
        }

        self::assertSame(
            [
                '0',
                '5',
                '4',
                '12',
            ],
            $values,
        );
    }

    public function testCompoundAssignmentOnUnknownVariableIsNotFolded(): void
    {
        $compound = new AssignmentNode(
            name: new IdentifierNode(
                name: 'fromScope',
            ),
            value: LiteralNode::createInt(1),
            operator: AssignmentSymbol::SUBTRACT,
        );

        $result = $this->optimize(
            nodes: [
                $compound,
            ],
        );

        self::assertSame(
            [
                $compound,
            ],
            $result->stream->nodes,
        );
        self::assertFalse($result->changed);
    }

    public function testEchoOfEmptyStringLiteralIsRemoved(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: LiteralNode::createString(''),
                ),
            ],
        );

        self::assertSame([], $result->stream->nodes);
        self::assertTrue($result->changed);
    }

    public function testEchoOfStringLiteralIsKeptWhenAutoescapeIsEnabled(): void
    {
        $echo = new EchoNode(
            operand: LiteralNode::createString('hello'),
        );

        $result = $this->optimize(
            nodes: [
                $echo,
            ],
        );

        self::assertSame(
            [
                $echo,
            ],
            $result->stream->nodes,
        );
    }

    public function testEchoOfStringLiteralIsConvertedToTextWhenAutoescapeIsDisabled(): void
    {
        $result = $this->optimize(
            nodes: [
                new DeclareNode(
                    directive: LiteralNode::createString('lumi.autoescape'),
                    value: LiteralNode::createBool(false),
                ),
                new EchoNode(
                    operand: LiteralNode::createString('hello'),
                ),
            ],
        );

        self::assertCount(2, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[1]);
        self::assertSame('hello', $result->stream->nodes[1]->text);
        self::assertTrue($result->changed);
    }

    public function testEchoOfStringLiteralIsConvertedToTextWhenPassedDirectivesDisableAutoescape(): void
    {
        $directives = MutableDirectives::createWithDefaults();

        $directives->set(
            directive: 'lumi.autoescape',
            value: false,
        );

        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: LiteralNode::createString('hello'),
                ),
            ],
            directives: $directives,
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('hello', $result->stream->nodes[0]->text);
    }

    public function testDeclareDoesNotMutatePassedDirectives(): void
    {
        $directives = MutableDirectives::createWithDefaults();

        $this->optimize(
            nodes: [
                new DeclareNode(
                    directive: LiteralNode::createString('lumi.autoescape'),
                    value: LiteralNode::createBool(false),
                ),
            ],
            directives: $directives,
        );

        self::assertTrue($directives->asBool('lumi.autoescape'));
    }

    public function testDeclaredDirectivesDoNotLeakIntoNextOptimize(): void
    {
        $this->optimize(
            nodes: [
                new DeclareNode(
                    directive: LiteralNode::createString('lumi.autoescape'),
                    value: LiteralNode::createBool(false),
                ),
            ],
        );

        $echo = new EchoNode(
            operand: LiteralNode::createString('hello'),
        );

        $result = $this->optimize(
            nodes: [
                $echo,
            ],
        );

        self::assertSame(
            [
                $echo,
            ],
            $result->stream->nodes,
        );
    }

    public function testEchoOfIntLiteralIsConvertedToText(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: LiteralNode::createInt(42),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('42', $result->stream->nodes[0]->text);
        self::assertTrue($result->changed);
    }

    public function testEchoOfTernaryWithTrueConditionFoldsToThenBranch(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new TernaryNode(
                        condition: LiteralNode::createBool(true),
                        then: LiteralNode::createInt(1),
                        else: LiteralNode::createInt(2),
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('1', $result->stream->nodes[0]->text);
        self::assertTrue($result->changed);
    }

    public function testEchoOfShortTernaryWithTruthyConditionFoldsToCondition(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new TernaryNode(
                        condition: LiteralNode::createInt(5),
                        then: null,
                        else: LiteralNode::createInt(2),
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('5', $result->stream->nodes[0]->text);
    }

    public function testEchoOfTernaryWithFalseConditionKeepsNonConstantElseBranch(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new TernaryNode(
                        condition: LiteralNode::createBool(false),
                        then: LiteralNode::createInt(1),
                        else: new IdentifierNode(
                            name: 'name',
                        ),
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(EchoNode::class, $result->stream->nodes[0]);
        self::assertInstanceOf(IdentifierNode::class, $result->stream->nodes[0]->operand);
        self::assertTrue($result->changed);
    }

    public function testEchoOfTernaryWithUnknownConditionIsUnchanged(): void
    {
        $ternary = new TernaryNode(
            condition: new IdentifierNode(
                name: 'flag',
            ),
            then: LiteralNode::createInt(1),
            else: LiteralNode::createInt(2),
        );

        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: $ternary,
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(EchoNode::class, $result->stream->nodes[0]);
        self::assertSame($ternary, $result->stream->nodes[0]->operand);
        self::assertFalse($result->changed);
    }

    public function testEchoOfBoolLiteralIsConvertedToText(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: LiteralNode::createBool(true),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('1', $result->stream->nodes[0]->text);
        self::assertTrue($result->changed);
    }

    public function testEchoOfNullLiteralIsRemoved(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: LiteralNode::createNull(),
                ),
            ],
        );

        self::assertSame([], $result->stream->nodes);
        self::assertTrue($result->changed);
    }

    public function testEchoOfFoldedBinaryOpBecomesText(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new BinaryOpNode(
                        left: LiteralNode::createInt(1),
                        right: LiteralNode::createInt(2),
                        operator: BinarySymbol::ADD,
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('3', $result->stream->nodes[0]->text);
        self::assertTrue($result->changed);
    }

    private function stringConcat(
        string $left,
        string $right,
    ): BinaryOpNode {
        return new BinaryOpNode(
            left: LiteralNode::createString($left),
            right: LiteralNode::createString($right),
            operator: BinarySymbol::CONCAT,
        );
    }

    public function testEchoOfFoldedStringConcatStaysEscapedEchoWhenAutoescapeIsEnabled(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: $this->stringConcat(
                        left: '<b>',
                        right: '"x" & \'y\'',
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(EchoNode::class, $result->stream->nodes[0]);
        self::assertSame(TextContext::NONE, $result->stream->nodes[0]->context);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]->operand);
        self::assertSame('<b>"x" & \'y\'', $result->stream->nodes[0]->operand->operand);
        self::assertTrue($result->changed);
    }

    public function testEchoOfFoldedStringConcatBecomesTextWhenAutoescapeIsDisabled(): void
    {
        $result = $this->optimize(
            nodes: [
                new DeclareNode(
                    directive: LiteralNode::createString('lumi.autoescape'),
                    value: LiteralNode::createBool(false),
                ),
                new EchoNode(
                    operand: $this->stringConcat(
                        left: '<b>',
                        right: 'x',
                    ),
                ),
            ],
        );

        self::assertCount(2, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[1]);
        self::assertSame('<b>x', $result->stream->nodes[1]->text);
    }

    public function testEchoOfFoldedEmptyStringConcatIsRemoved(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: $this->stringConcat(
                        left: '',
                        right: '',
                    ),
                ),
            ],
        );

        self::assertSame([], $result->stream->nodes);
    }

    public function testRawEchoOfFoldedStringConcatKeepsRawContext(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: $this->stringConcat(
                        left: '<b>',
                        right: 'x',
                    ),
                    context: TextContext::RAW,
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(EchoNode::class, $result->stream->nodes[0]);
        self::assertSame(TextContext::RAW, $result->stream->nodes[0]->context);
    }

    public function testEchoOfFoldedStringConcatIsStableAcrossPasses(): void
    {
        $first = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: $this->stringConcat(
                        left: '<b>',
                        right: 'x',
                    ),
                ),
            ],
        );

        $second = $this->optimize(
            nodes: $first->stream->nodes,
        );

        self::assertFalse($second->changed);
    }

    public function testEchoOfUppercaseBoolLiteralsFoldsLikeLowercase(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new BinaryOpNode(
                        left: new LiteralNode(
                            operand: 'TRUE',
                            type: Type::BOOL,
                        ),
                        right: new LiteralNode(
                            operand: 'True',
                            type: Type::BOOL,
                        ),
                        operator: BinarySymbol::AND,
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('1', $result->stream->nodes[0]->text);
    }

    public function testUppercaseFalseDeclareDisablesAutoescape(): void
    {
        $result = $this->optimize(
            nodes: [
                new DeclareNode(
                    directive: LiteralNode::createString('lumi.autoescape'),
                    value: new LiteralNode(
                        operand: 'FALSE',
                        type: Type::BOOL,
                    ),
                ),
                new EchoNode(
                    operand: LiteralNode::createString('<b>'),
                ),
            ],
        );

        self::assertCount(2, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[1]);
    }

    public function testEchoOfNegatedExponentiationFoldsLikePhp(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new UnaryOpNode(
                        operand: new BinaryOpNode(
                            left: LiteralNode::createInt(2),
                            right: LiteralNode::createInt(2),
                            operator: BinarySymbol::EXPONENTIATE,
                        ),
                        operator: UnarySymbol::NEGATE,
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('-4', $result->stream->nodes[0]->text);
    }

    private static function renderedText(
        OptimizerResultInterface $result,
    ): string {
        $text = '';

        foreach ($result->stream->nodes as $node) {
            self::assertInstanceOf(TextNode::class, $node);

            $text .= $node->text;
        }

        return $text;
    }

    /**
     * @return \Generator<string, array{0: list<NodeInterface>, 1: string}>
     */
    public static function foldedEchoNewlineDataProvider(): \Generator
    {
        yield 'folded echo eats the following newline' => [
            [
                new EchoNode(
                    operand: LiteralNode::createInt(1),
                ),
                new TextNode(
                    text: "\nnext",
                ),
            ],
            '1next',
        ];

        yield 'folded echo eats only one newline' => [
            [
                new EchoNode(
                    operand: LiteralNode::createInt(1),
                ),
                new TextNode(
                    text: "\n\nnext",
                ),
            ],
            "1\nnext",
        ];

        yield 'folded echo eats a CRLF' => [
            [
                new EchoNode(
                    operand: LiteralNode::createInt(1),
                ),
                new TextNode(
                    text: "\r\nnext",
                ),
            ],
            '1next',
        ];

        yield 'removed empty echo eats the following newline' => [
            [
                new TextNode(
                    text: 'a',
                ),
                new EchoNode(
                    operand: LiteralNode::createString(''),
                ),
                new TextNode(
                    text: "\nb",
                ),
            ],
            'ab',
        ];

        yield 'adjacent folded echoes only eat after the last' => [
            [
                new EchoNode(
                    operand: LiteralNode::createInt(1),
                ),
                new EchoNode(
                    operand: LiteralNode::createInt(2),
                ),
                new TextNode(
                    text: "\nx",
                ),
            ],
            '12x',
        ];

        yield 'text that is only a newline disappears' => [
            [
                new EchoNode(
                    operand: LiteralNode::createInt(1),
                ),
                new TextNode(
                    text: "\n",
                ),
            ],
            '1',
        ];
    }

    /**
     * @param list<NodeInterface> $nodes
     */
    #[DataProvider('foldedEchoNewlineDataProvider')]
    public function testFoldedEchoKeepsPhpNewlineEating(
        array $nodes,
        string $expected,
    ): void {
        self::assertSame($expected, self::renderedText($this->optimize($nodes)));
    }

    public function testKeptEchoLeavesFollowingNewline(): void
    {
        $text = new TextNode(
            text: "\nnext",
        );

        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new IdentifierNode(
                        name: 'unknown',
                    ),
                ),
                $text,
            ],
        );

        self::assertCount(2, $result->stream->nodes);
        self::assertSame($text, $result->stream->nodes[1]);
    }

    public function testLoopCarriedVariableIsNotFoldedInsideLoopBody(): void
    {
        $echo = new EchoNode(
            operand: new IdentifierNode(
                name: 'x',
            ),
        );

        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'x',
                    ),
                    value: LiteralNode::createInt(5),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                new WhileNode(
                    operand: new IdentifierNode(
                        name: 'x',
                    ),
                    body: [
                        $echo,
                        new UnaryOpNode(
                            operand: new IdentifierNode(
                                name: 'x',
                            ),
                            operator: UnarySymbol::DECREMENT_POST,
                        ),
                    ],
                ),
            ],
        );

        self::assertCount(2, $result->stream->nodes);
        self::assertInstanceOf(WhileNode::class, $result->stream->nodes[1]);
        self::assertSame($echo, $result->stream->nodes[1]->body[0]);
    }

    /**
     * @return \Generator<string, array{0: UnarySymbol}>
     */
    public static function incrementDecrementSymbols(): \Generator
    {
        yield 'pre-increment' => [
            UnarySymbol::INCREMENT_PRE,
        ];

        yield 'post-increment' => [
            UnarySymbol::INCREMENT_POST,
        ];

        yield 'pre-decrement' => [
            UnarySymbol::DECREMENT_PRE,
        ];

        yield 'post-decrement' => [
            UnarySymbol::DECREMENT_POST,
        ];
    }

    #[DataProvider('incrementDecrementSymbols')]
    public function testEchoOfIncrementDecrementIsNotFoldedAndLaterReadsStayRuntime(
        UnarySymbol $operator,
    ): void {
        $mutation = new EchoNode(
            operand: new UnaryOpNode(
                operand: new IdentifierNode(
                    name: 'c',
                ),
                operator: $operator,
            ),
        );

        $read = new EchoNode(
            operand: new BinaryOpNode(
                left: new IdentifierNode(
                    name: 'c',
                ),
                right: LiteralNode::createInt(1),
                operator: BinarySymbol::ADD,
            ),
        );

        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'c',
                    ),
                    value: LiteralNode::createInt(0),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                $mutation,
                $read,
            ],
        );

        self::assertCount(3, $result->stream->nodes);
        self::assertSame($mutation, $result->stream->nodes[1]);
        self::assertSame($read, $result->stream->nodes[2]);
    }

    #[DataProvider('incrementDecrementSymbols')]
    public function testIncrementDecrementInsideExpressionIsNotFolded(
        UnarySymbol $operator,
    ): void {
        $mutation = new EchoNode(
            operand: new BinaryOpNode(
                left: new UnaryOpNode(
                    operand: new IdentifierNode(
                        name: 'c',
                    ),
                    operator: $operator,
                ),
                right: LiteralNode::createInt(1),
                operator: BinarySymbol::ADD,
            ),
        );

        $read = new EchoNode(
            operand: new BinaryOpNode(
                left: new IdentifierNode(
                    name: 'c',
                ),
                right: LiteralNode::createInt(1),
                operator: BinarySymbol::ADD,
            ),
        );

        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'c',
                    ),
                    value: LiteralNode::createInt(0),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                $mutation,
                $read,
            ],
        );

        self::assertCount(3, $result->stream->nodes);
        self::assertSame($mutation, $result->stream->nodes[1]);
        self::assertSame($read, $result->stream->nodes[2]);
    }

    #[DataProvider('incrementDecrementSymbols')]
    public function testIncrementDecrementOfPathInsideUnevaluatedOperandMarksBaseVariableVarying(
        UnarySymbol $operator,
    ): void {
        $read = new EchoNode(
            operand: new BinaryOpNode(
                left: new IdentifierNode(
                    name: 'c',
                ),
                right: LiteralNode::createInt(1),
                operator: BinarySymbol::ADD,
            ),
        );

        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'c',
                    ),
                    value: LiteralNode::createInt(0),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                new EchoNode(
                    operand: new BinaryOpNode(
                        left: new IdentifierNode(
                            name: 'name',
                        ),
                        right: new UnaryOpNode(
                            operand: new ArrayAccessNode(
                                array: new PropertyAccessNode(
                                    accessor: new IdentifierNode(
                                        name: 'c',
                                    ),
                                    property: 'items',
                                ),
                                key: LiteralNode::createInt(0),
                            ),
                            operator: $operator,
                        ),
                        operator: BinarySymbol::CONCAT,
                    ),
                ),
                $read,
            ],
        );

        self::assertCount(3, $result->stream->nodes);
        self::assertSame($read, $result->stream->nodes[2]);
    }

    #[DataProvider('incrementDecrementSymbols')]
    public function testIncrementDecrementInsideUnevaluatedOperandMarksVariableVarying(
        UnarySymbol $operator,
    ): void {
        $read = new EchoNode(
            operand: new BinaryOpNode(
                left: new IdentifierNode(
                    name: 'c',
                ),
                right: LiteralNode::createInt(1),
                operator: BinarySymbol::ADD,
            ),
        );

        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'c',
                    ),
                    value: LiteralNode::createInt(0),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                new EchoNode(
                    operand: new BinaryOpNode(
                        left: new IdentifierNode(
                            name: 'name',
                        ),
                        right: new UnaryOpNode(
                            operand: new IdentifierNode(
                                name: 'c',
                            ),
                            operator: $operator,
                        ),
                        operator: BinarySymbol::CONCAT,
                    ),
                ),
                $read,
            ],
        );

        self::assertCount(3, $result->stream->nodes);
        self::assertSame($read, $result->stream->nodes[2]);
    }

    public function testEchoOfNonFoldableExpressionIsKeptAsIs(): void
    {
        $echo = new EchoNode(
            operand: new IdentifierNode(
                name: 'name',
            ),
        );

        $result = $this->optimize(
            nodes: [
                $echo,
            ],
        );

        self::assertSame(
            [
                $echo,
            ],
            $result->stream->nodes,
        );

        self::assertFalse($result->changed);
    }

    public function testGroupOfBinaryOpIsFolded(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new GroupNode(
                        operand: new BinaryOpNode(
                            left: LiteralNode::createInt(2),
                            right: LiteralNode::createInt(3),
                            operator: BinarySymbol::MULTIPLY,
                        ),
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('6', $result->stream->nodes[0]->text);
        self::assertTrue($result->changed);
    }

    public function testGroupOfUnaryOpIsFolded(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new GroupNode(
                        operand: new UnaryOpNode(
                            operand: LiteralNode::createInt(5),
                            operator: UnarySymbol::NEGATE,
                        ),
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('-5', $result->stream->nodes[0]->text);
        self::assertTrue($result->changed);
    }

    public function testGroupOfLiteralIsUnwrappedToLiteral(): void
    {
        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new GroupNode(
                        operand: LiteralNode::createInt(7),
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('7', $result->stream->nodes[0]->text);
        self::assertTrue($result->changed);
    }

    public function testBinaryOpAtTopLevelIsFoldedToLiteral(): void
    {
        $result = $this->optimize(
            nodes: [
                new BinaryOpNode(
                    left: LiteralNode::createInt(10),
                    right: LiteralNode::createInt(4),
                    operator: BinarySymbol::SUBTRACT,
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]);
        self::assertSame('6', $result->stream->nodes[0]->operand);
        self::assertTrue($result->changed);
    }

    public function testNonFoldableBinaryOpFallsBackToOriginalNode(): void
    {
        $node = new BinaryOpNode(
            left: new IdentifierNode(
                name: 'a',
            ),
            right: new IdentifierNode(
                name: 'b',
            ),
            operator: BinarySymbol::ADD,
        );

        $result = $this->optimize(
            nodes: [
                $node,
            ],
        );

        self::assertSame(
            [
                $node,
            ],
            $result->stream->nodes,
        );

        self::assertFalse($result->changed);
    }

    public function testConcatOfTwoLiteralsIsFoldedToString(): void
    {
        $result = $this->optimize(
            nodes: [
                new BinaryOpNode(
                    left: LiteralNode::createString('foo'),
                    right: LiteralNode::createString('bar'),
                    operator: BinarySymbol::CONCAT,
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]);
        self::assertSame('foobar', $result->stream->nodes[0]->operand);
        self::assertTrue($result->changed);
    }

    public function testNestedConcatOperandsAreFlattenedAndFolded(): void
    {
        $result = $this->optimize(
            nodes: [
                new BinaryOpNode(
                    left: new BinaryOpNode(
                        left: LiteralNode::createString('a'),
                        right: LiteralNode::createString('b'),
                        operator: BinarySymbol::CONCAT,
                    ),
                    right: LiteralNode::createString('c'),
                    operator: BinarySymbol::CONCAT,
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]);
        self::assertSame('abc', $result->stream->nodes[0]->operand);
        self::assertTrue($result->changed);
    }

    public function testConcatWithNonLiteralOperandIsKeptAsConcatNode(): void
    {
        $result = $this->optimize(
            nodes: [
                new BinaryOpNode(
                    left: LiteralNode::createString('foo'),
                    right: new IdentifierNode(
                        name: 'name',
                    ),
                    operator: BinarySymbol::CONCAT,
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(ConcatNode::class, $result->stream->nodes[0]);
        self::assertCount(2, $result->stream->nodes[0]->operands);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]->operands[0]);
        self::assertSame('foo', $result->stream->nodes[0]->operands[0]->operand);
        self::assertInstanceOf(IdentifierNode::class, $result->stream->nodes[0]->operands[1]);
        self::assertSame('name', $result->stream->nodes[0]->operands[1]->name);
        self::assertTrue($result->changed);
    }

    public function testUnaryOpIsFoldedToLiteral(): void
    {
        $result = $this->optimize(
            nodes: [
                new UnaryOpNode(
                    operand: LiteralNode::createBool(true),
                    operator: UnarySymbol::NOT,
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]);
        self::assertSame('false', $result->stream->nodes[0]->operand);
        self::assertTrue($result->changed);
    }

    public function testNonFoldableUnaryOpFallsBackToOriginalNode(): void
    {
        $node = new UnaryOpNode(
            operand: new IdentifierNode(
                name: 'a',
            ),
            operator: UnarySymbol::NOT,
        );

        $result = $this->optimize(
            nodes: [
                $node,
            ],
        );

        self::assertSame(
            [
                $node,
            ],
            $result->stream->nodes,
        );

        self::assertFalse($result->changed);
    }

    public function testBlockBodyIsOptimizedRecursively(): void
    {
        $result = $this->optimize(
            nodes: [
                new BlockNode(
                    name: 'main',
                    body: [
                        new BinaryOpNode(
                            left: LiteralNode::createInt(2),
                            right: LiteralNode::createInt(3),
                            operator: BinarySymbol::ADD,
                        ),
                    ],
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(BlockNode::class, $result->stream->nodes[0]);
        self::assertSame('main', $result->stream->nodes[0]->name);
        self::assertCount(1, $result->stream->nodes[0]->body);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]->body[0]);
        self::assertSame('5', $result->stream->nodes[0]->body[0]->operand);
        self::assertTrue($result->changed);
    }

    public function testAssignmentInsideBlockInvalidatesConstantAfterBlock(): void
    {
        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'x',
                    ),
                    value: LiteralNode::createInt(1),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                new BlockNode(
                    name: 'main',
                    body: [
                        new AssignmentNode(
                            name: new IdentifierNode(
                                name: 'x',
                            ),
                            value: LiteralNode::createInt(2),
                            operator: AssignmentSymbol::ASSIGN,
                        ),
                    ],
                ),
                new EchoNode(
                    operand: new IdentifierNode(
                        name: 'x',
                    ),
                ),
            ],
        );

        self::assertCount(3, $result->stream->nodes);
        self::assertInstanceOf(EchoNode::class, $result->stream->nodes[2]);
        self::assertInstanceOf(IdentifierNode::class, $result->stream->nodes[2]->operand);
    }

    public function testYieldInvalidatesConstantAfterIt(): void
    {
        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'x',
                    ),
                    value: LiteralNode::createInt(1),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                new YieldNode(
                    name: 'main',
                ),
                new EchoNode(
                    operand: new IdentifierNode(
                        name: 'x',
                    ),
                ),
            ],
        );

        self::assertCount(3, $result->stream->nodes);
        self::assertInstanceOf(EchoNode::class, $result->stream->nodes[2]);
        self::assertInstanceOf(IdentifierNode::class, $result->stream->nodes[2]->operand);
    }

    public function testDoWhileBodyIsOptimizedRecursively(): void
    {
        $result = $this->optimize(
            nodes: [
                new DoWhileNode(
                    operand: new IdentifierNode(
                        name: 'cond',
                    ),
                    body: [
                        new BinaryOpNode(
                            left: LiteralNode::createInt(1),
                            right: LiteralNode::createInt(1),
                            operator: BinarySymbol::ADD,
                        ),
                    ],
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(DoWhileNode::class, $result->stream->nodes[0]);
        self::assertCount(1, $result->stream->nodes[0]->body);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]->body[0]);
        self::assertSame('2', $result->stream->nodes[0]->body[0]->operand);
        self::assertTrue($result->changed);
    }

    public function testTextNodesAreMergedAcrossStream(): void
    {
        $result = $this->optimize(
            nodes: [
                new TextNode(
                    text: 'foo',
                ),
                new TextNode(
                    text: 'bar',
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]);
        self::assertSame('foobar', $result->stream->nodes[0]->text);
        self::assertSame(TextContext::NONE, $result->stream->nodes[0]->context);
        self::assertTrue($result->changed);
    }

    public function testConditionalWithFoldableOperandRewritesCondition(): void
    {
        $result = $this->optimize(
            nodes: [
                new ConditionalNode(
                    operand: new BinaryOpNode(
                        left: LiteralNode::createInt(1),
                        right: LiteralNode::createInt(1),
                        operator: BinarySymbol::ADD,
                    ),
                    body: [
                        new TextNode(
                            text: 'body',
                        ),
                    ],
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(ConditionalNode::class, $result->stream->nodes[0]);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]->operand);
        self::assertSame('2', $result->stream->nodes[0]->operand->operand);
        self::assertCount(1, $result->stream->nodes[0]->body);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[0]->body[0]);
        self::assertSame('body', $result->stream->nodes[0]->body[0]->text);
        self::assertTrue($result->changed);
    }

    public function testConditionalWithUnfoldableOperandIsKept(): void
    {
        $node = new ConditionalNode(
            operand: new IdentifierNode(
                name: 'cond',
            ),
            body: [
                new TextNode(
                    text: 'body',
                ),
            ],
        );

        $result = $this->optimize(
            nodes: [
                $node,
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(ConditionalNode::class, $result->stream->nodes[0]);
        self::assertInstanceOf(IdentifierNode::class, $result->stream->nodes[0]->operand);
        self::assertSame('cond', $result->stream->nodes[0]->operand->name);
        self::assertFalse($result->changed);
    }

    public function testConditionalBranchOperandIsFolded(): void
    {
        $result = $this->optimize(
            nodes: [
                new ConditionalNode(
                    operand: new IdentifierNode(
                        name: 'cond',
                    ),
                    body: [
                        new TextNode(
                            text: 'main',
                        ),
                    ],
                    branches: [
                        new ConditionalBranchNode(
                            operand: new BinaryOpNode(
                                left: LiteralNode::createInt(3),
                                right: LiteralNode::createInt(4),
                                operator: BinarySymbol::ADD,
                            ),
                            body: [
                                new TextNode(
                                    text: 'branch',
                                ),
                            ],
                        ),
                    ],
                    else: [
                        new TextNode(
                            text: 'fallback',
                        ),
                    ],
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(ConditionalNode::class, $result->stream->nodes[0]);
        self::assertCount(1, $result->stream->nodes[0]->branches);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]->branches[0]->operand);
        self::assertSame('7', $result->stream->nodes[0]->branches[0]->operand->operand);
        self::assertTrue($result->changed);
    }

    public function testConditionalBranchWithUnfoldableOperandIsKept(): void
    {
        $branchOperand = new IdentifierNode(
            name: 'other',
        );

        $result = $this->optimize(
            nodes: [
                new ConditionalNode(
                    operand: new IdentifierNode(
                        name: 'cond',
                    ),
                    body: [
                        new TextNode(
                            text: 'main',
                        ),
                    ],
                    branches: [
                        new ConditionalBranchNode(
                            operand: $branchOperand,
                            body: [
                                new TextNode(
                                    text: 'branch',
                                ),
                            ],
                        ),
                    ],
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(ConditionalNode::class, $result->stream->nodes[0]);
        self::assertCount(1, $result->stream->nodes[0]->branches);
        self::assertSame($branchOperand, $result->stream->nodes[0]->branches[0]->operand);
        self::assertFalse($result->changed);
    }

    public function testAssignmentInsideDoWhileBodyIsNotFoldedAcrossIterations(): void
    {
        $compoundAssignment = new AssignmentNode(
            name: new IdentifierNode(
                name: 'x',
            ),
            value: LiteralNode::createInt(2),
            operator: AssignmentSymbol::ADD,
        );

        $result = $this->optimize(
            nodes: [
                new DoWhileNode(
                    operand: new IdentifierNode(
                        name: 'cond',
                    ),
                    body: [
                        new AssignmentNode(
                            name: new IdentifierNode(
                                name: 'x',
                            ),
                            value: LiteralNode::createInt(1),
                            operator: AssignmentSymbol::ASSIGN,
                        ),
                        $compoundAssignment,
                    ],
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(DoWhileNode::class, $result->stream->nodes[0]);
        self::assertCount(2, $result->stream->nodes[0]->body);
        self::assertSame($compoundAssignment, $result->stream->nodes[0]->body[1]);
    }

    public function testEchoOfReducibleExpressionIsRewrappedWhenResultIsNotLiteral(): void
    {
        $name = new IdentifierNode(
            name: 'name',
        );

        $result = $this->optimize(
            nodes: [
                new EchoNode(
                    operand: new BinaryOpNode(
                        left: LiteralNode::createString('hello-'),
                        right: $name,
                        operator: BinarySymbol::CONCAT,
                    ),
                ),
            ],
        );

        self::assertCount(1, $result->stream->nodes);
        self::assertInstanceOf(EchoNode::class, $result->stream->nodes[0]);
        self::assertInstanceOf(ConcatNode::class, $result->stream->nodes[0]->operand);
        self::assertCount(2, $result->stream->nodes[0]->operand->operands);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[0]->operand->operands[0]);
        self::assertSame('hello-', $result->stream->nodes[0]->operand->operands[0]->operand);
        self::assertSame($name, $result->stream->nodes[0]->operand->operands[1]);
        self::assertTrue($result->changed);
    }

    public function testNativeRangeCallWithConstantBoundsIsNotFolded(): void
    {
        $range = new FunctionCallNode(
            name: new IdentifierNode(
                name: 'range',
            ),
            arguments: [
                LiteralNode::createInt(1),
                LiteralNode::createInt(3),
            ],
            dispatch: CallDispatch::NATIVE,
        );

        $assignment = new AssignmentNode(
            name: new IdentifierNode(
                name: 'pages',
            ),
            value: $range,
            operator: AssignmentSymbol::ASSIGN,
        );

        $echo = new EchoNode(
            operand: new IdentifierNode(
                name: 'pages',
            ),
        );

        $result = $this->optimize(
            nodes: [
                $assignment,
                $echo,
            ],
        );

        self::assertCount(2, $result->stream->nodes);
        self::assertInstanceOf(AssignmentNode::class, $result->stream->nodes[0]);
        self::assertSame($range, $result->stream->nodes[0]->value);
        self::assertInstanceOf(EchoNode::class, $result->stream->nodes[1]);
        self::assertInstanceOf(IdentifierNode::class, $result->stream->nodes[1]->operand);
    }

    public function testAssignmentInUnresolvedBranchMakesVariableVarying(): void
    {
        $read = new EchoNode(
            operand: new BinaryOpNode(
                left: new IdentifierNode(
                    name: 'c',
                ),
                right: LiteralNode::createInt(1),
                operator: BinarySymbol::ADD,
            ),
        );

        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'c',
                    ),
                    value: LiteralNode::createInt(0),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                new ConditionalNode(
                    operand: new IdentifierNode(
                        name: 'flag',
                    ),
                    body: [
                        new AssignmentNode(
                            name: new IdentifierNode(
                                name: 'c',
                            ),
                            value: LiteralNode::createInt(5),
                            operator: AssignmentSymbol::ASSIGN,
                        ),
                    ],
                ),
                $read,
            ],
        );

        self::assertCount(3, $result->stream->nodes);
        self::assertSame($read, $result->stream->nodes[2]);
    }

    public function testAssignmentAgreeingOnEveryBranchStaysConstant(): void
    {
        $result = $this->optimize(
            nodes: [
                new ConditionalNode(
                    operand: new IdentifierNode(
                        name: 'flag',
                    ),
                    body: [
                        new AssignmentNode(
                            name: new IdentifierNode(
                                name: 'c',
                            ),
                            value: LiteralNode::createInt(5),
                            operator: AssignmentSymbol::ASSIGN,
                        ),
                    ],
                    else: [
                        new AssignmentNode(
                            name: new IdentifierNode(
                                name: 'c',
                            ),
                            value: LiteralNode::createInt(5),
                            operator: AssignmentSymbol::ASSIGN,
                        ),
                    ],
                ),
                new EchoNode(
                    operand: new BinaryOpNode(
                        left: new IdentifierNode(
                            name: 'c',
                        ),
                        right: LiteralNode::createInt(1),
                        operator: BinarySymbol::ADD,
                    ),
                ),
            ],
        );

        self::assertCount(2, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[1]);
        self::assertSame('6', $result->stream->nodes[1]->text);
    }

    public function testAssignmentInTakenBranchStaysConstant(): void
    {
        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'c',
                    ),
                    value: LiteralNode::createInt(0),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                new ConditionalNode(
                    operand: LiteralNode::createBool(true),
                    body: [
                        new AssignmentNode(
                            name: new IdentifierNode(
                                name: 'c',
                            ),
                            value: LiteralNode::createInt(5),
                            operator: AssignmentSymbol::ASSIGN,
                        ),
                    ],
                    else: [
                        new AssignmentNode(
                            name: new IdentifierNode(
                                name: 'c',
                            ),
                            value: LiteralNode::createInt(9),
                            operator: AssignmentSymbol::ASSIGN,
                        ),
                    ],
                ),
                new EchoNode(
                    operand: new BinaryOpNode(
                        left: new IdentifierNode(
                            name: 'c',
                        ),
                        right: LiteralNode::createInt(1),
                        operator: BinarySymbol::ADD,
                    ),
                ),
            ],
        );

        self::assertCount(3, $result->stream->nodes);
        self::assertInstanceOf(TextNode::class, $result->stream->nodes[2]);
        self::assertSame('6', $result->stream->nodes[2]->text);
    }

    public function testBranchConditionIsFoldedAgainstScopeBeforeTheConditional(): void
    {
        $result = $this->optimize(
            nodes: [
                new AssignmentNode(
                    name: new IdentifierNode(
                        name: 'c',
                    ),
                    value: LiteralNode::createInt(0),
                    operator: AssignmentSymbol::ASSIGN,
                ),
                new ConditionalNode(
                    operand: new IdentifierNode(
                        name: 'flag',
                    ),
                    body: [
                        new AssignmentNode(
                            name: new IdentifierNode(
                                name: 'c',
                            ),
                            value: LiteralNode::createInt(1),
                            operator: AssignmentSymbol::ASSIGN,
                        ),
                    ],
                    branches: [
                        new ConditionalBranchNode(
                            operand: new BinaryOpNode(
                                left: new IdentifierNode(
                                    name: 'c',
                                ),
                                right: LiteralNode::createInt(0),
                                operator: BinarySymbol::STRICT_EQUAL_IMPLICIT,
                            ),
                            body: [
                                new TextNode(
                                    text: 'zero',
                                ),
                            ],
                        ),
                    ],
                ),
            ],
        );

        self::assertCount(2, $result->stream->nodes);
        self::assertInstanceOf(ConditionalNode::class, $result->stream->nodes[1]);
        self::assertInstanceOf(LiteralNode::class, $result->stream->nodes[1]->branches[0]->operand);
        self::assertSame(Type::BOOL, $result->stream->nodes[1]->branches[0]->operand->type);
        self::assertSame('true', $result->stream->nodes[1]->branches[0]->operand->operand);
    }
}
