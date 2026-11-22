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
use Tuxxedo\View\Lumi\Syntax\Node\BlockNode;
use Tuxxedo\View\Lumi\Syntax\Node\NodeInterface;
use Tuxxedo\View\Lumi\Syntax\Token\BlockToken;
use Tuxxedo\View\Lumi\Syntax\Token\EndBlockToken;

class BlockParserHandler implements ParserHandlerInterface
{
    /**
     * @var class-string<BlockToken>
     */
    public private(set) string $tokenClassName = BlockToken::class;

    /**
     * @return NodeInterface[]
     */
    public function parse(
        ParserInterface $parser,
        TokenStreamInterface $stream,
    ): array {
        $body = [];
        $closed = false;
        $block = $stream->expect($this->tokenClassName);

        while (!$stream->eof()) {
            $token = $stream->consume();

            if ($token instanceof BlockToken) {
                throw ParserException::fromBlockTokensCannotBeNested(
                    line: $token->line,
                );
            } elseif ($token instanceof EndBlockToken) {
                $closed = true;

                break;
            }

            $body[] = $token;
        }

        if (!$closed) {
            throw ParserException::fromUnterminatedBlock(
                line: $block->line,
                name: $block->op1,
            );
        }

        return [
            new BlockNode(
                name: $block->op1,
                body: $parser->parse(
                    stream: new TokenStream(
                        tokens: $body,
                    ),
                )->nodes,
            ),
        ];
    }
}
