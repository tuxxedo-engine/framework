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

use Tuxxedo\Container\ContainerInterface;
use Tuxxedo\Http\Client\Auth\AuthInterface;
use Tuxxedo\Http\Client\Config\HttpClientConfigInterface;
use Tuxxedo\Http\Client\Decoder\ResponseDecoderInterface;
use Tuxxedo\Http\Client\Transport\TransportInterface;
use Tuxxedo\Http\HeaderInterface;
use Tuxxedo\Http\HttpVersion;
use Tuxxedo\Http\Url\UrlException;
use Tuxxedo\Http\Url\UrlInterface;
use Tuxxedo\Serializer\SerializerManagerInterface;
use Tuxxedo\Temporal\DurationInterface;

class HttpClientConfigurator implements HttpClientConfiguratorInterface
{
    public private(set) UrlInterface|string|null $baseUrl;

    /**
     * @var HeaderInterface[]
     */
    public private(set) array $headers;

    /**
     * @var array<string, mixed>
     */
    public private(set) array $query;

    /**
     * @var AuthInterface[]
     */
    public private(set) array $auth;

    public private(set) ?HttpRulesInterface $rules;

    /**
     * @var ClientMiddlewareInterface[]
     */
    public private(set) array $middleware;

    public private(set) ?DurationInterface $connectTimeout;

    public private(set) ?DurationInterface $timeout;

    public private(set) ?DurationInterface $idleTimeout;

    public private(set) ?int $maxResponseSize;

    public private(set) ?int $maxDownloadSize;

    public private(set) ?HttpVersion $httpVersion;

    public private(set) ?ProxyInterface $proxy;

    public private(set) ?ClientCertificateInterface $clientCertificate;

    public private(set) ?string $certificateAuthority;

    public private(set) RedirectPolicyInterface $redirects;

    public private(set) ?RetryPolicyInterface $retry;

    public private(set) ?CookieJarInterface $cookieJar;

    public private(set) ?ResponseDecoderInterface $decoder;

    public private(set) bool $skipUnknownKeys;

    public private(set) bool $skipValidation;

    public private(set) bool $bracketQueryArrays;

    public private(set) bool $strictBaseUrl;

    public private(set) int $concurrency;

    /**
     * @var (\Closure(ClientProgressInterface): mixed)|null
     */
    public private(set) ?\Closure $progress;

    public private(set) ?string $userAgent;

    public private(set) bool $exposeEngineVersion;

    public private(set) ?TransportInterface $transport;

    public function __construct(
        private readonly SerializerManagerInterface $serializerManager,
        HttpClientConfigInterface $config,
    ) {
        $this->baseUrl = $config->baseUrl;
        $this->headers = $config->headers;
        $this->query = $config->query;
        $this->auth = $config->auth;
        $this->rules = $config->rules;
        $this->middleware = $config->middleware;
        $this->connectTimeout = $config->connectTimeout;
        $this->timeout = $config->timeout;
        $this->idleTimeout = $config->idleTimeout;
        $this->maxResponseSize = $config->maxResponseSize;
        $this->maxDownloadSize = $config->maxDownloadSize;
        $this->httpVersion = $config->httpVersion;
        $this->proxy = $config->proxy;
        $this->clientCertificate = $config->clientCertificate;
        $this->certificateAuthority = $config->certificateAuthority;
        $this->redirects = $config->redirects;
        $this->retry = $config->retry;
        $this->cookieJar = $config->cookieJar;
        $this->decoder = $config->decoder;
        $this->skipUnknownKeys = $config->skipUnknownKeys;
        $this->skipValidation = $config->skipValidation;
        $this->bracketQueryArrays = $config->bracketQueryArrays;
        $this->strictBaseUrl = $config->strictBaseUrl;
        $this->concurrency = $config->concurrency;
        $this->progress = $config->progress;
        $this->userAgent = $config->userAgent;
        $this->exposeEngineVersion = $config->exposeEngineVersion;
        $this->transport = $config->transport;
    }

    public static function fromConfig(
        ContainerInterface $container,
    ): self {
        return new self(
            serializerManager: $container->resolve(SerializerManagerInterface::class),
            config: $container->resolve(HttpClientConfigInterface::class),
        );
    }

    public function withBaseUrl(
        UrlInterface|string|null $baseUrl,
    ): self {
        $this->baseUrl = $baseUrl;

        return $this;
    }

