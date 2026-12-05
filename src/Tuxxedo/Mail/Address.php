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

namespace Tuxxedo\Mail;

use Tuxxedo\Mail\Serializer\Render\EncodedWord;
use Tuxxedo\Mail\Serializer\Render\IdnaEncoder;

class Address implements AddressInterface
{
    private const int EMAIL_MAX_LENGTH = 254;
    private const int LOCAL_PART_MAX_LENGTH = 64;

    public readonly string $localPart;
    public readonly string $domain;
    public readonly string $encodedDomain;

    /**
     * @throws MailException
     */
    public function __construct(
        public readonly string $email,
        public readonly ?string $displayName = null,
    ) {
        if (\preg_match('/^([^\s@]+)@([^\s@]+)$/uD', $email, $matches) !== 1) {
            throw MailException::fromInvalidEmail(
                email: $email,
            );
        }

        $length = \strlen($email);

        if ($length > self::EMAIL_MAX_LENGTH) {
            throw MailException::fromEmailTooLong(
                length: $length,
                limit: self::EMAIL_MAX_LENGTH,
            );
        }

        $localLength = \strlen($matches[1]);

        if ($localLength > self::LOCAL_PART_MAX_LENGTH) {
            throw MailException::fromLocalPartTooLong(
                length: $localLength,
                limit: self::LOCAL_PART_MAX_LENGTH,
            );
        }

        if (
            $displayName !== null &&
            \preg_match('/[\x00\r\n]/', $displayName) === 1
        ) {
            throw MailException::fromInvalidDisplayName();
        }

        $encodedDomain = IdnaEncoder::encode($matches[2]);

        if (!self::isValidEncodedDomain($encodedDomain)) {
            throw MailException::fromInvalidDomain(
                domain: $matches[2],
            );
        }

        $this->localPart = $matches[1];
        $this->domain = $matches[2];
        $this->encodedDomain = $encodedDomain;
    }

    /**
     * @throws MailException
     */
    #[\NoDiscard]
    public static function parse(
        string $raw,
    ): self {
        $trimmed = \trim($raw);

        if (\preg_match('/^(?<name>.*?)\s*<(?<email>[^<>]+)>$/u', $trimmed, $matches) === 1) {
            $namePart = \trim($matches['name']);
            $displayName = null;

            if ($namePart !== '') {
                if (\preg_match('/^"((?:[^"\\\\]|\\\\.)*)"$/u', $namePart, $quoted) === 1) {
                    $displayName = \str_replace(
                        [
                            '\\"',
                            '\\\\',
                        ],
                        [
                            '"',
                            '\\',
                        ],
                        $quoted[1],
                    );
                } else {
                    $displayName = $namePart;
                }
            }

            return new self(
                email: $matches['email'],
                displayName: $displayName,
            );
        }

        if (\preg_match('/^[^\s@]+@[^\s@]+$/u', $trimmed) === 1) {
            return new self(
                email: $trimmed,
            );
        }

        throw MailException::fromUnparseableAddress(
            raw: $raw,
        );
    }

    public function toRfc5321(): string
    {
        return $this->localPart . '@' . $this->encodedDomain;
    }

    public function toRfc5322(): string
    {
        $email = $this->toRfc5321();

        if ($this->displayName === null) {
            return $email;
        }

        if (\preg_match('/[^\x00-\x7F]/', $this->displayName) === 1) {
            return \sprintf(
                '%s <%s>',
                EncodedWord::encode($this->displayName),
                $email,
            );
        }

        return \sprintf(
            '"%s" <%s>',
            \str_replace(
                [
                    '\\',
                    '"',
                ],
                [
                    '\\\\',
                    '\\"',
                ],
                $this->displayName,
            ),
            $email,
        );
    }

    public function isInternationalized(): bool
    {
        return \preg_match('/[^\x00-\x7F]/', $this->email) === 1;
    }

    public function requiresSmtpUtf8(): bool
    {
        return \preg_match('/[^\x00-\x7F]/', $this->localPart) === 1;
    }

    private static function isValidEncodedDomain(
        string $domain,
    ): bool {
        if (\preg_match('/^\[[^\[\]\\\\\s]+\]$/', $domain) === 1) {
            return true;
        }

        return \preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/i', $domain) === 1;
    }
}
