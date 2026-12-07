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

namespace Unit\Http\Request;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Support\Http\Request\Context\StubBodyContext;
use Support\Http\Request\Context\StubHeaderContext;
use Support\Http\Request\Context\StubInputContext;
use Support\Http\Request\Context\StubUploadedFilesContext;
use Support\Http\Router\StubDispatchableRoute;
use Support\Serializer\SerializerManagerFactory;
use Tuxxedo\Http\HttpException;
use Tuxxedo\Http\HttpVersion;
use Tuxxedo\Http\InputContext;
use Tuxxedo\Http\Method;
use Tuxxedo\Http\Request\Context\BodyContextInterface;
use Tuxxedo\Http\Request\Context\HeaderContextInterface;
use Tuxxedo\Http\Request\Context\InputContextInterface;
use Tuxxedo\Http\Request\Context\UploadedFilesContextInterface;
use Tuxxedo\Http\Request\Request;
use Tuxxedo\Http\Request\RequestInterface;
use Tuxxedo\Http\Response\ResponseCode;
use Tuxxedo\Router\DispatchableRouteInterface;
use Tuxxedo\Temporal\Instant;

class RequestTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $originalPost;

    /**
     * @var array<string, mixed>
     */
    private array $originalServer;

    protected function setUp(): void
    {
        /** @var array<string, mixed> $post */
        $post = $_POST;

        /** @var array<string, mixed> $server */
        $server = $_SERVER;

        $this->originalPost = $post;
        $this->originalServer = $server;

        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = $this->originalPost;
        $_SERVER = $this->originalServer;
    }

    private function makeRequest(
        ?DispatchableRouteInterface $route = null,
        ?HeaderContextInterface $headers = null,
        ?InputContextInterface $cookies = null,
        ?InputContextInterface $get = null,
        ?InputContextInterface $post = null,
        ?UploadedFilesContextInterface $files = null,
        ?BodyContextInterface $body = null,
        ?Method $method = null,
    ): Request {
        return new Request(
            serializerManager: SerializerManagerFactory::create(),
            route: $route,
            headers: $headers ?? new StubHeaderContext(),
            cookies: $cookies ?? new StubInputContext(),
            get: $get ?? new StubInputContext(),
            post: $post ?? new StubInputContext(),
            files: $files ?? new StubUploadedFilesContext(),
            body: $body ?? new StubBodyContext(),
            method: $method,
        );
    }

    public function testRouteIsUninitializedByDefault(): void
    {
        $request = $this->makeRequest();

        self::assertFalse(isset($request->route));
    }

    public function testRouteIsSetWhenPassedToConstructor(): void
    {
        $route = new StubDispatchableRoute();
        $request = $this->makeRequest(
            route: $route,
        );

        self::assertSame($route, $request->route);
    }

    public function testWithRouteReturnsNewInstance(): void
    {
        $request = $this->makeRequest();

        self::assertNotSame(
            $request,
            $request->withRoute(new StubDispatchableRoute()),
        );
    }

    public function testWithRouteSetsRouteOnNewInstance(): void
    {
        $route = new StubDispatchableRoute();
        $new = $this->makeRequest()->withRoute($route);

        self::assertSame($route, $new->route);
    }

    public function testHasRouteIsFalseByDefault(): void
    {
        self::assertFalse($this->makeRequest()->hasRoute());
    }

    public function testHasRouteIsTrueOnceRouted(): void
    {
        self::assertTrue($this->makeRequest()->withRoute(new StubDispatchableRoute())->hasRoute());
    }

    public function testWithRoutePreservesContexts(): void
    {
        $headers = new StubHeaderContext();
        $cookies = new StubInputContext();
        $get = new StubInputContext();
        $post = new StubInputContext();
        $files = new StubUploadedFilesContext();
        $body = new StubBodyContext();

        $new = $this->makeRequest(
            headers: $headers,
            cookies: $cookies,
            get: $get,
            post: $post,
            files: $files,
            body: $body,
        )->withRoute(
            route: new StubDispatchableRoute(),
        );

        self::assertSame($headers, $new->headers);
        self::assertSame($cookies, $new->cookies);
        self::assertSame($get, $new->get);
        self::assertSame($post, $new->post);
        self::assertSame($files, $new->files);
        self::assertSame($body, $new->body);
    }

    public function testInputWithGetContextReturnsGetContext(): void
    {
        $get = new StubInputContext();
        $request = $this->makeRequest(
            get: $get,
        );

        self::assertSame($get, $request->input(InputContext::GET));
    }

    public function testInputWithPostContextReturnsPostContext(): void
    {
        $post = new StubInputContext();
        $request = $this->makeRequest(
            post: $post,
        );

        self::assertSame($post, $request->input(InputContext::POST));
    }

    public function testInputWithCookieContextReturnsCookiesContext(): void
    {
        $cookies = new StubInputContext();
        $request = $this->makeRequest(
            cookies: $cookies,
        );

        self::assertSame($cookies, $request->input(InputContext::COOKIE));
    }

    /**
     * @return \Generator<array{0: string|null, 1: non-empty-array<string>, 2: string|null}>
     */
    public static function prefersDataProvider(): \Generator
    {
        yield [
            null,
            [
                'text/html',
            ],
            'text/html',
        ];

        yield [
            '*/*',
            [
                'text/html',
                'application/json',
            ],
            'text/html',
        ];

        yield [
            'text/html',
            [
                'text/html',
            ],
            'text/html',
        ];

        yield [
            'TEXT/HTML',
            [
                'text/html',
            ],
            'text/html',
        ];

        yield [
            'text/*',
            [
                'text/html',
                'application/json',
            ],
            'text/html',
        ];

        yield [
            'image/*',
            [
                'text/html',
            ],
            null,
        ];

        yield [
            'text/html;q=0',
            [
                'text/html',
            ],
            null,
        ];

        yield [
            'text/html;q=0.5, application/json;q=0.9',
            [
                'text/html',
                'application/json',
            ],
            'application/json',
        ];

        yield [
            'image/png',
            [
                'text/html',
            ],
            null,
        ];
    }

    /**
     * @param non-empty-array<string> $supported
     */
    #[DataProvider('prefersDataProvider')]
    public function testPrefers(
        ?string $acceptHeader,
        array $supported,
        ?string $expected,
    ): void {
        $headers = $acceptHeader !== null
            ? new StubHeaderContext(
                [
                    'Accept' => $acceptHeader,
                ],
            )
            : new StubHeaderContext();

        self::assertSame($expected, $this->makeRequest(headers: $headers)->prefers(...$supported));
    }

    private function makeRequestWithAcceptHeader(
        ?string $acceptHeader,
    ): Request {
        $headers = $acceptHeader !== null
            ? new StubHeaderContext(
                [
                    'Accept' => $acceptHeader,
                ],
            )
            : new StubHeaderContext();

        return $this->makeRequest(
            headers: $headers,
        );
    }

    public function testAcceptsReturnsTrueWhenNoAcceptHeaderPresent(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader(null)->accepts('application/json'),
        );
    }

    public function testAcceptsReturnsTrueForWildcardAcceptHeader(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader('*/*')->accepts('application/json'),
        );
    }

    public function testAcceptsReturnsTrueForExactMatch(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader('application/json')->accepts('application/json'),
        );
    }

    public function testAcceptsReturnsTrueForTypeWildcardMatch(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader('application/*')->accepts('application/json'),
        );
    }

    public function testAcceptsReturnsFalseForNonMatchingType(): void
    {
        self::assertFalse(
            $this->makeRequestWithAcceptHeader('text/html')->accepts('application/json'),
        );
    }

    public function testAcceptsReturnsFalseWhenWeightedZero(): void
    {
        self::assertFalse(
            $this->makeRequestWithAcceptHeader('application/json;q=0')->accepts('application/json'),
        );
    }

    public function testAcceptsAnyReturnsFalseForZeroArguments(): void
    {
        self::assertFalse(
            $this->makeRequestWithAcceptHeader('*/*')->acceptsAny(),
        );
    }

    public function testAcceptsAnyReturnsTrueWhenAnyMimeMatches(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader('text/html')->acceptsAny('application/json', 'text/html'),
        );
    }

    public function testAcceptsAnyReturnsFalseWhenNoMimesMatch(): void
    {
        self::assertFalse(
            $this->makeRequestWithAcceptHeader('image/png')->acceptsAny('application/json', 'text/html'),
        );
    }

    public function testAcceptsAnyReturnsTrueWhenNoAcceptHeaderPresent(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader(null)->acceptsAny('application/json', 'text/html'),
        );
    }

    public function testAcceptsJsonReturnsTrueForApplicationJson(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader('application/json')->acceptsJson(),
        );
    }

    public function testAcceptsJsonReturnsFalseForOtherType(): void
    {
        self::assertFalse(
            $this->makeRequestWithAcceptHeader('text/html')->acceptsJson(),
        );
    }

    public function testAcceptsHtmlReturnsTrueForTextHtml(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader('text/html')->acceptsHtml(),
        );
    }

    public function testAcceptsHtmlReturnsFalseForOtherType(): void
    {
        self::assertFalse(
            $this->makeRequestWithAcceptHeader('application/json')->acceptsHtml(),
        );
    }

    public function testAcceptsCsvReturnsTrueForTextCsv(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader('text/csv')->acceptsCsv(),
        );
    }

    public function testAcceptsCsvReturnsFalseForOtherType(): void
    {
        self::assertFalse(
            $this->makeRequestWithAcceptHeader('application/json')->acceptsCsv(),
        );
    }

    public function testAcceptsXmlReturnsTrueForApplicationXml(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader('application/xml')->acceptsXml(),
        );
    }

    public function testAcceptsXmlReturnsFalseForOtherType(): void
    {
        self::assertFalse(
            $this->makeRequestWithAcceptHeader('text/html')->acceptsXml(),
        );
    }

    public function testAcceptsTextReturnsTrueForTextPlain(): void
    {
        self::assertTrue(
            $this->makeRequestWithAcceptHeader('text/plain')->acceptsText(),
        );
    }

    public function testAcceptsTextReturnsFalseForOtherType(): void
    {
        self::assertFalse(
            $this->makeRequestWithAcceptHeader('application/json')->acceptsText(),
        );
    }

    public function testIsNotModifiedReturnsFalseWithoutAnyConditionalHeaders(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(),
        );

        self::assertFalse(
            $request->isNotModified(
                etag: 'abc123',
                lastModified: Instant::parse(input: '2026-01-01 00:00:00'),
            ),
        );
    }

    public function testIsNotModifiedReturnsFalseWhenNullArgsProvided(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-None-Match' => '"abc123"',
                ],
            ),
        );

        self::assertFalse($request->isNotModified());
    }

    public function testIsNotModifiedReturnsTrueWhenIfNoneMatchMatchesExactly(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-None-Match' => '"abc123"',
                ],
            ),
        );

        self::assertTrue(
            $request->isNotModified(
                etag: 'abc123',
            ),
        );
    }

    public function testIsNotModifiedReturnsTrueWhenIfNoneMatchIsWildcard(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-None-Match' => '*',
                ],
            ),
        );

        self::assertTrue(
            $request->isNotModified(
                etag: 'anything',
            ),
        );
    }

    public function testIsNotModifiedReturnsTrueWhenEtagInMultiValueList(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-None-Match' => '"foo", "abc123", "bar"',
                ],
            ),
        );

        self::assertTrue(
            $request->isNotModified(
                etag: 'abc123',
            ),
        );
    }

    public function testIsNotModifiedReturnsTrueForWeakIfNoneMatchValue(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-None-Match' => 'W/"abc123"',
                ],
            ),
        );

        self::assertTrue(
            $request->isNotModified(
                etag: 'abc123',
            ),
        );
    }

    public function testIsNotModifiedReturnsFalseWhenEtagNotInList(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-None-Match' => '"foo", "bar"',
                ],
            ),
        );

        self::assertFalse(
            $request->isNotModified(
                etag: 'abc123',
            ),
        );
    }

    public function testIsNotModifiedReturnsFalseWhenIfNoneMatchEntryIsEmpty(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-None-Match' => ', , "xyz"',
                ],
            ),
        );

        self::assertFalse(
            $request->isNotModified(
                etag: 'abc123',
            ),
        );
    }

    public function testIsNotModifiedReturnsTrueWhenIfModifiedSinceIsAtOrAfterLastModified(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-Modified-Since' => 'Sat, 03 Jan 2026 12:00:00 GMT',
                ],
            ),
        );

        self::assertTrue(
            $request->isNotModified(
                lastModified: Instant::parse(input: '2026-01-01 12:00:00'),
            ),
        );
    }

    public function testIsNotModifiedReturnsTrueWhenIfModifiedSinceEqualsLastModified(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-Modified-Since' => 'Thu, 01 Jan 2026 12:00:00 GMT',
                ],
            ),
        );

        self::assertTrue(
            $request->isNotModified(
                lastModified: Instant::parse(input: '2026-01-01 12:00:00'),
            ),
        );
    }

    public function testIsNotModifiedReturnsFalseWhenIfModifiedSinceIsBeforeLastModified(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-Modified-Since' => 'Thu, 01 Jan 2026 00:00:00 GMT',
                ],
            ),
        );

        self::assertFalse(
            $request->isNotModified(
                lastModified: Instant::parse(input: '2026-01-02 00:00:00'),
            ),
        );
    }

    public function testIsNotModifiedReturnsFalseWhenIfModifiedSinceIsMalformed(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-Modified-Since' => 'not a real date',
                ],
            ),
        );

        self::assertFalse(
            $request->isNotModified(
                lastModified: Instant::parse(input: '2026-01-01'),
            ),
        );
    }

    public function testIsNotModifiedPrefersIfNoneMatchOverIfModifiedSince(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-None-Match' => '"different"',
                    'If-Modified-Since' => 'Sat, 03 Jan 2026 12:00:00 GMT',
                ],
            ),
        );

        self::assertFalse(
            $request->isNotModified(
                etag: 'abc123',
                lastModified: Instant::parse(input: '2026-01-01 12:00:00'),
            ),
        );
    }

    public function testIsNotModifiedFallsBackToLastModifiedWhenEtagAbsent(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-Modified-Since' => 'Sat, 03 Jan 2026 12:00:00 GMT',
                ],
            ),
        );

        self::assertTrue(
            $request->isNotModified(
                etag: 'abc123',
                lastModified: Instant::parse(input: '2026-01-01 12:00:00'),
            ),
        );
    }

    public function testIsModifiedIsInverseOfIsNotModified(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    'If-None-Match' => '"abc123"',
                ],
            ),
        );

        self::assertFalse(
            $request->isModified(
                etag: 'abc123',
            ),
        );
    }

    public function testIsModifiedReturnsTrueWhenNoConditionalHeadersPresent(): void
    {
        $request = $this->makeRequest(
            headers: new StubHeaderContext(),
        );

        self::assertTrue(
            $request->isModified(
                etag: 'abc123',
            ),
        );
    }

    public function testConstructorAcceptsMethodAsString(): void
    {
        $request = new Request(
            serializerManager: SerializerManagerFactory::create(),
            headers: new StubHeaderContext(),
            cookies: new StubInputContext(),
            get: new StubInputContext(),
            post: new StubInputContext(),
            files: new StubUploadedFilesContext(),
            body: new StubBodyContext(),
            method: 'POST',
        );

        self::assertSame(Method::POST, $request->method);
    }

    public function testHydrateQueryBodyDoesNotTouchPostForNonQueryMethod(): void
    {
        $_POST = [
            'existing' => 'value',
        ];

        new Request(
            serializerManager: SerializerManagerFactory::create(),
            headers: new StubHeaderContext(),
            cookies: new StubInputContext(),
            get: new StubInputContext(),
            post: new StubInputContext(),
            files: new StubUploadedFilesContext(),
            body: new StubBodyContext(),
            method: Method::POST,
        );

        self::assertSame(
            [
                'existing' => 'value',
            ],
            $_POST,
        );
    }

    public function testHydrateQueryBodyDoesNotTouchPostWhenContentTypeIsMissing(): void
    {
        $_POST = [
            'existing' => 'value',
        ];

        unset($_SERVER['CONTENT_TYPE'], $_SERVER['HTTP_CONTENT_TYPE']);

        new Request(
            serializerManager: SerializerManagerFactory::create(),
            headers: new StubHeaderContext(),
            cookies: new StubInputContext(),
            get: new StubInputContext(),
            post: new StubInputContext(),
            files: new StubUploadedFilesContext(),
            body: new StubBodyContext(),
            method: Method::QUERY,
        );

        self::assertSame(
            [
                'existing' => 'value',
            ],
            $_POST,
        );
    }

    public function testHydrateQueryBodyDoesNotTouchPostForNonFormContentType(): void
    {
        $_POST = [
            'existing' => 'value',
        ];

        $_SERVER['CONTENT_TYPE'] = 'application/json';

        new Request(
            serializerManager: SerializerManagerFactory::create(),
            headers: new StubHeaderContext(),
            cookies: new StubInputContext(),
            get: new StubInputContext(),
            post: new StubInputContext(),
            files: new StubUploadedFilesContext(),
            body: new StubBodyContext(),
            method: Method::QUERY,
        );

        self::assertSame(
            [
                'existing' => 'value',
            ],
            $_POST,
        );
    }

    public function testHydrateQueryBodyDoesNotTouchPostWhenBodyIsEmpty(): void
    {
        $_POST = [
            'existing' => 'value',
        ];

        $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';

        new Request(
            serializerManager: SerializerManagerFactory::create(),
            headers: new StubHeaderContext(),
            cookies: new StubInputContext(),
            get: new StubInputContext(),
            post: new StubInputContext(),
            files: new StubUploadedFilesContext(),
            body: new StubBodyContext(),
            method: Method::QUERY,
        );

        self::assertSame(
            [
                'existing' => 'value',
            ],
            $_POST,
        );
    }

    public function testHydrateQueryBodyAcceptsHttpContentTypeFallback(): void
    {
        $_POST = [
            'existing' => 'value',
        ];

        unset($_SERVER['CONTENT_TYPE']);

        $_SERVER['HTTP_CONTENT_TYPE'] = 'application/json';

        new Request(
            serializerManager: SerializerManagerFactory::create(),
            headers: new StubHeaderContext(),
            cookies: new StubInputContext(),
            get: new StubInputContext(),
            post: new StubInputContext(),
            files: new StubUploadedFilesContext(),
            body: new StubBodyContext(),
            method: Method::QUERY,
        );

        self::assertSame(
            [
                'existing' => 'value',
            ],
            $_POST,
        );
    }

    public function testConstructorUsesRequestUriAsGiven(): void
    {
        $previous = $_SERVER;
        $_SERVER['REQUEST_URI'] = '/articles?id=42';

        try {
            $request = new Request(
                serializerManager: SerializerManagerFactory::create(),
                headers: new StubHeaderContext(),
                cookies: new StubInputContext(),
                get: new StubInputContext(),
                post: new StubInputContext(),
                files: new StubUploadedFilesContext(),
                body: new StubBodyContext(),
                queryString: 'id=42',
            );

            self::assertSame('/articles?id=42', $request->uri);
        } finally {
            $_SERVER = $previous;
        }
    }

    public function testConstructorParsesProtocolVersionFromServerProtocol(): void
    {
        $previous = $_SERVER;
        $_SERVER['SERVER_PROTOCOL'] = 'HTTP/2.0';

        try {
            $request = new Request(
                serializerManager: SerializerManagerFactory::create(),
                headers: new StubHeaderContext(),
                cookies: new StubInputContext(),
                get: new StubInputContext(),
                post: new StubInputContext(),
                files: new StubUploadedFilesContext(),
                body: new StubBodyContext(),
            );

            self::assertSame(HttpVersion::V2_0, $request->protocolVersion);
        } finally {
            $_SERVER = $previous;
        }
    }

    public function testConstructorFallsBackToHttp11WhenServerProtocolIsUnparseable(): void
    {
        $previous = $_SERVER;
        $_SERVER['SERVER_PROTOCOL'] = 'HTTP/9999';

        try {
            $request = new Request(
                serializerManager: SerializerManagerFactory::create(),
                headers: new StubHeaderContext(),
                cookies: new StubInputContext(),
                get: new StubInputContext(),
                post: new StubInputContext(),
                files: new StubUploadedFilesContext(),
                body: new StubBodyContext(),
            );

            self::assertSame(HttpVersion::V1_1, $request->protocolVersion);
        } finally {
            $_SERVER = $previous;
        }
    }

    public function testConstructorReadsPortFromServerPortWhenPresent(): void
    {
        $previous = $_SERVER;
        $_SERVER['SERVER_PORT'] = '8443';

        try {
            $request = new Request(
                serializerManager: SerializerManagerFactory::create(),
                headers: new StubHeaderContext(),
                cookies: new StubInputContext(),
                get: new StubInputContext(),
                post: new StubInputContext(),
                files: new StubUploadedFilesContext(),
                body: new StubBodyContext(),
            );

            self::assertSame(8443, $request->port);
        } finally {
            $_SERVER = $previous;
        }
    }

    public function testWithMethodAcceptsMethodEnum(): void
    {
        $request = $this->makeRequest();
        $updated = $request->withMethod(Method::POST);

        self::assertNotSame($request, $updated);
        self::assertSame(Method::POST, $updated->method);
    }

    public function testWithMethodAcceptsStringAndConverts(): void
    {
        $request = $this->makeRequest();
        $updated = $request->withMethod('DELETE');

        self::assertSame(Method::DELETE, $updated->method);
    }

    public function testWithPathReturnsNewInstanceWithUpdatedPath(): void
    {
        $request = $this->makeRequest();
        $updated = $request->withPath('/rewritten');

        self::assertNotSame($request, $updated);
        self::assertSame('/rewritten', $updated->path);
    }

    public function testWithUriReturnsNewInstanceWithUpdatedUri(): void
    {
        $request = $this->makeRequest();
        $updated = $request->withUri('/rewritten?token=abc');

        self::assertNotSame($request, $updated);
        self::assertSame('/rewritten?token=abc', $updated->uri);
    }

    public function testWithQueryStringReturnsNewInstanceWithUpdatedQueryString(): void
    {
        $request = $this->makeRequest();
        $updated = $request->withQueryString('foo=bar&baz=qux');

        self::assertNotSame($request, $updated);
        self::assertSame('foo=bar&baz=qux', $updated->queryString);
    }

    public function testWithProtocolVersionReturnsNewInstanceWithUpdatedProtocolVersion(): void
    {
        $request = $this->makeRequest();
        $updated = $request->withProtocolVersion(HttpVersion::V2_0);

        self::assertNotSame($request, $updated);
        self::assertSame(HttpVersion::V2_0, $updated->protocolVersion);
    }

    public function testWithHttpsReturnsNewInstanceWithUpdatedHttps(): void
    {
        $request = $this->makeRequest();
        $updated = $request->withHttps(true);

        self::assertNotSame($request, $updated);
        self::assertTrue($updated->https);
    }

    public function testWithHostReturnsNewInstanceWithUpdatedHost(): void
    {
        $request = $this->makeRequest();
        $updated = $request->withHost('example.com');

        self::assertNotSame($request, $updated);
        self::assertSame('example.com', $updated->host);
    }

    public function testWithPortReturnsNewInstanceWithUpdatedPort(): void
    {
        $request = $this->makeRequest();
        $updated = $request->withPort(8443);

        self::assertNotSame($request, $updated);
        self::assertSame(8443, $updated->port);
    }

    public function testWithIpAddressReturnsNewInstanceWithUpdatedIpAddress(): void
    {
        $request = $this->makeRequest();
        $updated = $request->withIpAddress('203.0.113.42');

        self::assertNotSame($request, $updated);
        self::assertSame('203.0.113.42', $updated->ipAddress);
    }

    /**
     * @return \Generator<array{0: Method, 1: \Closure(RequestInterface): bool}>
     */
    public static function isMethodDataProvider(): \Generator
    {
        yield [
            Method::GET,
            static fn (RequestInterface $request): bool => $request->isGet(),
        ];

        yield [
            Method::HEAD,
            static fn (RequestInterface $request): bool => $request->isHead(),
        ];

        yield [
            Method::POST,
            static fn (RequestInterface $request): bool => $request->isPost(),
        ];

        yield [
            Method::PUT,
            static fn (RequestInterface $request): bool => $request->isPut(),
        ];

        yield [
            Method::DELETE,
            static fn (RequestInterface $request): bool => $request->isDelete(),
        ];

        yield [
            Method::CONNECT,
            static fn (RequestInterface $request): bool => $request->isConnect(),
        ];

        yield [
            Method::OPTIONS,
            static fn (RequestInterface $request): bool => $request->isOptions(),
        ];

        yield [
            Method::TRACE,
            static fn (RequestInterface $request): bool => $request->isTrace(),
        ];

        yield [
            Method::PATCH,
            static fn (RequestInterface $request): bool => $request->isPatch(),
        ];

        yield [
            Method::QUERY,
            static fn (RequestInterface $request): bool => $request->isQuery(),
        ];
    }

    /**
     * @param \Closure(RequestInterface): bool $testable
     */
    #[DataProvider('isMethodDataProvider')]
    public function testIsMethods(
        Method $method,
        \Closure $testable,
    ): void {
        $request = $this->makeRequest(
            method: $method,
        );

        self::assertTrue($testable($request));
    }

    public function testPreferredLanguagesReturnsEmptyArrayWhenHeaderMissing(): void
    {
        self::assertSame(
            [],
            $this->makeRequest()->preferredLanguages,
        );
    }

    public function testPreferredLanguagesReturnsEmptyArrayWhenHeaderEmpty(): void
    {
        self::assertSame(
            [],
            $this->makeRequestWithHeader('Accept-Language', '')->preferredLanguages,
        );
    }

    public function testPreferredLanguagesReturnsSingleLanguageWhenOnePresent(): void
    {
        self::assertSame(
            [
                'da-DK',
            ],
            $this->makeRequestWithHeader('Accept-Language', 'da-DK')->preferredLanguages,
        );
    }

    public function testPreferredLanguagesPreservesPositionOrderForEqualWeights(): void
    {
        self::assertSame(
            [
                'da',
                'sv',
                'nb',
            ],
            $this->makeRequestWithHeader('Accept-Language', 'da, sv, nb')->preferredLanguages,
        );
    }

    public function testPreferredLanguagesOrdersByWeightDescending(): void
    {
        self::assertSame(
            [
                'nb',
                'sv',
                'da',
            ],
            $this->makeRequestWithHeader('Accept-Language', 'da;q=0.5, sv;q=0.9, nb')->preferredLanguages,
        );
    }

    public function testPreferredLanguagesExcludesNotAcceptableLanguages(): void
    {
        self::assertSame(
            [
                'nb',
                'sv',
            ],
            $this->makeRequestWithHeader('Accept-Language', 'da;q=0, sv;q=0.5, nb')->preferredLanguages,
        );
    }

    public function testPreferredLanguagesReturnsSameResultOnRepeatedReads(): void
    {
        $request = $this->makeRequestWithHeader('Accept-Language', 'da, sv');

        self::assertSame(
            $request->preferredLanguages,
            $request->preferredLanguages,
        );
    }

    public function testPreferredLanguageReturnsNullWhenHeaderMissing(): void
    {
        self::assertNull(
            $this->makeRequest()->preferredLanguage,
        );
    }

    public function testPreferredLanguageReturnsNullWhenHeaderEmpty(): void
    {
        self::assertNull(
            $this->makeRequestWithHeader('Accept-Language', '')->preferredLanguage,
        );
    }

    public function testPreferredLanguageReturnsOnlyLanguageWhenOnePresent(): void
    {
        self::assertSame(
            'da-DK',
            $this->makeRequestWithHeader('Accept-Language', 'da-DK')->preferredLanguage,
        );
    }

    public function testPreferredLanguageReturnsTopWeightedLanguage(): void
    {
        self::assertSame(
            'nb',
            $this->makeRequestWithHeader('Accept-Language', 'da;q=0.5, sv;q=0.9, nb')->preferredLanguage,
        );
    }

    public function testUserAgentReturnsUserAgentHeader(): void
    {
        self::assertSame(
            'Mozilla/5.0 (X11; Linux x86_64) TuxedoTest/1.0',
            $this->makeRequestWithHeader('User-Agent', 'Mozilla/5.0 (X11; Linux x86_64) TuxedoTest/1.0')->userAgent,
        );
    }

    public function testUserAgentReturnsEmptyStringWhenHeaderMissing(): void
    {
        self::assertSame(
            '',
            $this->makeRequest()->userAgent,
        );
    }

    private function makeRequestWithHeader(
        string $name,
        string $value,
    ): Request {
        return $this->makeRequest(
            headers: new StubHeaderContext(
                [
                    $name => $value,
                ],
            ),
        );
    }

    public function testConstructorRejectsUnknownRequestMethodWithNotImplemented(): void
    {
        $previous = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'PROPFIND';

        try {
            new Request(
                serializerManager: SerializerManagerFactory::create(),
                headers: new StubHeaderContext(),
                cookies: new StubInputContext(),
                get: new StubInputContext(),
                post: new StubInputContext(),
                files: new StubUploadedFilesContext(),
                body: new StubBodyContext(),
            );

            self::fail('Expected HttpException');
        } catch (HttpException $exception) {
            self::assertSame(ResponseCode::NOT_IMPLEMENTED, $exception->responseCode);
        } finally {
            $_SERVER = $previous;
        }
    }

    public function testConstructorDefaultsToGetWithoutRequestMethod(): void
    {
        $previous = $_SERVER;
        unset($_SERVER['REQUEST_METHOD']);

        try {
            $request = new Request(
                serializerManager: SerializerManagerFactory::create(),
                headers: new StubHeaderContext(),
                cookies: new StubInputContext(),
                get: new StubInputContext(),
                post: new StubInputContext(),
                files: new StubUploadedFilesContext(),
                body: new StubBodyContext(),
            );

            self::assertSame(Method::GET, $request->method);
        } finally {
            $_SERVER = $previous;
        }
    }
}
