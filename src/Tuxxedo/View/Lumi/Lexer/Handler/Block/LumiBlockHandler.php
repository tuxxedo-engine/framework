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

namespace Tuxxedo\View\Lumi\Lexer\Handler\Block;

use Tuxxedo\View\Lumi\Lexer\Expression\ExpressionLexerInterface;
use Tuxxedo\View\Lumi\Lexer\LexerException;
use Tuxxedo\View\Lumi\Lexer\LexerStateInterface;
use Tuxxedo\View\Lumi\Lexer\TextCapture;

class LumiBlockHandler implements BlockHandlerInterface, AlwaysExpressiveInterface
{
    private const string END_DIRECTIVE_NAME = 'endlumi';

    public private(set) string $directive = 'lumi';

    public function lex(
        int $startingLine,
        string $expression,
        ExpressionLexerInterface $expressionLexer,
        LexerStateInterface $state,
        BlockHandlerState $blockState,
    ): array {
        if (\preg_match('/^[A-Za-z]+$/u', $expression) !== 1) {
            throw LexerException::fromInvalidLumiTheme(
                line: $startingLine,
                theme: $expression,
            );
        }

        $state->beginCapture(
            new TextCapture(
                directive: $this->directive,
                endDirective: self::END_DIRECTIVE_NAME,
                endSequence: '{%',
                line: $startingLine,
                context: [
                    'theme' => $expression,
                ],
            ),
        );

        return [];
    }
}
