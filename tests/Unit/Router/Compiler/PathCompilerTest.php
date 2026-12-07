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

namespace Unit\Router\Compiler;

use Fixture\Router\RouteDiscoverer\Support\TestIntEnum;
use Fixture\Router\RouteDiscoverer\Support\TestStringEnum;
use Fixture\Router\RouteDiscoverer\Support\TestUnitEnum;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Router\ArgumentKind;
use Tuxxedo\Router\Compiler\PathCompiler;
use Tuxxedo\Router\Pattern\TypePatternRegistry;
use Tuxxedo\Router\Prefix;

class PathCompilerTest extends TestCase
{
    private function compiler(): PathCompiler
    {
        return new PathCompiler(
            patterns: TypePatternRegistry::createDefault(),
        );
    }

    public function testPlainPathWithoutArgumentsProducesLiteralRegexAndEmptyNodes(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/users',
        );

        self::assertSame('#^/users$#D', $compiled->regexPath);
        self::assertSame(
            [],
            $compiled->argumentNodes,
        );
    }

    public function testCompiledRegexRejectsTrailingNewline(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/users/{id:\d+}',
        );

        self::assertSame(1, \preg_match($compiled->regexPath, '/users/5'));
        self::assertSame(0, \preg_match($compiled->regexPath, "/users/5\n"));
    }

    public function testUnconstrainedArgumentFallsBackToNonSlashCatchAll(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/users/{id}',
        );

        self::assertSame('#^/users/(?<id>[^/]+)$#D', $compiled->regexPath);
        self::assertCount(1, $compiled->argumentNodes);
        self::assertSame('id', $compiled->argumentNodes[0]->name);
        self::assertSame(ArgumentKind::TYPED_IMPLICIT, $compiled->argumentNodes[0]->kind);
        self::assertNull($compiled->argumentNodes[0]->constraint);
        self::assertFalse($compiled->argumentNodes[0]->optional);
        self::assertFalse($compiled->argumentNodes[0]->prefixed);
    }

    public function testRegexConstraintIsInlinedIntoNamedGroup(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/users/{id:\d+}',
        );

        self::assertSame('#^/users/(?<id>\d+)$#D', $compiled->regexPath);
        self::assertCount(1, $compiled->argumentNodes);
        self::assertSame(ArgumentKind::REGEX, $compiled->argumentNodes[0]->kind);
        self::assertSame('\d+', $compiled->argumentNodes[0]->constraint);
    }

    public function testTypeConstraintResolvesFromTypePatternRegistry(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/users/{id<numeric-id>}',
        );

        self::assertStringContainsString('(?<id>', $compiled->regexPath);
        self::assertCount(1, $compiled->argumentNodes);
        self::assertSame(ArgumentKind::TYPED_EXPLICIT, $compiled->argumentNodes[0]->kind);
        self::assertSame('numeric-id', $compiled->argumentNodes[0]->constraint);
    }

    public function testOptionalArgumentWrapsSlashAndSegmentInNonCapturingGroup(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/users/{?id}',
        );

        self::assertSame('#^/users(?:/(?<id>[^/]+))?$#D', $compiled->regexPath);
        self::assertCount(1, $compiled->argumentNodes);
        self::assertTrue($compiled->argumentNodes[0]->optional);
    }

    public function testMultipleArgumentsProduceOrderedNodes(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/users/{id:\d+}/posts/{slug}',
        );

        self::assertCount(2, $compiled->argumentNodes);
        self::assertSame('id', $compiled->argumentNodes[0]->name);
        self::assertSame(ArgumentKind::REGEX, $compiled->argumentNodes[0]->kind);
        self::assertSame('slug', $compiled->argumentNodes[1]->name);
        self::assertSame(ArgumentKind::TYPED_IMPLICIT, $compiled->argumentNodes[1]->kind);
    }

    public function testArgumentNamesInPrefixAreFlaggedPrefixed(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/tenants/{tenant}/users/{id}',
            prefix: new Prefix(
                path: '/tenants/{tenant}',
            ),
        );

        self::assertCount(2, $compiled->argumentNodes);
        self::assertSame('tenant', $compiled->argumentNodes[0]->name);
        self::assertTrue($compiled->argumentNodes[0]->prefixed);
        self::assertSame('id', $compiled->argumentNodes[1]->name);
        self::assertFalse($compiled->argumentNodes[1]->prefixed);
    }

    public function testUnknownTypeConstraintFallsBackToCatchAllPattern(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/x/{id<no-such-type>}',
        );

        self::assertSame('#^/x/(?<id>[^/]+)$#D', $compiled->regexPath);
        self::assertSame(ArgumentKind::TYPED_EXPLICIT, $compiled->argumentNodes[0]->kind);
        self::assertSame('no-such-type', $compiled->argumentNodes[0]->constraint);
    }

    public function testEmittedRegexAnchorsAtStartAndEnd(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/',
        );

        self::assertStringStartsWith('#^', $compiled->regexPath);
        self::assertStringEndsWith('$#D', $compiled->regexPath);
    }

    public function testEnumArgumentConstrainsImplicitArgumentToBackedValues(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/feeds/{feed}',
            enumArguments: [
                'feed' => TestStringEnum::class,
            ],
        );

        self::assertSame('#^/feeds/(?<feed>newest|best\.sellers)$#D', $compiled->regexPath);
        self::assertMatchesRegularExpression($compiled->regexPath, '/feeds/best.sellers');
        self::assertDoesNotMatchRegularExpression($compiled->regexPath, '/feeds/bestXsellers');
        self::assertDoesNotMatchRegularExpression($compiled->regexPath, '/feeds/oldest');
    }

    public function testEnumArgumentQuotesIntBackedValues(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/levels/{level}',
            enumArguments: [
                'level' => TestIntEnum::class,
            ],
        );

        self::assertSame('#^/levels/(?<level>1|\-1)$#D', $compiled->regexPath);
    }

    public function testEnumArgumentUsesCaseNamesForUnitEnums(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/units/{?unit}',
            enumArguments: [
                'unit' => TestUnitEnum::class,
            ],
        );

        self::assertSame('#^/units(?:/(?<unit>ALPHA|BETA))?$#D', $compiled->regexPath);
    }

    public function testEnumArgumentDoesNotOverrideRegexConstraint(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/feeds/{feed:[a-z]+}',
            enumArguments: [
                'feed' => TestStringEnum::class,
            ],
        );

        self::assertSame('#^/feeds/(?<feed>[a-z]+)$#D', $compiled->regexPath);
    }

    public function testEnumArgumentDoesNotOverrideTypeConstraint(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/feeds/{feed<no-such-type>}',
            enumArguments: [
                'feed' => TestStringEnum::class,
            ],
        );

        self::assertSame('#^/feeds/(?<feed>[^/]+)$#D', $compiled->regexPath);
    }

    public function testStaticTextIsQuoted(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/feed.xml/{page}',
        );

        self::assertSame('#^/feed\.xml/(?<page>[^/]+)$#D', $compiled->regexPath);
        self::assertMatchesRegularExpression($compiled->regexPath, '/feed.xml/2');
        self::assertDoesNotMatchRegularExpression($compiled->regexPath, '/feedXxml/2');
    }

    public function testStaticTextWithQuantifierCharactersCompilesLiterally(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/c++/{x}',
        );

        self::assertMatchesRegularExpression($compiled->regexPath, '/c++/1');
        self::assertDoesNotMatchRegularExpression($compiled->regexPath, '/ccc/1');
    }

    public function testStaticTextWithGroupingCharactersCompilesLiterally(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/a(b)[c]?#d/{x}/e.f',
        );

        self::assertMatchesRegularExpression($compiled->regexPath, '/a(b)[c]?#d/1/e.f');
        self::assertDoesNotMatchRegularExpression($compiled->regexPath, '/abc#d/1/e.f');
        self::assertDoesNotMatchRegularExpression($compiled->regexPath, '/a(b)[c]?#d/1/eXf');
    }

    public function testStaticTextBetweenArgumentsIsQuoted(): void
    {
        $compiled = $this->compiler()->compile(
            path: '/{a}.{b:\d+}',
        );

        self::assertSame('#^/(?<a>[^/]+)\.(?<b>\d+)$#D', $compiled->regexPath);
        self::assertSame('a', $compiled->argumentNodes[0]->name);
        self::assertSame('b', $compiled->argumentNodes[1]->name);
    }
}
