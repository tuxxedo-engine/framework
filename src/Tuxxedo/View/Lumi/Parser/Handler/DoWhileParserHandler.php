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
use Tuxxedo\View\Lumi\Syntax\Node\DoWhileNode;
use Tuxxedo\View\Lumi\Syntax\Node\NodeInterface;
use Tuxxedo\View\Lumi\Syntax\Token\DoToken;
use Tuxxedo\View\Lumi\Syntax\Token\WhileToken;

class DoWhileParserHandler extends AbstractWhileParserHandler
{
    public private(set) string $tokenClassName = DoToken::class;

    /**
     * @return NodeInterface[]
     */
    public function parse(
        ParserInterface $parser,
        TokenStreamInterface $stream,
    ): array {
        $opener = $stream->expect(DoToken::class);

        $endPosition = $this->findLoopEndPosition(
            stream: $stream,
            opener: $opener,
        );

        $body = [];

        while ($stream->position < $endPosition) {
            $body[] = $stream->current();

            $stream->consume();
        }

        $stream->expect(WhileToken::class);

        $parser->state->enterLoop();

        try {
            $body = $parser->parse(
                stream: new TokenStream(
                    tokens: $body,
                ),
            )->nodes;
        } finally {
            $parser->state->leaveLoop();
        }

        return [
            new DoWhileNode(
                operand: $this->collectCondition(
                    parser: $parser,
                    stream: $stream,
                ),
                body: $body,
            ),
        ];
    }
}
