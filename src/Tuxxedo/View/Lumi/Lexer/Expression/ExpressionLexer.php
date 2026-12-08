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

namespace Tuxxedo\View\Lumi\Lexer\Expression;

use Tuxxedo\View\Lumi\Lexer\ByteStream;
use Tuxxedo\View\Lumi\Lexer\ByteStreamInterface;
use Tuxxedo\View\Lumi\Lexer\LexerException;
use Tuxxedo\View\Lumi\Syntax\Operator\AssignmentSymbol;
use Tuxxedo\View\Lumi\Syntax\Operator\BinarySymbol;
use Tuxxedo\View\Lumi\Syntax\Operator\CharacterSymbol;
use Tuxxedo\View\Lumi\Syntax\Operator\UnarySymbol;
use Tuxxedo\View\Lumi\Syntax\Token\CharacterToken;
use Tuxxedo\View\Lumi\Syntax\Token\IdentifierToken;
use Tuxxedo\View\Lumi\Syntax\Token\LiteralToken;
use Tuxxedo\View\Lumi\Syntax\Token\OperatorToken;
use Tuxxedo\View\Lumi\Syntax\Token\TokenInterface;
use Tuxxedo\View\Lumi\Syntax\Type;

class ExpressionLexer implements ExpressionLexerInterface
{
    /**
     * @var string[]
     */
    private readonly array $operators;

    /**
     * @var string[]
     */
    private readonly array $characterSymbols;

    public function __construct()
    {
        $operators = [];
        $characterSymbols = [];

        foreach ([...AssignmentSymbol::cases(), ...BinarySymbol::cases(), ...UnarySymbol::cases()] as $operator) {
            $operators[] = $operator->symbol();
        }

        foreach ([...CharacterSymbol::cases()] as $characterSymbol) {
            $characterSymbols[] = $characterSymbol->symbol();
        }

        $this->operators = $operators;
        $this->characterSymbols = $characterSymbols;
    }

