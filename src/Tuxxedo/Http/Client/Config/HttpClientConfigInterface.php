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

use Tuxxedo\Container\DefaultImplementation;
use Tuxxedo\Container\Lifecycle;
use Tuxxedo\Http\Client\Auth\AuthInterface;
use Tuxxedo\Http\Client\ClientCertificateInterface;
use Tuxxedo\Http\Client\ClientMiddlewareInterface;
use Tuxxedo\Http\Client\ClientProgressInterface;
use Tuxxedo\Http\Client\CookieJarInterface;
use Tuxxedo\Http\Client\Decoder\ResponseDecoderInterface;
use Tuxxedo\Http\Client\HttpRulesInterface;
use Tuxxedo\Http\Client\ProxyInterface;
use Tuxxedo\Http\Client\RedirectPolicyInterface;
use Tuxxedo\Http\Client\RetryPolicyInterface;
use Tuxxedo\Http\Client\Transport\TransportInterface;
use Tuxxedo\Http\HeaderInterface;
use Tuxxedo\Http\HttpVersion;
use Tuxxedo\Http\Url\UrlInterface;
use Tuxxedo\Temporal\DurationInterface;

#[DefaultImplementation(class: HttpClientConfig::class, lifecycle: Lifecycle::SINGLETON)]
interface HttpClientConfigInterface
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
}
