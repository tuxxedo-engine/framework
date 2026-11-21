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

namespace Unit\Http\Client;

use PHPUnit\Framework\TestCase;
use Support\Http\Client\CallbackMiddleware;
use Support\Http\Client\ScriptedTransport;
use Support\Serializer\SerializerManagerFactory;
use Tuxxedo\Container\Container;
use Tuxxedo\Http\Client\Auth\BearerAuth;
use Tuxxedo\Http\Client\ClientCertificate;
use Tuxxedo\Http\Client\ClientProgressInterface;
use Tuxxedo\Http\Client\Config\HttpClientConfig;
use Tuxxedo\Http\Client\Config\HttpClientConfigInterface;
use Tuxxedo\Http\Client\Decoder\JsonDecoder;
use Tuxxedo\Http\Client\HttpClientConfigurator;
use Tuxxedo\Http\Client\HttpRules;
use Tuxxedo\Http\Client\MemoryCookieJar;
use Tuxxedo\Http\Client\Proxy;
use Tuxxedo\Http\Client\RedirectPolicy;
use Tuxxedo\Http\Client\Request\ClientRequestInterface;
use Tuxxedo\Http\Client\Response\ClientResponse;
use Tuxxedo\Http\Client\Response\ClientResponseInfo;
use Tuxxedo\Http\Client\RetryPolicy;
use Tuxxedo\Http\Header;
use Tuxxedo\Http\HttpVersion;
use Tuxxedo\Temporal\Duration;

class HttpClientConfiguratorTest extends TestCase
{
    private static function configurator(
        HttpClientConfigInterface $config = new HttpClientConfig(),
    ): HttpClientConfigurator {
        return new HttpClientConfigurator(
            serializerManager: SerializerManagerFactory::create(),
            config: $config,
        );
    }

    private static function response(): ClientResponse
    {
        return new ClientResponse(
            content: '',
            headers: [],
            statusCode: 200,
            info: new ClientResponseInfo(
                [
                    'url' => 'https://api.example/v1/users',
                    'http_code' => 200,
                ],
            ),
            serializerManager: SerializerManagerFactory::create(),
        );
    }

    private static function header(
        ClientRequestInterface $request,
        string $name,
    ): ?string {
        foreach ($request->headers as $header) {
            if ($header->is($name)) {
                return $header->value;
            }
        }

        return null;
    }

    public function testFromConfigReadsConfigFromContainer(): void
    {
        $container = new Container();

        $container->singleton(SerializerManagerFactory::create());
        $container->singleton(
            new HttpClientConfig(
                concurrency: 4,
                userAgent: 'Shop/1.0',
            ),
        );

        $configurator = HttpClientConfigurator::fromConfig($container);

        self::assertSame(4, $configurator->concurrency);
        self::assertSame('Shop/1.0', $configurator->userAgent);
    }

    public function testDefaultsComeFromConfig(): void
    {
        $configurator = self::configurator();

        self::assertNull($configurator->baseUrl);
        self::assertSame(16 * 1024 * 1024, $configurator->maxResponseSize);
        self::assertInstanceOf(RedirectPolicy::class, $configurator->redirects);
        self::assertTrue($configurator->skipUnknownKeys);
        self::assertSame(10, $configurator->concurrency);
        self::assertNull($configurator->transport);
    }

