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

namespace Tuxxedo\View\Lumi\Parser\Expression;

use Tuxxedo\View\Lumi\Lexer\TokenStreamInterface;
use Tuxxedo\View\Lumi\Parser\ParserException;
use Tuxxedo\View\Lumi\Syntax\Node\ArrayAccessNode;
use Tuxxedo\View\Lumi\Syntax\Node\ArrayItemNode;
use Tuxxedo\View\Lumi\Syntax\Node\ArrayNode;
use Tuxxedo\View\Lumi\Syntax\Node\BinaryOpNode;
use Tuxxedo\View\Lumi\Syntax\Node\CallDispatch;
use Tuxxedo\View\Lumi\Syntax\Node\ExpressionNodeInterface;
use Tuxxedo\View\Lumi\Syntax\Node\FilterCallNode;
use Tuxxedo\View\Lumi\Syntax\Node\FilterOrBitwiseOrNode;
use Tuxxedo\View\Lumi\Syntax\Node\FunctionCallNode;
use Tuxxedo\View\Lumi\Syntax\Node\GroupNode;
use Tuxxedo\View\Lumi\Syntax\Node\IdentifierNode;
use Tuxxedo\View\Lumi\Syntax\Node\LiteralNode;
use Tuxxedo\View\Lumi\Syntax\Node\MethodCallNode;
use Tuxxedo\View\Lumi\Syntax\Node\PropertyAccessNode;
use Tuxxedo\View\Lumi\Syntax\Node\TernaryNode;
use Tuxxedo\View\Lumi\Syntax\Node\UnaryOpNode;
use Tuxxedo\View\Lumi\Syntax\Operator\Associativity;
use Tuxxedo\View\Lumi\Syntax\Operator\BinarySymbol;
use Tuxxedo\View\Lumi\Syntax\Operator\CharacterSymbol;
use Tuxxedo\View\Lumi\Syntax\Operator\Precedence;
use Tuxxedo\View\Lumi\Syntax\Operator\UnarySymbol;
use Tuxxedo\View\Lumi\Syntax\Token\CharacterToken;
use Tuxxedo\View\Lumi\Syntax\Token\IdentifierToken;
use Tuxxedo\View\Lumi\Syntax\Token\LiteralToken;
use Tuxxedo\View\Lumi\Syntax\Token\OperatorToken;
use Tuxxedo\View\Lumi\Syntax\Token\TokenInterface;
use Tuxxedo\View\Lumi\Syntax\Type;

class ExpressionParser implements ExpressionParserInterface
{
    public function parse(
        TokenStreamInterface $stream,
        int $startingLine,
    ): ExpressionNodeInterface {
        if ($stream->eof()) {
            throw ParserException::fromEmptyExpression(
                line: $startingLine,
            );
        }

        $node = $this->parseExpression($stream, Precedence::LOWEST);

        if (!$stream->eof()) {
            $token = $stream->current();

            throw ParserException::fromUnexpectedToken(
                tokenName: $token::syntax(),
                line: $token->line,
            );
        }

        return $node;
    }

    private function parseExpression(
        TokenStreamInterface $stream,
        Precedence|int $rightBindingPower,
    ): ExpressionNodeInterface {
        $left = $this->nud($stream, $stream->current());

        if ($rightBindingPower instanceof Precedence) {
            $rightBindingPower = $rightBindingPower->value;
        }

        while (!$stream->eof()) {
            $token = $stream->current();

            if ($rightBindingPower >= $this->bindingPower($stream, $token)->value) {
                break;
            }

            $left = $this->led($stream, $token, $left);
        }

        return $left;
    }

