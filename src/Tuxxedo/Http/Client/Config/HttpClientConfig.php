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

namespace Tuxxedo\Http\Client\Config;

use Tuxxedo\Config\Attribute\ConfigNamespace;
use Tuxxedo\Http\Client\Auth\AuthInterface;
use Tuxxedo\Http\Client\ClientCertificateInterface;
use Tuxxedo\Http\Client\ClientMiddlewareInterface;
use Tuxxedo\Http\Client\ClientProgressInterface;
use Tuxxedo\Http\Client\CookieJarInterface;
use Tuxxedo\Http\Client\Decoder\ResponseDecoderInterface;
use Tuxxedo\Http\Client\HttpRulesInterface;
use Tuxxedo\Http\Client\ProxyInterface;
use Tuxxedo\Http\Client\RedirectPolicy;
use Tuxxedo\Http\Client\RedirectPolicyInterface;
use Tuxxedo\Http\Client\RetryPolicyInterface;
use Tuxxedo\Http\Client\Transport\TransportInterface;
use Tuxxedo\Http\HeaderInterface;
use Tuxxedo\Http\HttpVersion;
use Tuxxedo\Http\Url\UrlInterface;
use Tuxxedo\Temporal\DurationInterface;

#[ConfigNamespace('http.client')]
readonly class HttpClientConfig implements HttpClientConfigInterface
{
    /**
     * @param HeaderInterface[] $headers
     * @param array<string, mixed> $query
     * @param AuthInterface[] $auth
     * @param ClientMiddlewareInterface[] $middleware
     * @param (\Closure(ClientProgressInterface): mixed)|null $progress
     */
    public function __construct(
        public UrlInterface|string|null $baseUrl = null,
        public array $headers = [],
        public array $query = [],
        public array $auth = [],
        public ?HttpRulesInterface $rules = null,
        public array $middleware = [],
        public ?DurationInterface $connectTimeout = null,
        public ?DurationInterface $timeout = null,
        public ?DurationInterface $idleTimeout = null,
        public ?int $maxResponseSize = 16 * 1024 * 1024,
        public ?int $maxDownloadSize = null,
        public ?HttpVersion $httpVersion = null,
        public ?ProxyInterface $proxy = null,
        public ?ClientCertificateInterface $clientCertificate = null,
        public ?string $certificateAuthority = null,
        public RedirectPolicyInterface $redirects = new RedirectPolicy(),
        public ?RetryPolicyInterface $retry = null,
        public ?CookieJarInterface $cookieJar = null,
        public ?ResponseDecoderInterface $decoder = null,
        public bool $skipUnknownKeys = true,
        public bool $skipValidation = false,
        public bool $bracketQueryArrays = true,
        public bool $strictBaseUrl = false,
        public int $concurrency = 10,
        public ?\Closure $progress = null,
        public ?string $userAgent = null,
        public bool $exposeEngineVersion = false,
        public ?TransportInterface $transport = null,
    ) {
    }
}
