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

namespace Tuxxedo\Intl\Config;

use Tuxxedo\Config\Attribute\ConfigNamespace;
use Tuxxedo\Container\DefaultFactory;
use Tuxxedo\Intl\Locale;
use Tuxxedo\Intl\LocaleInterface;
use Tuxxedo\Intl\MissingKeyMode;
use Tuxxedo\Intl\TranslationException;

#[ConfigNamespace('intl')]
#[DefaultFactory(IntlConfig::createDefault(...))]
readonly class IntlConfig implements IntlConfigInterface
{
    /**
     * @param list<LocaleInterface> $supportedLocales
     */
    public function __construct(
        public LocaleInterface $defaultLocale,
        public ?string $rootDirectory = null,
        public array $supportedLocales = [],
        public MissingKeyMode $missingKeyMode = MissingKeyMode::PASSTHROUGH,
    ) {
    }

    /**
     * @throws TranslationException
     */
    public static function createDefault(): self
    {
        return new self(
            defaultLocale: Locale::parse('en-US'),
        );
    }
}
