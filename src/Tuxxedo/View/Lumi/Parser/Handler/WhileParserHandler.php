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
use Tuxxedo\View\Lumi\Parser\ParserInterface;
use Tuxxedo\View\Lumi\Syntax\Node\NodeInterface;
use Tuxxedo\View\Lumi\Syntax\Node\WhileNode;
use Tuxxedo\View\Lumi\Syntax\Token\EndWhileToken;
use Tuxxedo\View\Lumi\Syntax\Token\WhileToken;

class WhileParserHandler extends AbstractWhileParserHandler
{
    public private(set) string $tokenClassName = WhileToken::class;

    /**
     * @return NodeInterface[]
     */
    public function parse(
        ParserInterface $parser,
        TokenStreamInterface $stream,
    ): array {
        $opener = $stream->expect(WhileToken::class);

        $condition = $this->collectCondition(
            parser: $parser,
            stream: $stream,
        );

        $endPosition = $this->findLoopEndPosition(
            stream: $stream,
            opener: $opener,
        );

        $bodyTokens = [];

        while ($stream->position < $endPosition) {
            $bodyTokens[] = $stream->current();

            $stream->consume();
        }

        $parser->state->enterLoop();

        try {
            $body = $parser->parse(
                stream: new TokenStream(
                    tokens: $bodyTokens,
                ),
            )->nodes;
        } finally {
            $parser->state->leaveLoop();
        }

        $stream->expect(EndWhileToken::class);

        return [
            new WhileNode(
                operand: $condition,
                body: $body,
            ),
        ];
    }
}