    /**
     * @throws ParserException
     */
    private function nud(
        TokenStreamInterface $stream,
        TokenInterface $token,
    ): ExpressionNodeInterface {
        switch (true) {
            case $token instanceof LiteralToken:
                $stream->consume();

                $type = Type::fromString($token->op2);

                if ($type === null) {
                    throw ParserException::fromUnexpectedToken(
                        tokenName: $token->op2,
                        line: $token->line,
                    );
                }

                return new LiteralNode(
                    operand: $token->op1,
                    type: $type,
                );

            case $token instanceof IdentifierToken:
                $stream->consume();

                return new IdentifierNode(
                    name: $token->op1,
                );

            case $token instanceof CharacterToken:
                if ($token->op1 === CharacterSymbol::LEFT_PARENTHESIS->symbol()) {
                    $stream->consume();

                    $operand = $this->parseExpression($stream, Precedence::LOWEST);

                    $this->expectCharacter(
                        stream: $stream,
                        character: CharacterSymbol::RIGHT_PARENTHESIS,
                    );

                    return new GroupNode(
                        operand: $operand,
                    );
                }

                if ($token->op1 === CharacterSymbol::LEFT_SQUARE_BRACKET->symbol()) {
                    $stream->consume();

                    $items = $this->parseArrayItems($stream);

                    $this->expectCharacter(
                        stream: $stream,
                        character: CharacterSymbol::RIGHT_SQUARE_BRACKET,
                    );

                    return new ArrayNode(
                        items: $items,
                    );
                }

                throw ParserException::fromUnexpectedToken(
                    tokenName: $token->op1,
                    line: $token->line,
                );

            case $token instanceof OperatorToken:
                if ($token->op1 === BinarySymbol::NULL_SAFE_ACCESS->symbol()) {
                    throw ParserException::fromUnexpectedToken(
                        tokenName: $token->op1,
                        line: $token->line,
                    );
                }

                if (
                    $token->op1 === UnarySymbol::NEGATE->symbol() ||
                    $token->op1 === UnarySymbol::NOT->symbol() ||
                    $token->op1 === UnarySymbol::BITWISE_NOT->symbol() ||
                    $token->op1 === UnarySymbol::INCREMENT_PRE->symbol() ||
                    $token->op1 === UnarySymbol::DECREMENT_PRE->symbol()
                ) {
                    $stream->consume();

                    $operator = UnarySymbol::from($token);
                    $expr = $this->parseExpression($stream, $operator->precedence());

                    if (
                        $operator === UnarySymbol::INCREMENT_PRE ||
                        $operator === UnarySymbol::DECREMENT_PRE
                    ) {
                        $this->expectMutableUnaryOperand(
                            operand: $expr,
                            operator: $operator,
                            line: $token->line,
                        );
                    }

                    return new UnaryOpNode(
                        operand: $expr,
                        operator: $operator,
                    );
                }
        }

        throw ParserException::fromUnexpectedToken(
            tokenName: $token::syntax(),
            line: $token->line,
        );
    }

