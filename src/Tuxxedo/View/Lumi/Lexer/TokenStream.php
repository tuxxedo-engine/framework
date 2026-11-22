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

namespace Tuxxedo\View\Lumi\Lexer;

use Tuxxedo\View\Lumi\Syntax\Token\TokenInterface;

class TokenStream implements TokenStreamInterface
{
    public private(set) int $position = 0;

    /**
     * @param TokenInterface[] $tokens
     */
    public function __construct(
        public readonly array $tokens,
    ) {
    }

    public function __clone()
    {
        $this->position = 0;
    }

    public function eof(): bool
    {
        return $this->position === \sizeof($this->tokens);
    }

    public function current(): TokenInterface
    {
        if ($this->eof()) {
            throw LexerException::fromTokenStreamEof();
        }

        return $this->tokens[$this->position];
    }

    public function currentIs(
        string $tokenClassName,
        ?string $op1 = null,
        ?string $op2 = null,
    ): bool {
        $token = $this->current();

        if (!\is_a($token, $tokenClassName, true)) {
            return false;
        }

        if ($op1 !== null && $token->op1 !== $op1) {
            return false;
        }

        if ($op2 !== null && $token->op2 !== $op2) {
            return false;
        }

        return true;
    }

    public function peek(
        int $position = 1,
    ): ?TokenInterface {
        if ($this->eof() || ($this->position + $position) >= \sizeof($this->tokens)) {
            return null;
        }

        return $this->tokens[$this->position + $position];
    }

    public function peekIs(
        string $tokenClassName,
        ?string $op1 = null,
        ?string $op2 = null,
    ): bool {
        $token = $this->peek();

        if (
            $token === null ||
            !\is_a($token, $tokenClassName, true)
        ) {
            return false;
        }

        if ($op1 !== null && $token->op1 !== $op1) {
            return false;
        }

        if ($op2 !== null && $token->op2 !== $op2) {
            return false;
        }

        return true;
    }

    public function consume(): TokenInterface
    {
        $slots = \sizeof($this->tokens) - $this->position;

        if ($slots < 1) {
            throw LexerException::fromTokenStreamEof();
        }

        $this->position++;

        return $this->tokens[$this->position - 1];
    }

    public function expect(
        string $tokenClassName,
        ?string $op1 = null,
        ?string $op2 = null,
    ): TokenInterface {
        $current = $this->current();

        if (!\is_a($current, $tokenClassName, true)) {
            throw LexerException::fromUnexpectedToken(
                tokenName: $current::syntax(),
                expectedTokenName: $tokenClassName::syntax(),
                line: $current->line,
            );
        } elseif ($op1 !== null && $current->op1 !== $op1) {
            if ($current->op1 === null) {
                throw LexerException::fromMalformedToken(
                    line: $current->line,
                );
            }

            throw LexerException::fromUnexpectedTokenOp(
                operand: 'op1',
                actualOperand: $current->op1,
                expectedOperand: $op1,
                line: $current->line,
            );
        } elseif ($op2 !== null && $current->op2 !== $op2) {
            if ($current->op1 === null || $current->op2 === null) {
                throw LexerException::fromMalformedToken(
                    line: $current->line,
                );
            }

            throw LexerException::fromUnexpectedTokenOp(
                operand: 'op2',
                actualOperand: $current->op2,
                expectedOperand: $op2,
                line: $current->line,
            );
        }

        $this->consume();

        return $current;
    }
}