    public function testWithersStoreValuesAndReturnSelf(): void
    {
        $configurator = self::configurator();
        $rules = new HttpRules();
        $connectTimeout = Duration::fromSeconds(3);
        $timeout = Duration::fromSeconds(5);
        $idleTimeout = Duration::fromSeconds(7);
        $proxy = new Proxy('http://proxy.example:8080');
        $clientCertificate = new ClientCertificate('/certs/client.pem');
        $redirects = new RedirectPolicy(
            max: 2,
        );

        $retry = new RetryPolicy();
        $cookieJar = new MemoryCookieJar();
        $decoder = new JsonDecoder();
        $progress = static fn (ClientProgressInterface $progress): bool => true;
        $transport = new ScriptedTransport();

        $result = $configurator
            ->withBaseUrl('https://api.example/')
            ->withRules($rules)
            ->withConnectTimeout($connectTimeout)
            ->withTimeout($timeout)
            ->withIdleTimeout($idleTimeout)
            ->withMaxResponseSize(1024)
            ->withMaxDownloadSize(2048)
            ->withHttpVersion(HttpVersion::V1_1)
            ->withProxy($proxy)
            ->withClientCertificate($clientCertificate)
            ->withCertificateAuthority('/certs/ca.pem')
            ->withRedirects($redirects)
            ->withRetry($retry)
            ->withCookieJar($cookieJar)
            ->withDecoder($decoder)
            ->withSkipUnknownKeys(false)
            ->withSkipValidation(true)
            ->withBracketQueryArrays(false)
            ->withStrictBaseUrl(true)
            ->withConcurrency(4)
            ->withProgress($progress)
            ->withUserAgent('Shop/1.0')
            ->withExposeEngineVersion(true)
            ->withTransport($transport);

        self::assertSame($configurator, $result);
        self::assertSame('https://api.example/', $configurator->baseUrl);
        self::assertSame($rules, $configurator->rules);
        self::assertSame($connectTimeout, $configurator->connectTimeout);
        self::assertSame($timeout, $configurator->timeout);
        self::assertSame($idleTimeout, $configurator->idleTimeout);
        self::assertSame(1024, $configurator->maxResponseSize);
        self::assertSame(2048, $configurator->maxDownloadSize);
        self::assertSame(HttpVersion::V1_1, $configurator->httpVersion);
        self::assertSame($proxy, $configurator->proxy);
        self::assertSame($clientCertificate, $configurator->clientCertificate);
        self::assertSame('/certs/ca.pem', $configurator->certificateAuthority);
        self::assertSame($redirects, $configurator->redirects);
        self::assertSame($retry, $configurator->retry);
        self::assertSame($cookieJar, $configurator->cookieJar);
        self::assertSame($decoder, $configurator->decoder);
        self::assertFalse($configurator->skipUnknownKeys);
        self::assertTrue($configurator->skipValidation);
        self::assertFalse($configurator->bracketQueryArrays);
        self::assertTrue($configurator->strictBaseUrl);
        self::assertSame(4, $configurator->concurrency);
        self::assertSame($progress, $configurator->progress);
        self::assertSame('Shop/1.0', $configurator->userAgent);
        self::assertTrue($configurator->exposeEngineVersion);
        self::assertSame($transport, $configurator->transport);
    }

    public function testWithHeaderAppends(): void
    {
        $first = new Header('X-First', '1');
        $second = new Header('X-Second', '2');

        $configurator = self::configurator(
            config: new HttpClientConfig(
                headers: [
                    $first,
                ],
            ),
        );

        $configurator->withHeader($second);

        self::assertSame(
            [
                $first,
                $second,
            ],
            $configurator->headers,
        );
    }

    public function testWithQueryMerges(): void
    {
        $configurator = self::configurator(
            config: new HttpClientConfig(
                query: [
                    'page' => 1,
                ],
            ),
        );

        $configurator->withQuery(
            [
                'limit' => 20,
            ],
        );

        self::assertSame(
            [
                'page' => 1,
                'limit' => 20,
            ],
            $configurator->query,
        );
    }

    public function testWithAuthAppends(): void
    {
        $first = new BearerAuth('first');
        $second = new BearerAuth('second');
        $configurator = self::configurator();

        $configurator->withAuth($first);
        $configurator->withAuth($second);

        self::assertSame(
            [
                $first,
                $second,
            ],
            $configurator->auth,
        );
    }

    public function testWithMiddlewareAppends(): void
    {
        $first = new CallbackMiddleware(
            static function (ClientRequestInterface $request): \Generator {
                yield $request;
            },
        );

        $second = new CallbackMiddleware(
            static function (ClientRequestInterface $request): \Generator {
                yield $request;
            },
        );

        $configurator = self::configurator();

        $configurator->withMiddleware($first);
        $configurator->withMiddleware($second);

        self::assertSame(
            [
                $first,
                $second,
            ],
            $configurator->middleware,
        );
    }

    public function testBuildAppliesConfiguredState(): void
    {
        $transport = new ScriptedTransport(
            [
                self::response(),
            ],
        );

        $client = self::configurator()
            ->withBaseUrl('https://api.example/v1')
            ->withTimeout(Duration::fromSeconds(5))
            ->withUserAgent('Shop/1.0')
            ->withTransport($transport)
            ->build();

        $client->get('/users');

        self::assertSame(5, $transport->options[0]->timeout->seconds);
        self::assertSame('Shop/1.0', self::header($transport->requests[0], 'User-Agent'));
    }
}