    private function led(
        TokenStreamInterface $stream,
        TokenInterface $token,
        ExpressionNodeInterface $left,
    ): ExpressionNodeInterface {
        if ($token instanceof CharacterToken) {
            if ($token->op1 === CharacterSymbol::QUESTION->symbol()) {
                $stream->consume();

                $then = null;

                if (
                    $stream->eof() ||
                    !$stream->currentIs(CharacterToken::class, CharacterSymbol::COLON->symbol())
                ) {
                    $then = $this->parseExpression($stream, Precedence::LOWEST);
                }

                $this->expectCharacter(
                    stream: $stream,
                    character: CharacterSymbol::COLON,
                );

                return new TernaryNode(
                    condition: $left,
                    then: $then,
                    else: $this->parseExpression($stream, Precedence::TERNARY->value - 1),
                );
            }

            if ($token->op1 === CharacterSymbol::RANGE->symbol()) {
                $stream->consume();

                return new FunctionCallNode(
                    name: new IdentifierNode(
                        name: 'range',
                    ),
                    arguments: [
                        $left,
                        $this->parseExpression($stream, Precedence::RANGE),
                    ],
                    dispatch: CallDispatch::NATIVE,
                );
            }

            if ($token->op1 === CharacterSymbol::LEFT_PARENTHESIS->symbol()) {
                $stream->consume();

                $arguments = $this->parseArgumentList($stream);

                $this->expectCharacter(
                    stream: $stream,
                    character: CharacterSymbol::RIGHT_PARENTHESIS,
                );

                return new FunctionCallNode(
                    name: $left,
                    arguments: $arguments,
                );
            }

            if ($token->op1 === CharacterSymbol::LEFT_SQUARE_BRACKET->symbol()) {
                $stream->consume();

                $key = $this->parseExpression($stream, Precedence::LOWEST);

                $this->expectCharacter(
                    stream: $stream,
                    character: CharacterSymbol::RIGHT_SQUARE_BRACKET,
                );

                return new ArrayAccessNode(
                    array: $left,
                    key: $key,
                );
            }

            if ($token->op1 === CharacterSymbol::DOT->symbol()) {
                $stream->consume();

                $name = $stream->current();

                if (!$name instanceof IdentifierToken) {
                    throw ParserException::fromUnexpectedToken(
                        tokenName: $name::syntax(),
                        line: $name->line,
                    );
                }

                $stream->consume();

                if (
                    !$stream->eof() &&
                    $stream->currentIs(CharacterToken::class, CharacterSymbol::LEFT_PARENTHESIS->symbol())
                ) {
                    $stream->consume();

                    $arguments = $this->parseArgumentList($stream);

                    $this->expectCharacter(
                        stream: $stream,
                        character: CharacterSymbol::RIGHT_PARENTHESIS,
                    );

                    return new MethodCallNode(
                        caller: $left,
                        name: $name->op1,
                        arguments: $arguments,
                    );
                }

                return new PropertyAccessNode(
                    accessor: $left,
                    property: $name->op1,
                );
            }
        }

        if ($token instanceof OperatorToken) {
            if ($token->op1 === BinarySymbol::NULL_SAFE_ACCESS->symbol()) {
                $stream->consume();

                $after = $stream->current();

                if ($after instanceof IdentifierToken) {
                    $stream->consume();

                    if (
                        !$stream->eof() &&
                        $stream->currentIs(CharacterToken::class, CharacterSymbol::LEFT_PARENTHESIS->symbol())
                    ) {
                        $stream->consume();

                        $arguments = $this->parseArgumentList($stream);

                        $this->expectCharacter(
                            stream: $stream,
                            character: CharacterSymbol::RIGHT_PARENTHESIS,
                        );

                        return new MethodCallNode(
                            caller: $left,
                            name: $after->op1,
                            arguments: $arguments,
                            nullSafe: true,
                        );
                    }

                    return new PropertyAccessNode(
                        accessor: $left,
                        property: $after->op1,
                        nullSafe: true,
                    );
                }

                throw ParserException::fromUnexpectedToken(
                    tokenName: $after->op1 ?? $after::syntax(),
                    line: $after->line,
                );
            }

            if (UnarySymbol::is($token, post: true)) {
                $operator = UnarySymbol::from($token, post: true);

                if (
                    $operator === UnarySymbol::INCREMENT_POST ||
                    $operator === UnarySymbol::DECREMENT_POST
                ) {
                    $stream->consume();

                    $this->expectMutableUnaryOperand(
                        operand: $left,
                        operator: $operator,
                        line: $token->line,
                    );

                    return new UnaryOpNode(
                        operand: $left,
                        operator: $operator,
                    );
                }
            }

            if (BinarySymbol::is($token)) {
                $operator = BinarySymbol::from($token);

                $stream->consume();

                if ($operator === BinarySymbol::BITWISE_OR && !$stream->eof()) {
                    $filter = $stream->current();

                    if ($filter instanceof IdentifierToken) {
                        return $this->parseFilter($stream, $left, $filter);
                    }
                }

                $next = $operator->associativity() === Associativity::RIGHT
                    ? $operator->precedence()->value - 1
                    : $operator->precedence();

                $right = $this->parseExpression(
                    stream: $stream,
                    rightBindingPower: $next,
                );

                if (
                    $operator === BinarySymbol::EXPONENTIATE &&
                    $left instanceof LiteralNode &&
                    (
                        $left->type === Type::INT ||
                        $left->type === Type::FLOAT
                    ) &&
                    \str_starts_with($left->operand, '-')
                ) {
                    return new UnaryOpNode(
                        operand: new BinaryOpNode(
                            left: new LiteralNode(
                                operand: \substr($left->operand, 1),
                                type: $left->type,
                            ),
                            right: $right,
                            operator: $operator,
                        ),
                        operator: UnarySymbol::NEGATE,
                    );
                }

                if ($operator === BinarySymbol::BITWISE_OR) {
                    if ($right instanceof LiteralNode) {
                        return new BinaryOpNode(
                            left: $left,
                            right: $right,
                            operator: $operator,
                        );
                    }

                    if (
                        $right instanceof FunctionCallNode &&
                        $right->dispatch === CallDispatch::NATIVE
                    ) {
                        return new BinaryOpNode(
                            left: $left,
                            right: $right,
                            operator: $operator,
                        );
                    }

                    return new FilterOrBitwiseOrNode(
                        left: $left,
                        right: $right,
                    );
                }

                return new BinaryOpNode(
                    left: $left,
                    right: $right,
                    operator: $operator,
                );
            }
        }

        // @codeCoverageIgnoreStart
        throw ParserException::fromUnexpectedToken(
            tokenName: $token->op1 ?? $token::syntax(),
            line: $token->line,
        );
        // @codeCoverageIgnoreEnd
    }