    public function withHeader(
        HeaderInterface $header,
    ): self {
        $this->headers[] = $header;

        return $this;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function withQuery(
        array $query,
    ): self {
        $this->query = \array_merge(
            $this->query,
            $query,
        );

        return $this;
    }

    public function withAuth(
        AuthInterface $auth,
    ): self {
        $this->auth[] = $auth;

        return $this;
    }

    public function withRules(
        ?HttpRulesInterface $rules,
    ): self {
        $this->rules = $rules;

        return $this;
    }

    public function withMiddleware(
        ClientMiddlewareInterface $middleware,
    ): self {
        $this->middleware[] = $middleware;

        return $this;
    }

    public function withConnectTimeout(
        ?DurationInterface $connectTimeout,
    ): self {
        $this->connectTimeout = $connectTimeout;

        return $this;
    }

    public function withTimeout(
        ?DurationInterface $timeout,
    ): self {
        $this->timeout = $timeout;

        return $this;
    }

    public function withIdleTimeout(
        ?DurationInterface $idleTimeout,
    ): self {
        $this->idleTimeout = $idleTimeout;

        return $this;
    }

    public function withMaxResponseSize(
        ?int $maxResponseSize,
    ): self {
        $this->maxResponseSize = $maxResponseSize;

        return $this;
    }

    public function withMaxDownloadSize(
        ?int $maxDownloadSize,
    ): self {
        $this->maxDownloadSize = $maxDownloadSize;

        return $this;
    }

    public function withHttpVersion(
        ?HttpVersion $httpVersion,
    ): self {
        $this->httpVersion = $httpVersion;

        return $this;
    }

    public function withProxy(
        ?ProxyInterface $proxy,
    ): self {
        $this->proxy = $proxy;

        return $this;
    }

    public function withClientCertificate(
        ?ClientCertificateInterface $clientCertificate,
    ): self {
        $this->clientCertificate = $clientCertificate;

        return $this;
    }

    public function withCertificateAuthority(
        ?string $certificateAuthority,
    ): self {
        $this->certificateAuthority = $certificateAuthority;

        return $this;
    }

    public function withRedirects(
        RedirectPolicyInterface $redirects,
    ): self {
        $this->redirects = $redirects;

        return $this;
    }

    public function withRetry(
        ?RetryPolicyInterface $retry,
    ): self {
        $this->retry = $retry;

        return $this;
    }

    public function withCookieJar(
        ?CookieJarInterface $cookieJar,
    ): self {
        $this->cookieJar = $cookieJar;

        return $this;
    }

    public function withDecoder(
        ?ResponseDecoderInterface $decoder,
    ): self {
        $this->decoder = $decoder;

        return $this;
    }

    public function withSkipUnknownKeys(
        bool $skipUnknownKeys,
    ): self {
        $this->skipUnknownKeys = $skipUnknownKeys;

        return $this;
    }

    public function withSkipValidation(
        bool $skipValidation,
    ): self {
        $this->skipValidation = $skipValidation;

        return $this;
    }

    public function withBracketQueryArrays(
        bool $bracketQueryArrays,
    ): self {
        $this->bracketQueryArrays = $bracketQueryArrays;

        return $this;
    }

    public function withStrictBaseUrl(
        bool $strictBaseUrl,
    ): self {
        $this->strictBaseUrl = $strictBaseUrl;

        return $this;
    }

    public function withConcurrency(
        int $concurrency,
    ): self {
        $this->concurrency = $concurrency;

        return $this;
    }

    /**
     * @param (\Closure(ClientProgressInterface): mixed)|null $progress
     */
    public function withProgress(
        ?\Closure $progress,
    ): self {
        $this->progress = $progress;

        return $this;
    }

    public function withUserAgent(
        ?string $userAgent,
    ): self {
        $this->userAgent = $userAgent;

        return $this;
    }

    public function withExposeEngineVersion(
        bool $exposeEngineVersion,
    ): self {
        $this->exposeEngineVersion = $exposeEngineVersion;

        return $this;
    }

    public function withTransport(
        ?TransportInterface $transport,
    ): self {
        $this->transport = $transport;

        return $this;
    }

    /**
     * @throws HttpClientException
     * @throws UrlException
     */
    public function build(): HttpClientInterface
    {
        return new HttpClient(
            serializerManager: $this->serializerManager,
            baseUrl: $this->baseUrl,
            headers: $this->headers,
            query: $this->query,
            auth: $this->auth,
            rules: $this->rules,
            middleware: $this->middleware,
            connectTimeout: $this->connectTimeout,
            timeout: $this->timeout,
            idleTimeout: $this->idleTimeout,
            maxResponseSize: $this->maxResponseSize,
            maxDownloadSize: $this->maxDownloadSize,
            httpVersion: $this->httpVersion,
            proxy: $this->proxy,
            clientCertificate: $this->clientCertificate,
            certificateAuthority: $this->certificateAuthority,
            redirects: $this->redirects,
            retry: $this->retry,
            cookieJar: $this->cookieJar,
            decoder: $this->decoder,
            skipUnknownKeys: $this->skipUnknownKeys,
            skipValidation: $this->skipValidation,
            bracketQueryArrays: $this->bracketQueryArrays,
            strictBaseUrl: $this->strictBaseUrl,
            concurrency: $this->concurrency,
            progress: $this->progress,
            userAgent: $this->userAgent,
            exposeEngineVersion: $this->exposeEngineVersion,
            transport: $this->transport,
        );
    }
}
