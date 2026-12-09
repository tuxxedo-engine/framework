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

namespace Unit\Database\Query\Parser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Support\Database\StubDialect;
use Tuxxedo\Database\Query\Dialect\Mysql\MysqlDialect;
use Tuxxedo\Database\Query\Dialect\Pgsql\PgsqlDialect;
use Tuxxedo\Database\Query\Dialect\Sqlite\SqliteDialect;
use Tuxxedo\Database\Query\Parser\StatementParser;
use Tuxxedo\Database\SqlException;

class StatementParserTest extends TestCase
{
    private function makeParser(
        ?StubDialect $dialect = null,
    ): StatementParser {
        return new StatementParser(
            dialect: $dialect ?? new StubDialect(),
        );
    }

    public function testEmptyStringPassesThrough(): void
    {
        $result = $this->makeParser()->parse(
            sql: '',
        );

        self::assertSame(
            '',
            $result->sql,
        );

        self::assertSame(
            [],
            $result->parameters,
        );
    }

    public function testPlainSqlWithoutPlaceholdersPassesThrough(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT 1 FROM users WHERE deleted = 0',
        );

        self::assertSame(
            'SELECT 1 FROM users WHERE deleted = 0',
            $result->sql,
        );

        self::assertSame(
            [],
            $result->parameters,
        );
    }

    public function testColonFollowedByNonIdentifierIsLiteral(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT 1: FROM t',
        );

        self::assertSame(
            'SELECT 1: FROM t',
            $result->sql,
        );

        self::assertSame(
            [],
            $result->parameters,
        );
    }

    public function testColonAtEndOfInputIsLiteral(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT 1:',
        );

        self::assertSame(
            'SELECT 1:',
            $result->sql,
        );
    }

    public function testColonFollowedBySpaceIsLiteral(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'x: y',
        );

        self::assertSame(
            'x: y',
            $result->sql,
        );
    }

    public function testSingleNamedPlaceholderIsReplaced(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT * FROM users WHERE id = :id',
            parameters: [
                'id' => 42,
            ],
        );

        self::assertSame(
            'SELECT * FROM users WHERE id = $1',
            $result->sql,
        );

        self::assertSame(
            [
                42,
            ],
            $result->parameters,
        );
    }

    public function testMultipleNamedPlaceholdersEmitIncrementalSlots(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT * WHERE a = :a AND b = :b AND c = :c',
            parameters: [
                'a' => 1,
                'b' => 'two',
                'c' => 3.14,
            ],
        );

        self::assertSame(
            'SELECT * WHERE a = $1 AND b = $2 AND c = $3',
            $result->sql,
        );

        self::assertSame(
            [
                1,
                'two',
                3.14,
            ],
            $result->parameters,
        );
    }

    public function testPlaceholderNameSupportsDigitsAndUnderscores(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT :col_1, :x2, :_leading',
            parameters: [
                'col_1' => 'a',
                'x2' => 'b',
                '_leading' => 'c',
            ],
        );

        self::assertSame(
            'SELECT $1, $2, $3',
            $result->sql,
        );

        self::assertSame(
            [
                'a',
                'b',
                'c',
            ],
            $result->parameters,
        );
    }

    public function testSameNamedPlaceholderTwiceEmitsTwoSlotsBoundTwice(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT * WHERE a = :name OR b = :name',
            parameters: [
                'name' => 'alice',
            ],
        );

        self::assertSame(
            'SELECT * WHERE a = $1 OR b = $2',
            $result->sql,
        );

        self::assertSame(
            [
                'alice',
                'alice',
            ],
            $result->parameters,
        );
    }

    public function testPlaceholderCanBindNullBooleanFloat(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'INSERT INTO t (a, b, c) VALUES (:a, :b, :c)',
            parameters: [
                'a' => null,
                'b' => true,
                'c' => 2.5,
            ],
        );

        self::assertSame(
            'INSERT INTO t (a, b, c) VALUES ($1, $2, $3)',
            $result->sql,
        );

        self::assertSame(
            [
                null,
                true,
                2.5,
            ],
            $result->parameters,
        );
    }

    public function testUnboundPlaceholderThrows(): void
    {
        $this->expectException(SqlException::class);

        $this->makeParser()->parse(
            sql: 'SELECT :missing',
        );
    }

    public function testNamedPlaceholderBoundToArrayThrows(): void
    {
        $this->expectException(SqlException::class);

        $this->makeParser()->parse(
            sql: 'SELECT :ids',
            parameters: [
                'ids' => [
                    1,
                    2,
                ],
            ],
        );
    }

    public function testArrayPlaceholderExpandsToMultipleSlots(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT * WHERE id IN (:ids[])',
            parameters: [
                'ids' => [
                    1,
                    2,
                    3,
                ],
            ],
        );

        self::assertSame(
            'SELECT * WHERE id IN ($1, $2, $3)',
            $result->sql,
        );

        self::assertSame(
            [
                1,
                2,
                3,
            ],
            $result->parameters,
        );
    }

    public function testArrayPlaceholderWithSingleElement(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT * WHERE id IN (:ids[])',
            parameters: [
                'ids' => [
                    42,
                ],
            ],
        );

        self::assertSame(
            'SELECT * WHERE id IN ($1)',
            $result->sql,
        );

        self::assertSame(
            [
                42,
            ],
            $result->parameters,
        );
    }

    public function testArrayPlaceholderWithMixedTypes(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT * WHERE v IN (:vals[])',
            parameters: [
                'vals' => [
                    1,
                    'two',
                    3.5,
                    true,
                    null,
                ],
            ],
        );

        self::assertSame(
            'SELECT * WHERE v IN ($1, $2, $3, $4, $5)',
            $result->sql,
        );

        self::assertSame(
            [
                1,
                'two',
                3.5,
                true,
                null,
            ],
            $result->parameters,
        );
    }

    public function testArrayPlaceholderIncrementsSlotsAcrossExpansion(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT :prefix, x IN (:ids[]), :suffix',
            parameters: [
                'prefix' => 'a',
                'ids' => [
                    10,
                    20,
                    30,
                ],
                'suffix' => 'b',
            ],
        );

        self::assertSame(
            'SELECT $1, x IN ($2, $3, $4), $5',
            $result->sql,
        );

        self::assertSame(
            [
                'a',
                10,
                20,
                30,
                'b',
            ],
            $result->parameters,
        );
    }

    public function testMultipleArrayPlaceholdersInterleaved(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT * WHERE a IN (:a[]) OR b IN (:b[])',
            parameters: [
                'a' => [
                    1,
                    2,
                ],
                'b' => [
                    3,
                    4,
                    5,
                ],
            ],
        );

        self::assertSame(
            'SELECT * WHERE a IN ($1, $2) OR b IN ($3, $4, $5)',
            $result->sql,
        );

        self::assertSame(
            [
                1,
                2,
                3,
                4,
                5,
            ],
            $result->parameters,
        );
    }

    public function testArrayPlaceholderBoundToNonArrayThrows(): void
    {
        $this->expectException(SqlException::class);

        $this->makeParser()->parse(
            sql: 'SELECT * WHERE id IN (:ids[])',
            parameters: [
                'ids' => 42,
            ],
        );
    }

    public function testArrayPlaceholderBoundToEmptyArrayThrows(): void
    {
        $this->expectException(SqlException::class);

        $this->makeParser()->parse(
            sql: 'SELECT * WHERE id IN (:ids[])',
            parameters: [
                'ids' => [],
            ],
        );
    }

    public function testContentInsideDoubleQuotedStringIsPreserved(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT "hello world" FROM t',
        );

        self::assertSame(
            'SELECT "hello world" FROM t',
            $result->sql,
        );
    }

    public function testContentInsideSingleQuotedStringIsPreserved(): void
    {
        $result = $this->makeParser()->parse(
            sql: "SELECT 'hello world' FROM t",
        );

        self::assertSame(
            "SELECT 'hello world' FROM t",
            $result->sql,
        );
    }

    public function testPlaceholderLikePatternInsideQuotedStringIsIgnored(): void
    {
        $result = $this->makeParser()->parse(
            sql: "SELECT ':fake' FROM t WHERE x = :real",
            parameters: [
                'real' => 7,
            ],
        );

        self::assertSame(
            "SELECT ':fake' FROM t WHERE x = \$1",
            $result->sql,
        );

        self::assertSame(
            [
                7,
            ],
            $result->parameters,
        );
    }

    public function testEscapedSingleQuoteInSingleQuotedString(): void
    {
        $result = $this->makeParser()->parse(
            sql: "SELECT 'it''s fine' FROM t WHERE x = :x",
            parameters: [
                'x' => 1,
            ],
        );

        self::assertSame(
            "SELECT 'it''s fine' FROM t WHERE x = \$1",
            $result->sql,
        );

        self::assertSame(
            [
                1,
            ],
            $result->parameters,
        );
    }

    public function testDoubleEscapedSingleQuoteYieldsFourInARow(): void
    {
        $result = $this->makeParser()->parse(
            sql: "SELECT '''' FROM t",
        );

        self::assertSame(
            "SELECT '''' FROM t",
            $result->sql,
        );
    }

    public function testUnterminatedQuoteConsumesRestOfInput(): void
    {
        $result = $this->makeParser()->parse(
            sql: "SELECT 'still unterminated :x",
            parameters: [
                'x' => 'never used',
            ],
        );

        self::assertSame(
            "SELECT 'still unterminated :x",
            $result->sql,
        );

        self::assertSame(
            [],
            $result->parameters,
        );
    }

    public function testCustomQuotationsFromDialectAreRespected(): void
    {
        $parser = $this->makeParser(
            dialect: new StubDialect(
                quotations: [
                    '`',
                ],
            ),
        );

        $result = $parser->parse(
            sql: 'SELECT `raw :name literal` FROM t WHERE x = :x',
            parameters: [
                'x' => 1,
            ],
        );

        self::assertSame(
            'SELECT `raw :name literal` FROM t WHERE x = $1',
            $result->sql,
        );

        self::assertSame(
            [
                1,
            ],
            $result->parameters,
        );
    }

    public function testUtf8CharactersOutsideQuotesArePreserved(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT * WHERE name = :name AND note = \'ユーザー\'',
            parameters: [
                'name' => 'æøå',
            ],
        );

        self::assertSame(
            'SELECT * WHERE name = $1 AND note = \'ユーザー\'',
            $result->sql,
        );

        self::assertSame(
            [
                'æøå',
            ],
            $result->parameters,
        );
    }

    public function testUtf8CharactersInOuterLoopArePreserved(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT ユーザー FROM t WHERE x = :x',
            parameters: [
                'x' => 1,
            ],
        );

        self::assertSame(
            'SELECT ユーザー FROM t WHERE x = $1',
            $result->sql,
        );

        self::assertSame(
            [
                1,
            ],
            $result->parameters,
        );
    }

    public function testUtf8CharactersInsideQuotesArePreserved(): void
    {
        $result = $this->makeParser()->parse(
            sql: "SELECT 'æøå 日本語 :notplaceholder' FROM t",
        );

        self::assertSame(
            "SELECT 'æøå 日本語 :notplaceholder' FROM t",
            $result->sql,
        );

        self::assertSame(
            [],
            $result->parameters,
        );
    }

    public function testRealisticInsertWithMultiplePlaceholders(): void
    {
        $result = $this->makeParser()->parse(
            sql: "INSERT INTO users (name, email, note) VALUES (:name, :email, 'it''s ok')",
            parameters: [
                'name' => 'Alice',
                'email' => 'alice@example.test',
            ],
        );

        self::assertSame(
            "INSERT INTO users (name, email, note) VALUES (\$1, \$2, 'it''s ok')",
            $result->sql,
        );

        self::assertSame(
            [
                'Alice',
                'alice@example.test',
            ],
            $result->parameters,
        );
    }

    public function testDoubleColonCastLeavesBothColonsLiteral(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT a::text FROM t',
        );

        self::assertSame(
            'SELECT a::text FROM t',
            $result->sql,
        );

        self::assertSame(
            [],
            $result->parameters,
        );
    }

    public function testDoubleColonCastFollowedByPlaceholderStillReplacesPlaceholder(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT a::text WHERE x = :x',
            parameters: [
                'x' => 1,
            ],
        );

        self::assertSame(
            'SELECT a::text WHERE x = $1',
            $result->sql,
        );

        self::assertSame(
            [
                1,
            ],
            $result->parameters,
        );
    }

    public function testLineCommentContentIsPreservedAndPlaceholderInsideIgnored(): void
    {
        $result = $this->makeParser()->parse(
            sql: "-- :ignored\nSELECT :real",
            parameters: [
                'real' => 7,
            ],
        );

        self::assertSame(
            "-- :ignored\nSELECT \$1",
            $result->sql,
        );

        self::assertSame(
            [
                7,
            ],
            $result->parameters,
        );
    }

    public function testLineCommentAtEndOfInputWithoutNewline(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT 1 -- trailing :ignored',
        );

        self::assertSame(
            'SELECT 1 -- trailing :ignored',
            $result->sql,
        );

        self::assertSame(
            [],
            $result->parameters,
        );
    }

    public function testBlockCommentContentIsPreservedAndPlaceholderInsideIgnored(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT /* :ignored */ :real',
            parameters: [
                'real' => 42,
            ],
        );

        self::assertSame(
            'SELECT /* :ignored */ $1',
            $result->sql,
        );

        self::assertSame(
            [
                42,
            ],
            $result->parameters,
        );
    }

    public function testBlockCommentSpansMultipleLines(): void
    {
        $result = $this->makeParser()->parse(
            sql: "SELECT /* line one\nline two :ignored\nline three */ id FROM t",
        );

        self::assertSame(
            "SELECT /* line one\nline two :ignored\nline three */ id FROM t",
            $result->sql,
        );

        self::assertSame(
            [],
            $result->parameters,
        );
    }

    public function testUnterminatedBlockCommentConsumesRestOfInput(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT /* never closed :ignored',
        );

        self::assertSame(
            'SELECT /* never closed :ignored',
            $result->sql,
        );

        self::assertSame(
            [],
            $result->parameters,
        );
    }

    public function testRealisticSelectWithWhereInArray(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT id, name FROM users WHERE status = :status AND id IN (:ids[]) ORDER BY id',
            parameters: [
                'status' => 'active',
                'ids' => [
                    1,
                    2,
                    3,
                    4,
                ],
            ],
        );

        self::assertSame(
            'SELECT id, name FROM users WHERE status = $1 AND id IN ($2, $3, $4, $5) ORDER BY id',
            $result->sql,
        );

        self::assertSame(
            [
                'active',
                1,
                2,
                3,
                4,
            ],
            $result->parameters,
        );
    }

    public function testEscapedColonIsLiteral(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT tags[1\:2], tags[lo\:hi] FROM t',
            parameters: [
                'hi' => 1,
            ],
        );

        self::assertSame(
            'SELECT tags[1:2], tags[lo:hi] FROM t',
            $result->sql,
        );

        self::assertSame(
            [],
            $result->parameters,
        );
    }

    public function testEscapedColonNextToPlaceholderStillBindsPlaceholder(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT * FROM t WHERE a[1\:2] = :x',
            parameters: [
                'x' => 5,
            ],
        );

        self::assertSame(
            'SELECT * FROM t WHERE a[1:2] = $1',
            $result->sql,
        );

        self::assertSame(
            [
                5,
            ],
            $result->parameters,
        );
    }

    public function testBackslashWithoutColonIsUnchanged(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT a \ b',
        );

        self::assertSame(
            'SELECT a \ b',
            $result->sql,
        );
    }

    public function testEscapedColonInsideQuotedStringIsUnchanged(): void
    {
        $result = $this->makeParser()->parse(
            sql: "SELECT '\:x' FROM t",
        );

        self::assertSame(
            "SELECT '\:x' FROM t",
            $result->sql,
        );
    }

    public function testQuestionMarkIsWrittenAsDialectLiteral(): void
    {
        $result = $this->makeParser(
            dialect: new StubDialect(
                literalQuestionMark: '??',
            ),
        )->parse(
            sql: "SELECT data ? 'key', data ?| :keys FROM t WHERE note = '?'",
            parameters: [
                'keys' => '{a,b}',
            ],
        );

        self::assertSame(
            "SELECT data ?? 'key', data ??| \$1 FROM t WHERE note = '?'",
            $result->sql,
        );

        self::assertSame(
            [
                '{a,b}',
            ],
            $result->parameters,
        );
    }

    /**
     * @return \Generator<array{
     *     0: MysqlDialect|SqliteDialect,
     * }>
     */
    public static function questionMarkLiteralDialectProvider(): \Generator
    {
        yield [
            new MysqlDialect(),
        ];

        yield [
            new SqliteDialect(),
        ];
    }

    #[DataProvider('questionMarkLiteralDialectProvider')]
    public function testQuestionMarkIsWrittenAsMysqlAndSqliteLiteral(
        MysqlDialect|SqliteDialect $dialect,
    ): void {
        $parser = new StatementParser(
            dialect: $dialect,
        );

        $result = $parser->parse(
            sql: 'SELECT a ? b FROM t',
        );

        self::assertSame(
            'SELECT a ? b FROM t',
            $result->sql,
        );
    }

    public function testSingleMinusIsNotALineComment(): void
    {
        $result = $this->makeParser()->parse(
            sql: 'SELECT a - :b FROM t WHERE c > -1 AND d = 1 -',
            parameters: [
                'b' => 2,
            ],
        );

        self::assertSame(
            'SELECT a - $1 FROM t WHERE c > -1 AND d = 1 -',
            $result->sql,
        );
    }

    public function testMysqlBackslashEscapedQuotesStayInsideTheString(): void
    {
        $parser = new StatementParser(
            dialect: new MysqlDialect(),
        );

        $result = $parser->parse(
            sql: 'SELECT \'it\\\'s :x\', "a\\"b :y" FROM t WHERE a = :a',
            parameters: [
                'a' => 1,
            ],
        );

        self::assertSame(
            'SELECT \'it\\\'s :x\', "a\\"b :y" FROM t WHERE a = ?',
            $result->sql,
        );

        self::assertSame(
            [
                1,
            ],
            $result->parameters,
        );
    }

    public function testMysqlHashCommentIsSkipped(): void
    {
        $parser = new StatementParser(
            dialect: new MysqlDialect(),
        );

        $result = $parser->parse(
            sql: "SELECT 1 # note :id\nFROM t WHERE a = :a",
            parameters: [
                'a' => 1,
            ],
        );

        self::assertSame(
            "SELECT 1 # note :id\nFROM t WHERE a = ?",
            $result->sql,
        );
    }

    public function testPgsqlDollarQuotedBodiesAreSkipped(): void
    {
        $parser = new StatementParser(
            dialect: new PgsqlDialect(),
        );

        $result = $parser->parse(
            sql: 'SELECT $$ :x ? $$, $fn$ :y $fn$, $a$ $b$ :z $b$ $a$ WHERE a = :a',
            parameters: [
                'a' => 1,
            ],
        );

        self::assertSame(
            'SELECT $$ :x ? $$, $fn$ :y $fn$, $a$ $b$ :z $b$ $a$ WHERE a = $1',
            $result->sql,
        );
    }

    public function testPgsqlUnterminatedDollarQuoteConsumesRestOfInput(): void
    {
        $parser = new StatementParser(
            dialect: new PgsqlDialect(),
        );

        $result = $parser->parse(
            sql: 'SELECT $$ :x',
        );

        self::assertSame(
            'SELECT $$ :x',
            $result->sql,
        );
    }

    public function testPgsqlDollarInsideIdentifierIsNotAQuote(): void
    {
        $parser = new StatementParser(
            dialect: new PgsqlDialect(),
        );

        $result = $parser->parse(
            sql: 'SELECT a$b$c, 5 # 3 WHERE a = :a',
            parameters: [
                'a' => 1,
            ],
        );

        self::assertSame(
            'SELECT a$b$c, 5 # 3 WHERE a = $1',
            $result->sql,
        );
    }

    public function testSqliteBackslashDoesNotEscapeQuote(): void
    {
        $parser = new StatementParser(
            dialect: new SqliteDialect(),
        );

        $result = $parser->parse(
            sql: 'SELECT \'a\\\' , :a',
            parameters: [
                'a' => 1,
            ],
        );

        self::assertSame(
            'SELECT \'a\\\' , ?',
            $result->sql,
        );
    }
}