    private function bindingPower(
        TokenStreamInterface $stream,
        TokenInterface $token,
    ): Precedence {
        if (
            $token instanceof OperatorToken &&
            $token->op1 === BinarySymbol::BITWISE_OR->symbol() &&
            $stream->peek() instanceof IdentifierToken
        ) {
            return Precedence::FILTER;
        }

        return $this->lbp($token);
    }

    /**
     * @throws ParserException
     */
    private function parseFilter(
        TokenStreamInterface $stream,
        ExpressionNodeInterface $left,
        IdentifierToken $name,
    ): ExpressionNodeInterface {
        $stream->consume();

        if (
            !$stream->eof() &&
            $stream->currentIs(CharacterToken::class, CharacterSymbol::LEFT_PARENTHESIS->symbol())
        ) {
            $stream->consume();

            $arguments = $this->parseArgumentList($stream);

            $this->expectCharacter(
                stream: $stream,
                character: CharacterSymbol::RIGHT_PARENTHESIS,
            );

            return new FilterCallNode(
                left: $left,
                name: $name->op1,
                arguments: $arguments,
            );
        }

        return new FilterOrBitwiseOrNode(
            left: $left,
            right: new IdentifierNode(
                name: $name->op1,
            ),
        );
    }

    private function lbp(
        TokenInterface $token,
    ): Precedence {
        if ($token instanceof CharacterToken) {
            return CharacterSymbol::from($token)->precedence();
        }

        if ($token instanceof OperatorToken) {
            if (
                $token->op1 === UnarySymbol::INCREMENT_POST->symbol() ||
                $token->op1 === UnarySymbol::DECREMENT_POST->symbol()
            ) {
                return UnarySymbol::from($token)->precedence();
            }

            if (BinarySymbol::is($token)) {
                return BinarySymbol::from($token)->precedence();
            }
        }

        return Precedence::LOWEST;
    }

    /**
     * @return array<int|string, ExpressionNodeInterface>
     */
    private function parseArgumentList(
        TokenStreamInterface $stream,
    ): array {
        $token = $stream->current();

        if (
            $token instanceof CharacterToken &&
            $token->op1 === CharacterSymbol::RIGHT_PARENTHESIS->symbol()
        ) {
            return [];
        }

        $arguments = [];

        $this->parseArgument($stream, $arguments);

        while (!$stream->eof()) {
            $token = $stream->current();

            if (
                $token instanceof CharacterToken &&
                $token->op1 === CharacterSymbol::COMMA->symbol()
            ) {
                $stream->consume();

                $token = $stream->current();

                if (
                    $token instanceof CharacterToken &&
                    $token->op1 === CharacterSymbol::RIGHT_PARENTHESIS->symbol()
                ) {
                    break;
                }

                $this->parseArgument($stream, $arguments);

                continue;
            }

            break;
        }

        return $arguments;
    }

