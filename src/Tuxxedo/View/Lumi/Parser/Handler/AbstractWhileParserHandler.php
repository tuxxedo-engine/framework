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

namespace Tuxxedo\View\Lumi\Parser\Handler;

use Tuxxedo\View\Lumi\Lexer\TokenStream;
use Tuxxedo\View\Lumi\Lexer\TokenStreamInterface;
use Tuxxedo\View\Lumi\Parser\ParserException;
use Tuxxedo\View\Lumi\Parser\ParserInterface;
use Tuxxedo\View\Lumi\Syntax\Node\ExpressionNodeInterface;
use Tuxxedo\View\Lumi\Syntax\Token\DoToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndWhileToken;
use Tuxxedo\View\Lumi\Syntax\Token\WhileToken;

abstract class AbstractWhileParserHandler implements ParserHandlerInterface
{
    /**
     * @var array<int, int>
     */
    private array $whilesFrom = [];

    /**
     * @var array<int, int>
     */
    private array $endWhilesFrom = [];

    private ?ParserException $deadEnd = null;

    /**
     * @throws ParserException
     */
    protected function collectCondition(
        ParserInterface $parser,
        TokenStreamInterface $stream,
    ): ExpressionNodeInterface {
        if ($stream->currentIs(EndToken::class)) {
            throw ParserException::fromEmptyExpression(
                line: $stream->current()->line,
            );
        }

        $tokens = [];

        do {
            $tokens[] = $stream->current();

            $stream->consume();
        } while (!$stream->currentIs(EndToken::class));

        $stream->expect(EndToken::class);

        return $parser->expressionParser->parse(
            stream: new TokenStream(
                tokens: $tokens,
            ),
            startingLine: $stream->tokens[$stream->position - 1]->line,
        );
    }

    /**
     * @throws ParserException
     */
    protected function findLoopEndPosition(
        TokenStreamInterface $stream,
        DoToken|WhileToken $opener,
    ): int {
        $whiles = 0;
        $endWhiles = 0;
        $total = \sizeof($stream->tokens);

        $this->whilesFrom = [
            $total => 0,
        ];

        $this->endWhilesFrom = [
            $total => 0,
        ];

        for ($position = $total - 1; $position >= 0; $position--) {
            $token = $stream->tokens[$position];

            if ($token instanceof WhileToken) {
                $whiles++;
            } elseif ($token instanceof EndWhileToken) {
                $endWhiles++;
            }

            $this->whilesFrom[$position] = $whiles;
            $this->endWhilesFrom[$position] = $endWhiles;
        }

        $this->deadEnd = null;

        $closedAt = $this->searchLoopEnd(
            stream: $stream,
            position: $stream->position,
            open: [
                [
                    $opener::class,
                    $opener->line,
                ],
            ],
            closedAt: null,
        );

        return $closedAt ?? throw $this->deadEnd ?? ParserException::fromUnterminatedWhile(line: $opener->line);
    }

    /**
     * @param list<array{0: class-string<DoToken|WhileToken>, 1: int}> $open
     */
    private function searchLoopEnd(
        TokenStreamInterface $stream,
        int $position,
        array $open,
        ?int $closedAt,
    ): ?int {
        $total = \sizeof($stream->tokens);

        for (; $position < $total; $position++) {
            if (!$this->canStillClose($open, $position)) {
                return null;
            }

            $token = $stream->tokens[$position];

            if ($token instanceof DoToken) {
                $open[] = [
                    DoToken::class,
                    $token->line,
                ];

                continue;
            }

            if ($token instanceof EndWhileToken) {
                $top = \array_pop($open);

                if ($top === null) {
                    $this->deadEnd ??= ParserException::fromUnmatchedClosingTag(
                        tag: $token::syntax(),
                        opener: WhileToken::syntax(),
                        line: $token->line,
                    );

                    return null;
                }

                if ($top[0] !== WhileToken::class) {
                    $this->deadEnd ??= ParserException::fromUnterminatedDoWhile(
                        line: $top[1],
                    );

                    return null;
                }

                if ($open === []) {
                    $closedAt ??= $position;
                }

                continue;
            }

            if ($token instanceof WhileToken) {
                $asHeader = [
                    ...$open,
                    [
                        WhileToken::class,
                        $token->line,
                    ],
                ];

                $headerEnd = self::countOpen($asHeader, WhileToken::class) <= $this->endWhilesFrom[$position + 1]
                    ? $this->searchLoopEnd(
                        stream: $stream,
                        position: $position + 1,
                        open: $asHeader,
                        closedAt: $closedAt,
                    )
                    : null;

                if ($headerEnd !== null) {
                    return $headerEnd;
                }

                $outermostWhile = self::firstOpenLine($open, WhileToken::class);
                $top = \array_pop($open);

                if ($top === null || $top[0] !== DoToken::class) {
                    $this->deadEnd ??= ParserException::fromUnterminatedWhile(
                        line: $outermostWhile ?? $token->line,
                    );

                    return null;
                }

                if ($open === []) {
                    $closedAt ??= $position;
                }
            }
        }

        if (!$this->canStillClose($open, $total)) {
            return null;
        }

        return $closedAt;
    }

    /**
     * @param list<array{0: class-string<DoToken|WhileToken>, 1: int}> $open
     */
    private function canStillClose(
        array $open,
        int $position,
    ): bool {
        $outermostDo = self::firstOpenLine($open, DoToken::class);

        if ($outermostDo !== null && self::countOpen($open, DoToken::class) > $this->whilesFrom[$position]) {
            $this->deadEnd ??= ParserException::fromUnterminatedDoWhile(
                line: $outermostDo,
            );

            return false;
        }

        $outermostWhile = self::firstOpenLine($open, WhileToken::class);

        if ($outermostWhile !== null && self::countOpen($open, WhileToken::class) > $this->endWhilesFrom[$position]) {
            $this->deadEnd ??= ParserException::fromUnterminatedWhile(
                line: $outermostWhile,
            );

            return false;
        }

        return true;
    }

    /**
     * @param list<array{0: class-string<DoToken|WhileToken>, 1: int}> $open
     * @param class-string<DoToken|WhileToken> $class
     */
    private static function countOpen(
        array $open,
        string $class,
    ): int {
        $count = 0;

        foreach ($open as [$openClass]) {
            if ($openClass === $class) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param list<array{0: class-string<DoToken|WhileToken>, 1: int}> $open
     * @param class-string<DoToken|WhileToken> $class
     */
    private static function firstOpenLine(
        array $open,
        string $class,
    ): ?int {
        foreach ($open as [$openClass, $line]) {
            if ($openClass === $class) {
                return $line;
            }
        }

        return null;
    }
}
