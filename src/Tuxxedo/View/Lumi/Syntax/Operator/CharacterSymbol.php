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

namespace Tuxxedo\View\Lumi\Syntax\Operator;

use Tuxxedo\View\Lumi\Parser\ParserException;
use Tuxxedo\View\Lumi\Syntax\Token\CharacterToken;
use Tuxxedo\View\Lumi\Syntax\Token\TokenInterface;

enum CharacterSymbol implements SymbolInterface, ExpressionSymbolInterface
{
    case LEFT_PARENTHESIS;
    case RIGHT_PARENTHESIS;
    case LEFT_SQUARE_BRACKET;
    case RIGHT_SQUARE_BRACKET;
    case COMMA;
    case DOT;
    case COLON;
    case QUESTION;
    case RANGE;

    public static function all(): array
    {
        return \array_map(
            static fn (self $operator): string => $operator->symbol(),
            self::cases(),
        );
    }

    public static function is(
        TokenInterface $token,
    ): bool {
        if (!$token instanceof CharacterToken) {
            return false;
        }

        return \in_array($token->op1, self::all(), true);
    }

    public static function from(
        TokenInterface $token,
    ): static {
        if ($token instanceof CharacterToken) {
            foreach (self::cases() as $character) {
                if ($token->op1 === $character->symbol()) {
                    return $character;
                }
            }
        }

        throw ParserException::fromUnexpectedTokenWithExpectsOneOf(
            tokenName: $token::syntax(),
            expectedTokenNames: self::all(),
            line: $token->line,
        );
    }

    public function symbol(): string
    {
        return match ($this) {
            self::LEFT_PARENTHESIS => '(',
            self::RIGHT_PARENTHESIS => ')',
            self::LEFT_SQUARE_BRACKET => '[',
            self::RIGHT_SQUARE_BRACKET => ']',
            self::COMMA => ',',
            self::DOT => '.',
            self::COLON => ':',
            self::QUESTION => '?',
            self::RANGE => '..',
        };
    }

    public function precedence(): Precedence
    {
        return match ($this) {
            self::LEFT_PARENTHESIS, self::LEFT_SQUARE_BRACKET, self::DOT => Precedence::ACCESS,
            self::QUESTION => Precedence::TERNARY,
            self::RANGE => Precedence::RANGE,
            default => Precedence::LOWEST,
        };
    }
}