    /**
     * @param array<int|string, ExpressionNodeInterface> $arguments
     *
     * @throws ParserException
     */
    private function parseArgument(
        TokenStreamInterface $stream,
        array &$arguments,
    ): void {
        $token = $stream->current();

        if (
            $token instanceof IdentifierToken &&
            $stream->peekIs(CharacterToken::class, CharacterSymbol::COLON->symbol())
        ) {
            $stream->consume();
            $stream->consume();

            if (\array_key_exists($token->op1, $arguments)) {
                throw ParserException::fromDuplicateNamedArgument(
                    name: $token->op1,
                    line: $token->line,
                );
            }

            $arguments[$token->op1] = $this->parseExpression($stream, Precedence::LOWEST);

            return;
        }

        if (!\array_is_list($arguments)) {
            throw ParserException::fromPositionalArgumentAfterNamedArgument(
                line: $token->line,
            );
        }

        $arguments[] = $this->parseExpression($stream, Precedence::LOWEST);
    }

    /**
     * @return ArrayItemNode[]
     */
    private function parseArrayItems(
        TokenStreamInterface $stream,
    ): array {
        $token = $stream->current();

        if (
            $token instanceof CharacterToken &&
            $token->op1 === CharacterSymbol::RIGHT_SQUARE_BRACKET->symbol()
        ) {
            return [];
        }

        $items = [
            $this->parseArrayItem($stream),
        ];

        while (!$stream->eof()) {
            $token = $stream->current();

            if (
                $token instanceof CharacterToken &&
                $token->op1 === CharacterSymbol::COMMA->symbol()
            ) {
                $stream->consume();

                $token = $stream->current();

                if (
                    $token instanceof CharacterToken &&
                    $token->op1 === CharacterSymbol::RIGHT_SQUARE_BRACKET->symbol()
                ) {
                    break;
                }

                $items[] = $this->parseArrayItem($stream);

                continue;
            }

            break;
        }

        return $items;
    }

    private function parseArrayItem(
        TokenStreamInterface $stream,
    ): ArrayItemNode {
        $expr = $this->parseExpression($stream, Precedence::LOWEST);
        $token = $stream->current();

        if (
            $token instanceof CharacterToken &&
            $token->op1 === CharacterSymbol::COLON->symbol()
        ) {
            $stream->consume();

            return new ArrayItemNode(
                value: $this->parseExpression($stream, Precedence::LOWEST),
                key: $expr instanceof IdentifierNode
                    ? LiteralNode::createString($expr->name)
                    : $expr,
            );
        }

        return new ArrayItemNode(
            value: $expr,
        );
    }

    /**
     * @throws ParserException
     */
    private function expectCharacter(
        TokenStreamInterface $stream,
        CharacterSymbol $character,
    ): void {
        $token = $stream->current();

        if (!$token instanceof CharacterToken) {
            throw ParserException::fromUnexpectedToken(
                tokenName: $token::syntax(),
                line: $token->line,
            );
        }

        if ($token->op1 !== $character->symbol()) {
            throw ParserException::fromUnexpectedToken(
                tokenName: $token->op1,
                line: $token->line,
            );
        }

        $stream->consume();
    }

    /**
     * @throws ParserException
     */
    private function expectMutableUnaryOperand(
        ExpressionNodeInterface $operand,
        UnarySymbol $operator,
        int $line,
    ): void {
        while ($operand instanceof GroupNode) {
            $operand = $operand->operand;
        }

        if (
            !$operand instanceof IdentifierNode &&
            !$operand instanceof PropertyAccessNode &&
            !$operand instanceof ArrayAccessNode
        ) {
            throw ParserException::fromInvalidUnaryMutation(
                operator: $operator,
                line: $line,
            );
        }
    }
}
