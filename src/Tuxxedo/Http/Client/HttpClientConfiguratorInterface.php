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

namespace Tuxxedo\Http\Client;

use Tuxxedo\Http\Client\Auth\AuthInterface;
use Tuxxedo\Http\Client\Decoder\ResponseDecoderInterface;
use Tuxxedo\Http\Client\Transport\TransportInterface;
use Tuxxedo\Http\HeaderInterface;
use Tuxxedo\Http\HttpVersion;
use Tuxxedo\Http\Url\UrlException;
use Tuxxedo\Http\Url\UrlInterface;
use Tuxxedo\Temporal\DurationInterface;

interface HttpClientConfiguratorInterface
{
    public UrlInterface|string|null $baseUrl {
        get;
    }

    /**
     * @var HeaderInterface[]
     */
    public array $headers {
        get;
    }

    /**
     * @var array<string, mixed>
     */
    public array $query {
        get;
    }

    /**
     * @var AuthInterface[]
     */
    public array $auth {
        get;
    }

    public ?HttpRulesInterface $rules {
        get;
    }

    /**
     * @var ClientMiddlewareInterface[]
     */
    public array $middleware {
        get;
    }

    public ?DurationInterface $connectTimeout {
        get;
    }

    public ?DurationInterface $timeout {
        get;
    }

    public ?DurationInterface $idleTimeout {
        get;
    }

    public ?int $maxResponseSize {
        get;
    }

    public ?int $maxDownloadSize {
        get;
    }

    public ?HttpVersion $httpVersion {
        get;
    }

    public ?ProxyInterface $proxy {
        get;
    }

    public ?ClientCertificateInterface $clientCertificate {
        get;
    }

    public ?string $certificateAuthority {
        get;
    }

    public RedirectPolicyInterface $redirects {
        get;
    }

    public ?RetryPolicyInterface $retry {
        get;
    }

    public ?CookieJarInterface $cookieJar {
        get;
    }

    public ?ResponseDecoderInterface $decoder {
        get;
    }

    public bool $skipUnknownKeys {
        get;
    }

    public bool $skipValidation {
        get;
    }

    public bool $bracketQueryArrays {
        get;
    }

    public bool $strictBaseUrl {
        get;
    }

    public int $concurrency {
        get;
    }

    /**
     * @var (\Closure(ClientProgressInterface): mixed)|null
     */
    public ?\Closure $progress {
        get;
    }

    public ?string $userAgent {
        get;
    }

    public bool $exposeEngineVersion {
        get;
    }

    public ?TransportInterface $transport {
        get;
    }

    public function withBaseUrl(
        UrlInterface|string|null $baseUrl,
    ): self;

    public function withHeader(
        HeaderInterface $header,
    ): self;

    /**
     * @param array<string, mixed> $query
     */
    public function withQuery(
        array $query,
    ): self;

    public function withAuth(
        AuthInterface $auth,
    ): self;

    public function withRules(
        ?HttpRulesInterface $rules,
    ): self;

    public function withMiddleware(
        ClientMiddlewareInterface $middleware,
    ): self;

    public function withConnectTimeout(
        ?DurationInterface $connectTimeout,
    ): self;

    public function withTimeout(
        ?DurationInterface $timeout,
    ): self;

    public function withIdleTimeout(
        ?DurationInterface $idleTimeout,
    ): self;

    public function withMaxResponseSize(
        ?int $maxResponseSize,
    ): self;

    public function withMaxDownloadSize(
        ?int $maxDownloadSize,
    ): self;

    public function withHttpVersion(
        ?HttpVersion $httpVersion,
    ): self;

    public function withProxy(
        ?ProxyInterface $proxy,
    ): self;

    public function withClientCertificate(
        ?ClientCertificateInterface $clientCertificate,
    ): self;

    public function withCertificateAuthority(
        ?string $certificateAuthority,
    ): self;

    public function withRedirects(
        RedirectPolicyInterface $redirects,
    ): self;

    public function withRetry(
        ?RetryPolicyInterface $retry,
    ): self;

    public function withCookieJar(
        ?CookieJarInterface $cookieJar,
    ): self;

    public function withDecoder(
        ?ResponseDecoderInterface $decoder,
    ): self;

    public function withSkipUnknownKeys(
        bool $skipUnknownKeys,
    ): self;

    public function withSkipValidation(
        bool $skipValidation,
    ): self;

    public function withBracketQueryArrays(
        bool $bracketQueryArrays,
    ): self;

    public function withStrictBaseUrl(
        bool $strictBaseUrl,
    ): self;

    public function withConcurrency(
        int $concurrency,
    ): self;

    /**
     * @param (\Closure(ClientProgressInterface): mixed)|null $progress
     */
    public function withProgress(
        ?\Closure $progress,
    ): self;

    public function withUserAgent(
        ?string $userAgent,
    ): self;

    public function withExposeEngineVersion(
        bool $exposeEngineVersion,
    ): self;

    public function withTransport(
        ?TransportInterface $transport,
    ): self;

    /**
     * @throws HttpClientException
     * @throws UrlException
     */
    public function build(): HttpClientInterface;
}
