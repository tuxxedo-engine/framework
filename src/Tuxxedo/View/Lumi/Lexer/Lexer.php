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

use Tuxxedo\View\Lumi\Lexer\Expression\ExpressionLexer;
use Tuxxedo\View\Lumi\Lexer\Expression\ExpressionLexerInterface;
use Tuxxedo\View\Lumi\Lexer\Handler\BlockTokenHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\CommentTokenHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\EchoTokenHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\RawEchoTokenHandler;
use Tuxxedo\View\Lumi\Lexer\Handler\TokenHandlerInterface;
use Tuxxedo\View\Lumi\Syntax\Token\TextToken;
use Tuxxedo\View\Lumi\Syntax\Token\TokenInterface;

class Lexer implements LexerInterface
{
    /**
     * @var array<string, TokenHandlerInterface>
     */
    private readonly array $sequences;
    private readonly int $maxTokenLength;
    private readonly string $sequenceStarts;

    /**
     * @param TokenHandlerInterface[] $handlers
     *
     * @throws LexerException
     */
    final private function __construct(
        array $handlers,
        public readonly ExpressionLexerInterface $expressionLexer,
        public readonly LexerStateInterface $state,
    ) {
        $maxTokenLength = 0;
        $sequences = [];
        $sequenceStarts = '';

        foreach ($handlers as $handler) {
            $sequence = $handler->getStartingSequence();

            if (isset($sequences[$sequence])) {
                throw LexerException::fromDuplicateSequence(
                    sequence: $sequence,
                );
            }

            $sequences[$sequence] = $handler;
            $maxTokenLength = \max($maxTokenLength, \strlen($sequence));

            if ($sequence !== '' && !\str_contains($sequenceStarts, $sequence[0])) {
                $sequenceStarts .= $sequence[0];
            }
        }

        $this->maxTokenLength = $maxTokenLength;
        $this->sequences = $sequences;
        $this->sequenceStarts = $sequenceStarts;
    }

    /**
     * @return TokenHandlerInterface[]
     */
    public static function createDefaultHandlers(): array
    {
        return [
            new EchoTokenHandler(),
            new RawEchoTokenHandler(),
            new CommentTokenHandler(),
            BlockTokenHandler::createWithDefaultHandlers(),
        ];
    }

    public static function createDefaultExpressionLexer(): ExpressionLexerInterface
    {
        return new ExpressionLexer();
    }

    public static function createDefaultLexerState(): LexerStateInterface
    {
        return new LexerState();
    }

    /**
     * @param TokenHandlerInterface[] $handlers
     */
    public static function createWithDefaultHandlers(
        array $handlers = [],
        ?ExpressionLexerInterface $expressionLexer = null,
        ?LexerStateInterface $state = null,
    ): static {
        return new static(
            handlers: \array_merge(
                self::createDefaultHandlers(),
                $handlers,
            ),
            expressionLexer: $expressionLexer ?? self::createDefaultExpressionLexer(),
            state: $state ?? self::createDefaultLexerState(),
        );
    }

    /**
     * @param TokenHandlerInterface[] $handlers
     */
    public static function createWithoutDefaultHandlers(
        array $handlers = [],
        ?ExpressionLexerInterface $expressionLexer = null,
        ?LexerStateInterface $state = null,
    ): static {
        return new static(
            handlers: $handlers,
            expressionLexer: $expressionLexer ?? self::createDefaultExpressionLexer(),
            state: $state ?? self::createDefaultLexerState(),
        );
    }

    /**
     * @return TokenInterface[]|null
     */
    private function tryMatchAndTokenize(
        ByteStreamInterface $stream,
    ): ?array {
        for ($i = 1; $i <= $this->maxTokenLength && !$stream->eof(); $i++) {
            $buffer = $stream->peek($i);
            $line = $stream->line;

            if (!\array_key_exists($buffer, $this->sequences)) {
                continue;
            } elseif (self::countPrecedingBackslashes($stream) % 2 === 1) {
                $stream->consumeSequence($buffer);

                return [
                    new TextToken(
                        line: $line,
                        op1: $buffer,
                    ),
                ];
            }

            $handler = $this->sequences[$buffer];
            $startSequence = $handler->getStartingSequence();
            $endSequence = $handler->getEndingSequence();

            $stream->consumeSequence($startSequence);

            $content = '';
            $startLine = $line;

            while (!$stream->eof()) {
                $offset = $stream->findSequenceOutsideQuotes($endSequence);

                if ($offset !== null) {
                    $content .= $stream->peek($offset);

                    $stream->consumeSequence($content);
                    $stream->consumeSequence($endSequence);

                    $captureBefore = $this->state->capture;

                    $tokens =  $handler->tokenize(
                        startingLine: $startLine,
                        buffer: $content,
                        expressionLexer: $this->expressionLexer,
                        state: $this->state,
                    );

                    if (
                        \sizeof($tokens) === 0 &&
                        $captureBefore !== null &&
                        $this->state->capture === $captureBefore &&
                        $captureBefore->endSequence !== $endSequence
                    ) {
                        $this->state->appendCapture($startSequence . $content . $endSequence);

                        return null;
                    }

                    return $tokens;
                }

                $content .= $stream->consume();
            }

            if ($this->state->capture !== null) {
                $this->state->appendCapture($startSequence . $content);

                return null;
            }

            throw LexerException::fromUnclosedTag(
                sequence: $startSequence,
                line: $startLine,
            );
        }

        return null;
    }

