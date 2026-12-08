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

namespace Unit\Text\Escaper;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Text\Escaper\Escaper;

class EscaperTest extends TestCase
{
    /**
     * @return \Generator<string[]>
     */
    public static function htmlDataProvider(): \Generator
    {
        yield [
            '&',
            '&amp;',
        ];

        yield [
            '<div>',
            '&lt;div&gt;',
        ];

        yield [
            '"a&b"',
            '&quot;a&amp;b&quot;',
        ];

        yield [
            "Bob's & <b>",
            "Bob&#039;s &amp; &lt;b&gt;",
        ];

        yield [
            '5 > 3 & 2 < 4',
            '5 &gt; 3 &amp; 2 &lt; 4',
        ];
    }

    #[DataProvider('htmlDataProvider')]
    public function testHtml(string $value, string $expected): void
    {
        self::assertSame((new Escaper())->html($value), $expected);
    }

    /**
     * @return \Generator<string[]>
     */
    public static function attributeDataProvider(): \Generator
    {
        yield [
            'O\'Reilly & "Friends"',
            'O&#039;Reilly &amp; &quot;Friends&quot;',
        ];

        yield [
            '<input value="x">',
            '&lt;input value=&quot;x&quot;&gt;',
        ];

        yield [
            '5 > 3 & 2 < 4',
            '5 &gt; 3 &amp; 2 &lt; 4',
        ];

        yield [
            "''\"\"",
            '&#039;&#039;&quot;&quot;',
        ];

        yield [
            '😀 & <',
            '😀 &amp; &lt;',
        ];
    }

    #[DataProvider('attributeDataProvider')]
    public function testAttribute(string $value, string $expected): void
    {
        self::assertSame((new Escaper())->attribute($value), $expected);
    }

    /**
     * @return \Generator<string[]>
     */
    public static function jsDataProvider(): \Generator
    {
        yield [
            "O'Reilly",
            'O\u0027Reilly',
        ];

        yield [
            'say "hi"',
            'say \u0022hi\u0022',
        ];

        yield [
            'C:\\path',
            'C:\\\\path',
        ];

        yield [
            "\\';alert(1)//",
            '\\\\\u0027;alert(1)//',
        ];

        yield [
            "line\nbreak\r\t",
            'line\\nbreak\\r\\t',
        ];

        yield [
            '</script><b>&amp;',
            '\u003C/script\u003E\u003Cb\u003E\u0026amp;',
        ];

        yield [
            "a\u{2028}b\u{2029}c",
            'a\u2028b\u2029c',
        ];

        yield [
            'Grüße',
            'Gr\u00fc\u00dfe',
        ];

        yield [
            "bad \xff byte",
            'bad \ufffd byte',
        ];

        yield [
            'no quotes',
            'no quotes',
        ];
    }

    #[DataProvider('jsDataProvider')]
    public function testJs(string $value, string $expected): void
    {
        self::assertSame((new Escaper())->js($value), $expected);
    }

    /**
     * @return \Generator<string[]>
     */
    public static function urlDataProvider(): \Generator
    {
        yield [
            'hello world',
            'hello%20world',
        ];

        yield [
            'a/b?c=d&e=f',
            'a%2Fb%3Fc%3Dd%26e%3Df',
        ];

        yield [
            'Café 🍩',
            'Caf%C3%A9%20%F0%9F%8D%A9',
        ];

        yield [
            '100% sure',
            '100%25%20sure',
        ];

        yield [
            'こんにちは',
            '%E3%81%93%E3%82%93%E3%81%AB%E3%81%A1%E3%81%AF',
        ];
    }

    #[DataProvider('urlDataProvider')]
    public function testUrl(string $value, string $expected): void
    {
        self::assertSame((new Escaper())->url($value), $expected);
    }

    /**
     * @return \Generator<string[]>
     */
    public static function htmlCommentDataProvider(): \Generator
    {
        yield [
            'Hello',
            'Hello',
        ];

        yield [
            'a--b',
            'a- -b',
        ];

        yield [
            "a\r\nb",
            "a\nb",
        ];

        yield [
            "a\rb",
            "a\nb",
        ];

        yield [
            'ends-',
            'ends- ',
        ];

        yield [
            '--->',
            '- - ->',
        ];

        yield [
            '---><script>',
            '- - -><script>',
        ];

        yield [
            '--!>',
            '- -!>',
        ];

        yield [
            '----',
            '- - - - ',
        ];

        yield [
            '>x',
            ' >x',
        ];

        yield [
            '->x',
            ' ->x',
        ];
    }

    #[DataProvider('htmlCommentDataProvider')]
    public function testHtmlComment(string $value, string $expected): void
    {
        self::assertSame((new Escaper())->htmlComment($value), $expected);
    }

    /**
     * @return \Generator<string[]>
     */
    public static function cssDataProvider(): \Generator
    {
        yield [
            'abcXYZ012',
            'abcXYZ012',
        ];

        yield [
            ' ',
            '\\20 ',
        ];

        yield [
            '-',
            '\\2D ',
        ];

        yield [
            '<>',
            '\\3C \\3E ',
        ];

        yield [
            "\n",
            '\\A ',
        ];

        yield [
            'café',
            'caf\\E9 ',
        ];

        yield [
            '€',
            '\\20AC ',
        ];

        yield [
            '😀',
            '\\1F600 ',
        ];
    }

    #[DataProvider('cssDataProvider')]
    public function testCss(string $value, string $expected): void
    {
        self::assertSame((new Escaper())->css($value), $expected);
    }
}
