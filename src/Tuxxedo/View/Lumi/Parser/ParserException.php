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

namespace Tuxxedo\View\Lumi\Parser;

use Tuxxedo\View\Lumi\LumiException;
use Tuxxedo\View\Lumi\Syntax\Operator\UnarySymbol;

class ParserException extends LumiException
{
    public static function fromUnexpectedToken(
        string $tokenName,
        int $line,
    ): self {
        // @todo Maybe some tokens can print their value alongside the token name for better debugging
        return new self(
            message: \sprintf(
                'Syntax error%s: unexpected token %s',
                self::formatLocation($line),
                self::formatQuoted(self::formatShortClass($tokenName)),
            ),
        );
    }

    /**
     * @param string[] $expectedTokenNames
     */
    public static function fromUnexpectedTokenWithExpectsOneOf(
        string $tokenName,
        array $expectedTokenNames,
        int $line,
    ): self {
        // @todo Maybe some tokens can print their value alongside the token name for better debugging
        return new self(
            message: \sprintf(
                'Syntax error%s: unexpected token %s, expected one of %s',
                self::formatLocation($line),
                self::formatQuoted(self::formatShortClass($tokenName)),
                self::formatOneOf(
                    \array_map(
                        static fn (string $name): string => self::formatShortClass($name),
                        $expectedTokenNames,
                    ),
                ),
            ),
        );
    }

    public static function fromUnterminatedBlock(
        int $line,
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: block %s has no matching %s',
                self::formatLocation($line),
                self::formatQuoted($name),
                self::formatQuoted('endblock'),
            ),
        );
    }

    public static function fromUnterminatedIf(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s has no matching %s',
                self::formatLocation($line),
                self::formatQuoted('if'),
                self::formatQuoted('endif'),
            ),
        );
    }

    public static function fromElseIfAfterElse(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s after %s',
                self::formatLocation($line),
                self::formatQuoted('elseif'),
                self::formatQuoted('else'),
            ),
        );
    }

    public static function fromDuplicateElse(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s has more than one %s',
                self::formatLocation($line),
                self::formatQuoted('if'),
                self::formatQuoted('else'),
            ),
        );
    }

    public static function fromUnterminatedDoWhile(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s has no matching %s',
                self::formatLocation($line),
                self::formatQuoted('do'),
                self::formatQuoted('while'),
            ),
        );
    }

    public static function fromUnterminatedWhile(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s has no matching %s',
                self::formatLocation($line),
                self::formatQuoted('while'),
                self::formatQuoted('endwhile'),
            ),
        );
    }

    public static function fromNodeStreamEof(): self
    {
        return new self(
            message: 'Node stream ended unexpectedly',
        );
    }

    public static function fromUnexpectedLoopExit(): self
    {
        return new self(
            message: 'Cannot exit loop: no active loop context found',
        );
    }

    public static function fromUnexpectedNestingExit(): self
    {
        return new self(
            message: 'Cannot exit nesting level: no active nesting level found',
        );
    }

    public static function fromEmptyExpression(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Expressions cannot be empty on line %d',
                $line,
            ),
        );
    }

    public static function fromUnexpectedContinueOutsideLoop(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Continue cannot be used outside of loops on line %d',
                $line,
            ),
        );
    }

    public static function fromUnexpectedContinueOutOfBounds(
        int $level,
        int $maxLevel,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot continue %d, current loop depth is %d on line %d',
                $level,
                $maxLevel,
                $line,
            ),
        );
    }

    public static function fromUnexpectedBreakOutsideLoop(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Break cannot be used outside of loops on line %d',
                $line,
            ),
        );
    }

    public static function fromUnexpectedBreakOutOfBounds(
        int $level,
        int $maxLevel,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Cannot break %d, current loop depth is %d on line %d',
                $level,
                $maxLevel,
                $line,
            ),
        );
    }

    public static function fromExpressionNotIterable(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'For or foreach iterator expression must be iterable on line %d',
                $line,
            ),
        );
    }

    public static function fromLayoutModeMustOnlyHaveOneLayout(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'There must only be one layout rule per file on line %d',
                $line,
            ),
        );
    }

    public static function fromLayoutModeMustNotHaveRootElements(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'A file with a layout rule must only contain blocks and whitespace at root level on line %d',
                $line,
            ),
        );
    }

    public static function fromLayoutModeMustBeRoot(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'The layout rule must be in the root scope on line %d',
                $line,
            ),
        );
    }

    public static function fromBlockTokensCannotBeNested(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Blocks must not contain inner blocks on line %d',
                $line,
            ),
        );
    }

    public static function fromDeclareTokensCannotBeNested(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Declare statements must be at the top level on line %d',
                $line,
            ),
        );
    }

    public static function fromInvalidUnaryMutation(
        UnarySymbol $operator,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid unary expression for "%s" encountered on line %d',
                $operator->symbol(),
                $line,
            ),
        );
    }

    public static function fromInvalidIncludeSyntax(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid syntax for include statement on line %d',
                $line,
            ),
        );
    }

    public static function fromIncludeArgumentCount(
        int $argc,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Include statements must have at least 1 argument and at most 2 arguments, %d arguments given on line %d',
                $argc,
                $line,
            ),
        );
    }

    public static function fromIncludeBracesRequired(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Include statements with multiple arguments must be wrapped in parentheses on line %d',
                $line,
            ),
        );
    }

    public static function fromIncludeScopeMustBeAnArray(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Include scope must be an array on line %d',
                $line,
            ),
        );
    }

    public static function fromIncludeNamedArgumentsRequireBraces(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Include statements with named arguments must be wrapped in parentheses on line %d',
                $line,
            ),
        );
    }

    public static function fromIncludeUnknownArgument(
        string $name,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Unknown include argument "%s" on line %d, expected "file" or "scope"',
                $name,
                $line,
            ),
        );
    }

    public static function fromIncludeDuplicateArgument(
        string $name,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Include argument "%s" is passed more than once on line %d',
                $name,
                $line,
            ),
        );
    }

    public static function fromIncludeMissingFile(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Include statements must have a file argument on line %d',
                $line,
            ),
        );
    }

    public static function fromDuplicateNamedArgument(
        string $name,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: named argument "%s" is passed more than once',
                self::formatLocation($line),
                $name,
            ),
        );
    }

    public static function fromPositionalArgumentAfterNamedArgument(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: positional arguments cannot follow named arguments',
                self::formatLocation($line),
            ),
        );
    }
}