    private static function countPrecedingBackslashes(
        ByteStreamInterface $stream,
    ): int {
        $count = 0;

        for ($position = $stream->position - 1; $position >= 0; $position--) {
            if ($stream->input[$position] !== '\\') {
                break;
            }

            $count++;
        }

        return $count;
    }

    private function consumeTextUntilNextToken(
        ByteStreamInterface $stream,
    ): ?TokenInterface {
        $buffer = '';
        $line = $stream->line;

        while (!$stream->eof()) {
            $skip = \strcspn($stream->input, $this->sequenceStarts, $stream->position);

            if ($skip > 0) {
                $chunk = $stream->peek($skip);

                $stream->consumeSequence($chunk);

                $buffer .= $chunk;

                continue;
            }

            for ($i = 1; $i <= $this->maxTokenLength && !$stream->eof(); $i++) {
                $peek = $stream->peek($i);

                if (isset($this->sequences[$peek])) {
                    if ($this->state->capture !== null) {
                        if ($this->state->capture->endSequence === $peek) {
                            $this->state->appendCapture($buffer);

                            return null;
                        }

                        continue;
                    }

                    $backslashes = \strlen($buffer) - \strlen(\rtrim($buffer, '\\'));

                    return new TextToken(
                        line: $line,
                        op1: \substr($buffer, 0, \strlen($buffer) - $backslashes) . \str_repeat('\\', \intdiv($backslashes, 2)),
                    );
                }
            }

            $buffer .= $stream->consume();
        }

        return new TextToken(
            line: $line,
            op1: $buffer,
        );
    }

    /**
     * @throws LexerException
     */
    private function tokenize(
        ByteStreamInterface $stream,
    ): TokenStreamInterface {
        $tokens = [];

        $this->state->reset();

        while (!$stream->eof()) {
            $matchedTokens = $this->tryMatchAndTokenize($stream);

            if ($matchedTokens !== null) {
                $tokens = \array_merge(
                    $tokens,
                    $matchedTokens,
                );
            } else {
                $token = $this->consumeTextUntilNextToken($stream);

                if ($token !== null) {
                    $tokens[] = $token;
                }
            }
        }

        $capture = $this->state->capture;

        if ($capture !== null) {
            throw LexerException::fromUnterminatedCapture(
                directive: $capture->directive,
                endDirective: $capture->endDirective,
                line: $capture->line,
            );
        }

        return new TokenStream(
            tokens: $this->mergeAdjacentTextTokens($tokens),
        );
    }

    /**
     * @param TokenInterface[] $tokens
     * @return TokenInterface[]
     */
    private function mergeAdjacentTextTokens(array $tokens): array
    {
        $merged = [];
        $buffer = null;

        foreach ($tokens as $token) {
            if ($token instanceof TextToken) {
                if ($buffer === null) {
                    $buffer = $token;

                    continue;
                }

                if ($buffer->op2 !== $token->op2) {
                    $merged[] = $buffer;
                    $buffer = $token;

                    continue;
                }

                $buffer = new TextToken(
                    line: $buffer->line,
                    op1: $buffer->op1 . $token->op1,
                    op2: $buffer->op2,
                );

                continue;
            }

            if ($buffer !== null) {
                $merged[] = $buffer;
                $buffer = null;
            }

            $merged[] = $token;
        }

        if ($buffer !== null) {
            $merged[] = $buffer;
        }

        return $merged;
    }


    public function tokenizeByString(
        string $sourceCode,
    ): TokenStreamInterface {
        return $this->tokenize(
            stream: ByteStream::createFromString($sourceCode),
        );
    }

    public function tokenizeByFile(
        string $sourceFile,
    ): TokenStreamInterface {
        return $this->tokenize(
            stream: ByteStream::createFromFile($sourceFile),
        );
    }
}
