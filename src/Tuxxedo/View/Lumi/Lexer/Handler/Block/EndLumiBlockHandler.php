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
use Tuxxedo\View\Lumi\Lexer\LexerStateInterface;
use Tuxxedo\View\Lumi\Syntax\Token\LumiToken;

class EndLumiBlockHandler implements BlockHandlerInterface, AlwaysStandaloneInterface
{
    public private(set) string $directive = 'endlumi';

    public function lex(
        int $startingLine,
        string $expression,
        ExpressionLexerInterface $expressionLexer,
        LexerStateInterface $state,
        BlockHandlerState $blockState,
    ): array {
        $theme = $state->capture?->context['theme'] ?? '';
        $sourceCode = $state->endCapture(
            directive: $this->directive,
            line: $startingLine,
        );

        return [
            new LumiToken(
                line: $startingLine,
                op1: $theme,
                op2: $sourceCode,
            ),
        ];
    }
}
