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

namespace Tuxxedo\View\Lumi\Lexer\Handler;

use Tuxxedo\View\Lumi\Lexer\Expression\ExpressionLexerInterface;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\AlwaysExpressiveInterface;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\AlwaysStandaloneInterface;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\BlockBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\BlockHandlerInterface;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\BlockHandlerState;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\BreakBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\ContinueBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\DeclareBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\DoBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\ElseBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\ElseIfBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\EndBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\EndForBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\EndForEachBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\EndIfBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\EndLumiBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\EndRawBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\EndWhileBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\ExpressionSeparatorOptionalInterface;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\ForBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\ForEachBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\IfBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\IncludeBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\LayoutBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\LetBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\LumiBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\RawBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\SetBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\WhileBlockHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\Block\YieldBlockHandler;
use Tuxxedo\View\Lumi\Lexer\LexerException;
use Tuxxedo\View\Lumi\Lexer\LexerStateInterface;

class BlockTokenHandler implements TokenHandlerInterface
{
    private const int SUGGESTION_MAX_DISTANCE = 2;

    /**
     * @var array<string, BlockHandlerInterface>
     */
    private readonly array $handlers;

    /**
     * @param BlockHandlerInterface[] $handlers
     */
    final private function __construct(
        array $handlers,
    ) {
        $blockHandlers = [];

        foreach ($handlers as $handler) {
            $blockHandlers[$handler->directive] = $handler;
        }

        $this->handlers = $blockHandlers;
    }

    /**
     * @return BlockHandlerInterface[]
     */
    public static function createDefaultHandlers(): array
    {
        return [
            new BlockBlockHandler(),
            new BreakBlockHandler(),
            new ContinueBlockHandler(),
            new DeclareBlockHandler(),
            new DoBlockHandler(),
            new ElseBlockHandler(),
            new ElseIfBlockHandler(),
            new EndBlockHandler(),
            new EndForBlockHandler(),
            new EndForEachBlockHandler(),
            new EndIfBlockHandler(),
            new EndLumiBlockHandler(),
            new EndRawBlockHandler(),
            new EndWhileBlockHandler(),
            new ForBlockHandler(),
            new ForEachBlockHandler(),
            new IfBlockHandler(),
            new IncludeBlockHandler(),
            new LayoutBlockHandler(),
            new LetBlockHandler(),
            new LumiBlockHandler(),
            new RawBlockHandler(),
            new SetBlockHandler(),
            new WhileBlockHandler(),
            new YieldBlockHandler(),
        ];
    }

    /**
     * @param BlockHandlerInterface[] $handlers
     */
    public static function createWithDefaultHandlers(
        array $handlers = [],
    ): static {
        return new static(
            handlers: \array_merge(
                self::createDefaultHandlers(),
                $handlers,
            ),
        );
    }

    /**
     * @param BlockHandlerInterface[] $handlers
     */
    public static function createWithoutDefaultHandlers(
        array $handlers = [],
    ): static {
        return new static(
            handlers: $handlers,
        );
    }

    public function getStartingSequence(): string
    {
        return '{%';
    }

    public function getEndingSequence(): string
    {
        return '%}';
    }

    public function tokenize(
        int $startingLine,
        string $buffer,
        ExpressionLexerInterface $expressionLexer,
        LexerStateInterface $state,
    ): array {
        $buffer = \mb_trim($buffer);

        if (\preg_match('/^([a-z_][a-z0-9_]*)((?:[\s(].*)?)$/i', $buffer, $matches) !== 1) {
            if ($state->capture !== null) {
                return [];
            }

            throw LexerException::fromUnexpectedSequenceFound(
                sequence: $buffer,
                line: $startingLine,
            );
        }

        $directive = \mb_strtolower($matches[1]);

        if (
            $state->capture !== null &&
            $directive !== $state->capture->endDirective
        ) {
            return [];
        }

        $rest = \mb_ltrim($matches[2]);

        if ($rest !== '') {
            $expr = $rest;
        }

        if (!\array_key_exists($directive, $this->handlers)) {
            throw LexerException::fromUnknownTag(
                directive: $matches[1],
                line: $startingLine,
                suggestion: $this->suggestTag($directive),
            );
        }

        $handler = $this->handlers[$directive];

        if (isset($expr) && $handler instanceof AlwaysStandaloneInterface) {
            throw LexerException::fromTagTakesNoExpression(
                directive: $directive,
                line: $startingLine,
            );
        }

        if (!isset($expr) && $handler instanceof AlwaysExpressiveInterface) {
            throw LexerException::fromTagRequiresExpression(
                directive: $directive,
                line: $startingLine,
            );
        }

        if (
            isset($expr) &&
            \mb_substr($matches[2], 0, 1) === '(' &&
            !$handler instanceof ExpressionSeparatorOptionalInterface
        ) {
            throw LexerException::fromTagRequiresSpaceBeforeExpression(
                directive: $directive,
                line: $startingLine,
            );
        }

        return $handler->lex(
            startingLine: $startingLine,
            expression: $expr ?? '',
            expressionLexer: $expressionLexer,
            state: $state,
            blockState: isset($expr)
                ? BlockHandlerState::EXPRESSIVE
                : BlockHandlerState::STANDALONE,
        );
    }

    private function suggestTag(
        string $directive,
    ): ?string {
        $suggestion = null;
        $bestDistance = self::SUGGESTION_MAX_DISTANCE + 1;

        foreach (\array_keys($this->handlers) as $candidate) {
            $distance = \levenshtein($directive, $candidate);

            if ($distance < $bestDistance) {
                $suggestion = $candidate;
                $bestDistance = $distance;
            }
        }

        return $suggestion;
    }
}