    public function lex(
        int $startingLine,
        string $operand,
    ): array {
        $tokens = [];
        $buffer = '';
        $line = $startingLine;
        $inQuote = false;
        $quoteChar = '';
        $stream = ByteStream::createFromString($operand);

        while (!$stream->eof()) {
            $char = $stream->peekCharacter();

            if ($inQuote) {
                $buffer .= $stream->consumeCharacter();

                if ($char === $quoteChar) {
                    $slashes = 0;

                    for ($i = \strlen($buffer) - 2; $i >= 0; $i--) {
                        if ($buffer[$i] === '\\') {
                            $slashes++;
                        } else {
                            break;
                        }
                    }

                    if ($slashes % 2 === 0) {
                        $inQuote = false;
                        $tokens[] = new LiteralToken(
                            line: $line,
                            op1: self::unescapeString(
                                value: \substr($buffer, 1, -1),
                                quote: $quoteChar,
                            ),
                            op2: Type::STRING->name,
                        );

                        $buffer = '';
                        $line = $startingLine + ($stream->line - 1);
                    }
                }

                continue;
            }

            if ($char === '"' || $char === "'") {
                if ($buffer !== '') {
                    $tokens[] = $this->classifyToken($line, $buffer, self::lastToken($tokens));
                    $buffer = '';
                    $line = $startingLine + ($stream->line - 1);
                }

                $inQuote = true;
                $quoteChar = $char;
                $buffer .= $stream->consumeCharacter();

                continue;
            }

            if (\preg_match('/^\s$/u', $char) === 1) {
                $stream->consumeWhitespace();

                if ($buffer !== '') {
                    $tokens[] = $this->classifyToken($line, $buffer, self::lastToken($tokens));
                    $buffer = '';
                    $line = $startingLine + ($stream->line - 1);
                }

                continue;
            }

            if (
                $this->isStartOfNumber($char, $stream) &&
                (
                    $buffer === '' ||
                    $this->isStartOfNumber($buffer[0], $stream)
                ) &&
                (
                    $char !== '-' ||
                    !self::endsOperand(self::lastToken($tokens))
                )
            ) {
                $buffer .= $stream->consumeCharacter();

                while (!$stream->eof()) {
                    $next = $stream->peekCharacter();

                    if ($next === '.' && $stream->peek(2) === '..') {
                        break;
                    }

                    if (
                        \preg_match('/^[0-9eE.]$/', $next) === 1 ||
                        (
                            ($next === '+' || $next === '-') &&
                            \preg_match('/[eE]$/', $buffer) === 1
                        )
                    ) {
                        $buffer .= $stream->consumeCharacter();
                    } else {
                        break;
                    }
                }

                if ($this->isValidInteger($buffer)) {
                    $tokens[] = new LiteralToken(
                        line: $line,
                        op1: \preg_replace('/^(-?)0+(?=\d)/', '$1', $buffer) ?? $buffer,
                        op2: Type::INT->name,
                    );
                } elseif ($this->isValidFloat($buffer)) {
                    $tokens[] = new LiteralToken(
                        line: $line,
                        op1: $buffer,
                        op2: Type::FLOAT->name,
                    );
                } else {
                    throw LexerException::fromInvalidNumber(
                        value: $buffer,
                        line: $line,
                    );
                }

                $buffer = '';
                $line = $startingLine + ($stream->line - 1);

                continue;
            }

            if (\preg_match('/^\p{L}|\p{N}|_$/u', $char) === 1) {
                $buffer .= $stream->consumeCharacter();

                continue;
            }

            if ($buffer !== '') {
                $tokens[] = $this->classifyToken($line, $buffer, self::lastToken($tokens));
                $buffer = '';
                $line = $startingLine + ($stream->line - 1);
            }

            if (\preg_match('/^[^\p{L}\p{N}\s]$/u', $char) === 1) {
                $line = $startingLine + ($stream->line - 1);
                $lastValid = null;

                while (!$stream->eof()) {
                    $buffer .= $stream->consumeCharacter();

                    if (
                        \in_array($buffer, $this->operators, true) ||
                        \in_array($buffer, $this->characterSymbols, true)
                    ) {
                        $lastValid = $buffer;
                    }

                    $next = $stream->peekCharacter();
                    $isNextSymbol = \preg_match('/^[^\p{L}\p{N}\s]$/u', $next) === 1;

                    if (!$isNextSymbol || !$this->isSymbolPrefix($buffer . $next)) {
                        break;
                    }
                }

                if ($lastValid !== null) {
                    $tokens[] = $this->classifySymbol($line, $lastValid);
                    $buffer = '';
                    $line = $startingLine + ($stream->line - 1);
                } elseif (\str_starts_with($buffer, '{')) {
                    throw LexerException::fromCurlyBraceInExpression(
                        line: $line,
                    );
                } else {
                    throw LexerException::fromUnknownSymbol(
                        symbol: $buffer,
                        line: $line,
                    );
                }
            }
        }

        if ($buffer !== '') {
            $tokens[] = $this->classifyToken($line, $buffer, self::lastToken($tokens));
        }

        if ($inQuote) {
            throw LexerException::fromInvalidQuotedString(
                quoteChar: $quoteChar,
                line: $line,
            );
        }

        if (\sizeof($tokens) === 0) {
            throw LexerException::fromEmptyExpression(
                line: $line,
            );
        }

        return self::foldNotIn($tokens);
    }

    /**
     * @param TokenInterface[] $tokens
     */
    private static function lastToken(
        array $tokens,
    ): ?TokenInterface {
        return \sizeof($tokens) > 0
            ? $tokens[\array_key_last($tokens)]
            : null;
    }

    private static function endsOperand(
        ?TokenInterface $token,
    ): bool {
        return $token instanceof LiteralToken ||
            $token instanceof IdentifierToken ||
            (
                $token instanceof CharacterToken &&
                (
                    $token->op1 === CharacterSymbol::RIGHT_PARENTHESIS->symbol() ||
                    $token->op1 === CharacterSymbol::RIGHT_SQUARE_BRACKET->symbol()
                )
            ) ||
            (
                $token instanceof OperatorToken &&
                (
                    $token->op1 === UnarySymbol::INCREMENT_POST->symbol() ||
                    $token->op1 === UnarySymbol::DECREMENT_POST->symbol()
                )
            );
    }

