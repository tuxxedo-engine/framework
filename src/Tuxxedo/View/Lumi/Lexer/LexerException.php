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

use Tuxxedo\View\Lumi\LumiException;

class LexerException extends LumiException
{
    public static function fromDuplicateSequence(
        string $sequence,
    ): self {
        return new self(
            message: \sprintf(
                'Duplicate sequence "%s" encountered in lexer configuration',
                $sequence,
            ),
        );
    }

    public static function fromFileNotFound(
        string $filename,
    ): self {
        return new self(
            message: \sprintf(
                'Template file "%s" could not be found',
                $filename,
            ),
        );
    }

    public static function fromUnexpectedSequenceFound(
        string $sequence,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: unexpected sequence "%s" found in input stream',
                self::formatLocation($line),
                $sequence,
            ),
        );
    }

    public static function fromInvalidForSyntax(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: invalid for-loop syntax: expected {%% for value[, key] in iterator %%}',
                self::formatLocation($line),
            ),
        );
    }

    public static function fromInvalidForeachSyntax(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: invalid foreach-loop syntax: expected {%% foreach iterator as [key =>] value %%}',
                self::formatLocation($line),
            ),
        );
    }

    public static function fromInvalidLoopDepth(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: loop depth must be a positive integer',
                self::formatLocation($line),
            ),
        );
    }

    public static function fromEmptyExpression(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: expressions cannot be empty',
                self::formatLocation($line),
            ),
        );
    }

    public static function fromInvalidQuotedString(
        string $quoteChar,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: unterminated string literal, expected closing %s character',
                self::formatLocation($line),
                $quoteChar,
            ),
        );
    }

    public static function fromInvalidNumber(
        string $value,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: invalid numeric value %s cannot be represented as a number',
                self::formatLocation($line),
                self::formatQuoted($value),
            ),
        );
    }

    public static function fromUnknownSymbol(
        string $symbol,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: unknown symbol "%s"',
                self::formatLocation($line),
                $symbol,
            ),
        );
    }

    public static function fromCurlyBraceInExpression(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: unexpected "{" in an expression; arrays use brackets, did you mean [key: value]?',
                self::formatLocation($line),
            ),
        );
    }

    public static function fromTokenStreamEof(): self
    {
        return new self(
            message: 'Internal error: token stream ended unexpectedly',
        );
    }

    public static function fromUnexpectedToken(
        string $tokenName,
        string $expectedTokenName,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s',
                self::formatLocation($line),
                self::formatExpectedGot(
                    expected: self::formatShortClass($expectedTokenName),
                    got: self::formatShortClass($tokenName),
                ),
            ),
        );
    }

    public static function fromMalformedToken(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Internal error%s: token is malformed',
                self::formatLocation($line),
            ),
        );
    }

    public static function fromUnexpectedTokenOp(
        string $operand,
        string $actualOperand,
        string $expectedOperand,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: unexpected token operand for %s, %s',
                self::formatLocation($line),
                $operand,
                self::formatExpectedGot(
                    expected: $expectedOperand,
                    got: $actualOperand,
                ),
            ),
        );
    }

    public static function fromInvalidDeclare(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: invalid declare syntax: declare statements must have an assignment',
                self::formatLocation($line),
            ),
        );
    }

    public static function fromInvalidDeclareLiteral(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: invalid declare syntax: right operand must be a literal value',
                self::formatLocation($line),
            ),
        );
    }

    public static function fromInvalidBlockName(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: invalid block name, must be a string',
                self::formatLocation($line),
            ),
        );
    }

    public static function fromInvalidLayoutName(
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: invalid layout file, expected a literal string',
                self::formatLocation($line),
            ),
        );
    }

    public static function fromInvalidLumiTheme(
        int $line,
        string $theme,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: invalid highlight theme "%s"',
                self::formatLocation($line),
                $theme,
            ),
        );
    }

    public static function fromUnterminatedCapture(
        string $directive,
        string $endDirective,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s has no matching %s',
                self::formatLocation($line),
                self::formatQuoted($directive),
                self::formatQuoted($endDirective),
            ),
        );
    }

    public static function fromUnexpectedEndCapture(
        string $directive,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s has no matching opening tag',
                self::formatLocation($line),
                self::formatQuoted($directive),
            ),
        );
    }

    public static function fromCaptureAlreadyOpen(
        string $directive,
        int $line,
        string $openDirective,
        int $openLine,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s cannot start inside %s opened on line %d',
                self::formatLocation($line),
                self::formatQuoted($directive),
                self::formatQuoted($openDirective),
                $openLine,
            ),
        );
    }

    public static function fromUnknownTag(
        string $directive,
        int $line,
        ?string $suggestion = null,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: unknown tag %s%s',
                self::formatLocation($line),
                self::formatQuoted($directive),
                $suggestion !== null
                    ? \sprintf(
                        ', did you mean %s?',
                        self::formatQuoted($suggestion),
                    )
                    : '',
            ),
        );
    }

    public static function fromUnclosedTag(
        string $sequence,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s is not closed, write %s for a literal %s',
                self::formatLocation($line),
                self::formatQuoted($sequence),
                self::formatQuoted('\\' . $sequence),
                self::formatQuoted($sequence),
            ),
        );
    }

    public static function fromTagTakesNoExpression(
        string $directive,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s does not take an expression',
                self::formatLocation($line),
                self::formatQuoted($directive),
            ),
        );
    }

    public static function fromTagRequiresExpression(
        string $directive,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s requires an expression',
                self::formatLocation($line),
                self::formatQuoted($directive),
            ),
        );
    }

    public static function fromTagRequiresSpaceBeforeExpression(
        string $directive,
        int $line,
    ): self {
        return new self(
            message: \sprintf(
                'Syntax error%s: %s requires a space before its expression',
                self::formatLocation($line),
                self::formatQuoted($directive),
            ),
        );
    }
}
