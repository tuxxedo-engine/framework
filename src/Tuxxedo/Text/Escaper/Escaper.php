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

namespace Tuxxedo\Text\Escaper;

class Escaper implements EscaperInterface
{
    public function html(
        string $input,
    ): string {
        return \htmlentities($input);
    }

    public function htmlComment(
        string $input,
    ): string {
        $input = \str_replace(["\r\n", "\r"], "\n", $input);

        while (\str_contains($input, '--')) {
            $input = \str_replace('--', '- -', $input);
        }

        if (\str_starts_with($input, '>') || \str_starts_with($input, '->')) {
            $input = ' ' . $input;
        }

        $length = \strlen($input);

        if ($length > 0 && $input[$length - 1] === '-') {
            $input .= ' ';
        }

        return $input;
    }

    public function attribute(
        string $input,
    ): string {
        return \htmlspecialchars($input, \ENT_QUOTES);
    }

    public function js(
        string $input,
    ): string {
        return \substr(
            \json_encode(
                $input,
                \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR,
            ),
            1,
            -1,
        );
    }

    public function url(
        string $input,
    ): string {
        return \rawurlencode($input);
    }

    public function css(
        string $input,
    ): string {
        $result = '';

        foreach (\mb_str_split($input, 1, 'UTF-8') as $char) {
            $codePoint = \mb_ord($char, 'UTF-8');

            $isDigit = $codePoint >= 48 && $codePoint <= 57;
            $isUpper = $codePoint >= 65 && $codePoint <= 90;
            $isLower = $codePoint >= 97 && $codePoint <= 122;

            if ($isDigit || $isUpper || $isLower) {
                $result .= $char;
            } else {
                $result .= '\\' . \strtoupper(\dechex($codePoint)) . ' ';
            }
        }

        return $result;
    }
}