    private static function isPropertyAccessor(
        ?TokenInterface $token,
    ): bool {
        return (
            $token instanceof CharacterToken &&
            $token->op1 === CharacterSymbol::DOT->symbol()
        ) || (
            $token instanceof OperatorToken &&
            $token->op1 === BinarySymbol::NULL_SAFE_ACCESS->symbol()
        );
    }

    /**
     * @param TokenInterface[] $tokens
     * @return TokenInterface[]
     */
    private static function foldNotIn(
        array $tokens,
    ): array {
        $tokens = \array_values($tokens);
        $folded = [];
        $count = \sizeof($tokens);

        for ($index = 0; $index < $count; $index++) {
            $token = $tokens[$index];
            $next = $tokens[$index + 1] ?? null;

            if (
                $token instanceof IdentifierToken &&
                \mb_strtolower($token->op1) === 'not' &&
                $next instanceof OperatorToken &&
                $next->op1 === BinarySymbol::IN->symbol() &&
                !self::isPropertyAccessor(self::lastToken($folded))
            ) {
                $folded[] = new OperatorToken(
                    line: $token->line,
                    op1: BinarySymbol::NOT_IN->symbol(),
                );

                $index++;

                continue;
            }

            $folded[] = $token;
        }

        return $folded;
    }

    private static function unescapeString(
        string $value,
        string $quote,
    ): string {
        return (string) \preg_replace(
            '/\\\\([\\\\' . \preg_quote($quote, '/') . '])/',
            '$1',
            $value,
        );
    }

    private function classifyToken(
        int $line,
        string $value,
        ?TokenInterface $previous,
    ): TokenInterface {
        $word = self::isPropertyAccessor($previous)
            ? null
            : match (\mb_strtolower($value)) {
                'and' => BinarySymbol::AND,
                'or' => BinarySymbol::OR,
                'xor' => BinarySymbol::XOR,
                'in' => BinarySymbol::IN,
                default => null,
            };

        if ($word !== null) {
            return new OperatorToken(
                line: $line,
                op1: $word->symbol(),
            );
        }

        if (\in_array(\mb_strtolower($value), ['true', 'false'], true)) {
            return new LiteralToken(
                line: $line,
                op1: $value,
                op2: Type::BOOL->name,
            );
        }

        if (\mb_strtolower($value) === 'null') {
            return new LiteralToken(
                line: $line,
                op1: $value,
                op2: Type::NULL->name,
            );
        }

        return new IdentifierToken(
            line: $line,
            op1: $value,
        );
    }

    private function classifySymbol(
        int $line,
        string $symbol,
    ): TokenInterface {
        if (\in_array($symbol, $this->operators, true)) {
            return new OperatorToken(
                line: $line,
                op1: $symbol,
            );
        }

        if (\in_array($symbol, $this->characterSymbols, true)) {
            return new CharacterToken(
                line: $line,
                op1: $symbol,
            );
        }

        // @codeCoverageIgnoreStart
        throw LexerException::fromUnknownSymbol(
            symbol: $symbol,
            line: $line,
        );
        // @codeCoverageIgnoreEnd
    }

    private function isStartOfNumber(
        string $char,
        ByteStreamInterface $stream,
    ): bool {
        $next = $stream->peek(2)[1] ?? '';

        if ($char === '-' && (\preg_match('/^\d$/', $next) === 1 || $next === '.')) {
            return true;
        }

        if ($char === '.' && \preg_match('/^\d$/', $next) === 1) {
            return true;
        }

        return \preg_match('/^\d$/', $char) === 1;
    }

    private function isValidInteger(string $value): bool
    {
        return \preg_match('/^-?\d+$/', $value) === 1;
    }

    private function isValidFloat(string $value): bool
    {
        return \preg_match('/^-?(?:(?:\d*\.\d+|\d+\.\d*)(?:[eE][+-]?\d+)?|\d+[eE][+-]?\d+)$/', $value) === 1;
    }

    private function isSymbolPrefix(string $prefix): bool
    {
        foreach ([...$this->operators, ...$this->characterSymbols] as $op) {
            if (\str_starts_with($op, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
