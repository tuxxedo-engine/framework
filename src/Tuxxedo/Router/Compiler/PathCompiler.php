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

namespace Tuxxedo\Router\Compiler;

use Tuxxedo\Router\ArgumentKind;
use Tuxxedo\Router\ArgumentNode;
use Tuxxedo\Router\Pattern\TypePatternRegistryInterface;
use Tuxxedo\Router\PrefixInterface;

class PathCompiler implements PathCompilerInterface
{
    public const string ARGUMENT_REGEX = '/(\/?)\{(\??)([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+)|<([^>]+)>)?}/';

    public function __construct(
        private readonly TypePatternRegistryInterface $patterns,
    ) {
    }

    public function compile(
        string $path,
        ?PrefixInterface $prefix = null,
        array $enumArguments = [],
    ): CompiledPathInterface {
        $prefixedArguments = [];

        if ($prefix !== null) {
            $prefixMatchCount = \preg_match_all(
                self::ARGUMENT_REGEX,
                $prefix->path,
                $prefixMatches,
                \PREG_SET_ORDER,
            );

            if ($prefixMatchCount !== false && $prefixMatchCount > 0) {
                foreach ($prefixMatches as $prefixMatch) {
                    $prefixedArguments[] = $prefixMatch[3];
                }
            }
        }

        $nodes = [];
        $parts = [];
        $offset = 0;

        \preg_match_all(
            self::ARGUMENT_REGEX,
            $path,
            $matches,
            \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE,
        );

        foreach ($matches as $match) {
            $node = self::createArgumentNode(
                match: $match,
                prefixedArguments: $prefixedArguments,
            );

            $nodes[] = $node;
            $parts[] = \preg_quote(
                str: \substr(
                    $path,
                    $offset,
                    $match[0][1] - $offset,
                ),
                delimiter: '#',
            );

            $parts[] = $this->createArgumentSegment(
                node: $node,
                slash: $match[1][0],
                enumArguments: $enumArguments,
            );

            $offset = $match[0][1] + \strlen($match[0][0]);
        }

        $parts[] = \preg_quote(
            str: \substr(
                $path,
                $offset,
            ),
            delimiter: '#',
        );

        return new CompiledPath(
            regexPath: '#^' . \join('', $parts) . '$#D',
            argumentNodes: $nodes,
        );
    }

    /**
     * @param array<int, array{string, int}> $match
     * @param list<string> $prefixedArguments
     */
    private static function createArgumentNode(
        array $match,
        array $prefixedArguments,
    ): ArgumentNode {
        $regexConstraint = $match[4][0] ?? '';
        $typeConstraint = $match[5][0] ?? '';
        $kind = ArgumentKind::TYPED_IMPLICIT;
        $constraint = null;

        if ($typeConstraint !== '') {
            $kind = ArgumentKind::TYPED_EXPLICIT;
            $constraint = $typeConstraint;
        } elseif ($regexConstraint !== '') {
            $kind = ArgumentKind::REGEX;
            $constraint = $regexConstraint;
        }

        return new ArgumentNode(
            name: $match[3][0],
            kind: $kind,
            constraint: $constraint,
            optional: $match[2][0] === '?',
            prefixed: \in_array(
                $match[3][0],
                $prefixedArguments,
                true,
            ),
        );
    }

    /**
     * @param array<string, class-string<\UnitEnum>> $enumArguments
     */
    private function createArgumentSegment(
        ArgumentNode $node,
        string $slash,
        array $enumArguments,
    ): string {
        if ($node->kind === ArgumentKind::TYPED_IMPLICIT && \array_key_exists($node->name, $enumArguments)) {
            $pattern = self::getEnumPattern($enumArguments[$node->name]);
        } elseif ($node->kind === ArgumentKind::REGEX) {
            $pattern = $node->constraint ?? '[^/]+';
        } else {
            $pattern = $this->patterns->get($node->constraint ?? '')->regex ?? '[^/]+';
        }

        $segment = '(?<' . $node->name . '>' . $pattern . ')';

        return $node->optional
            ? '(?:' . $slash . $segment . ')?'
            : $slash . $segment;
    }

    /**
     * @param class-string<\UnitEnum> $enumClass
     */
    private static function getEnumPattern(
        string $enumClass,
    ): string {
        $cases = [];

        foreach ($enumClass::cases() as $case) {
            $cases[] = \preg_quote(
                str: $case instanceof \BackedEnum
                    ? (string) $case->value
                    : $case->name,
                delimiter: '#',
            );
        }

        return \join('|', $cases);
    }
}
