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

namespace Tuxxedo\Http\Request;

use Tuxxedo\Http\HttpException;
use Tuxxedo\Http\HttpVersion;
use Tuxxedo\Http\InputContext;
use Tuxxedo\Http\Method;
use Tuxxedo\Http\Request\Context\BodyContextInterface;
use Tuxxedo\Http\Request\Context\EnvironmentBodyContext;
use Tuxxedo\Http\Request\Context\EnvironmentHeaderContext;
use Tuxxedo\Http\Request\Context\EnvironmentInputContext;
use Tuxxedo\Http\Request\Context\EnvironmentUploadedFilesContext;
use Tuxxedo\Http\Request\Context\HeaderContextInterface;
use Tuxxedo\Http\Request\Context\InputContextInterface;
use Tuxxedo\Http\Request\Context\UploadedFilesContextInterface;
use Tuxxedo\Http\WeightedHeader;
use Tuxxedo\Router\DispatchableRouteInterface;
use Tuxxedo\Serializer\SerializerManagerInterface;
use Tuxxedo\Temporal\ClockInterface;
use Tuxxedo\Temporal\InstantInterface;
use Tuxxedo\Temporal\SystemClock;

class Request implements RequestInterface
{
    public private(set) DispatchableRouteInterface $route;

    public readonly Method $method;
    public readonly string $queryString;
    public readonly string $path;
    public readonly string $uri;
    public readonly HttpVersion $protocolVersion;
    public readonly bool $https;
    public readonly string $host;
    public readonly int $port;
    public readonly string $ipAddress;

    public readonly InstantInterface $receivedAt;

    public ?string $preferredLanguage {
        get {
            return $this->preferredLanguages[0] ?? null;
        }
    }

    /**
     * @var string[]|null
     */
    private ?array $preferredLanguagesCache = null;

    public array $preferredLanguages {
        get {
            if ($this->preferredLanguagesCache === null) {
                $header = $this->headers->has('Accept-Language')
                    ? $this->headers->string('Accept-Language')
                    : '';

                if ($header === '') {
                    return [];
                }

                $this->preferredLanguagesCache = (new WeightedHeader('Accept-Language', $header))->getWeightedOrder();
            }

            return $this->preferredLanguagesCache;
        }
    }

    public string $userAgent {
        get {
            return $this->headers->has('User-Agent')
                ? $this->headers->string('User-Agent')
                : '';
        }
    }

    public readonly InputContextInterface $cookies;
    public readonly InputContextInterface $get;
    public readonly InputContextInterface $post;
    public readonly BodyContextInterface $body;

    /**
     * @throws HttpException
     */
    public function __construct(
        SerializerManagerInterface $serializerManager,
        ?DispatchableRouteInterface $route = null,
        public readonly HeaderContextInterface $headers = new EnvironmentHeaderContext(),
        ?InputContextInterface $cookies = null,
        ?InputContextInterface $get = null,
        ?InputContextInterface $post = null,
        public readonly UploadedFilesContextInterface $files = new EnvironmentUploadedFilesContext(),
        ?BodyContextInterface $body = null,
        Method|string|null $method = null,
        ?string $path = null,
        ?string $uri = null,
        ?string $queryString = null,
        ?HttpVersion $protocolVersion = null,
        ?bool $https = null,
        ?string $host = null,
        ?int $port = null,
        ?string $ipAddress = null,
        ?InstantInterface $receivedAt = null,
        ?ClockInterface $clock = null,
    ) {
        $this->cookies = $cookies ?? new EnvironmentInputContext(
            inputContext: InputContext::COOKIE,
            serializerManager: $serializerManager,
        );

        $this->get = $get ?? new EnvironmentInputContext(
            inputContext: InputContext::GET,
            serializerManager: $serializerManager,
        );

        $this->post = $post ?? new EnvironmentInputContext(
            inputContext: InputContext::POST,
            serializerManager: $serializerManager,
        );

        $this->body = $body ?? new EnvironmentBodyContext($serializerManager);

        if ($route !== null) {
            $this->route = $route;
        }

        $this->receivedAt = $receivedAt ?? ($clock ?? new SystemClock())->now();

        if (\is_string($method)) {
            $method = Method::from($method);
        }

        $this->method = $method ?? self::detectMethod();

        if ($this->method === Method::QUERY) {
            $this->hydrateQueryBody();
        }

        $this->queryString = $queryString ?? self::detectQueryString();
        $this->path = $path ?? self::detectPath();
        $this->uri = $uri ?? self::detectUri();
        $this->protocolVersion = $protocolVersion ?? self::detectProtocolVersion();
        $this->https = $https ?? self::detectHttps();
        $this->host = $host ?? self::detectHost();
        $this->port = $port ?? self::detectPort();
        $this->ipAddress = $ipAddress ?? self::detectIpAddress();
    }

    /**
     * @throws HttpException
     */
    private static function detectMethod(): Method
    {
        /** @var string|null $method */
        $method = $_SERVER['REQUEST_METHOD'] ?? null;

        if ($method === null || $method === '') {
            return Method::GET;
        }

        return Method::tryFrom($method) ?? throw HttpException::fromNotImplemented();
    }

    private function hydrateQueryBody(): void
    {
        /** @var string $contentType */
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';

        if (!\str_starts_with(\strtolower($contentType), 'application/x-www-form-urlencoded')) {
            return;
        }

        $raw = @\file_get_contents('php://input');

        if ($raw === false || $raw === '') {
            return;
        }

        $parsed = [];
        \parse_str($raw, $parsed);

        $_POST = $parsed;
    }

    private static function detectPath(): string
    {
        /** @var string */
        return $_SERVER['PATH_INFO'] ?? '/';
    }

    private static function detectUri(): string
    {
        /** @var string */
        return $_SERVER['REQUEST_URI'] ?? '/';
    }

    private static function detectQueryString(): string
    {
        /** @var string */
        return $_SERVER['QUERY_STRING'] ?? '';
    }

    private static function detectProtocolVersion(): HttpVersion
    {
        /** @var string|null $protocol */
        $protocol = $_SERVER['SERVER_PROTOCOL'] ?? null;

        return $protocol !== null
            ? (HttpVersion::tryFrom($protocol) ?? HttpVersion::V1_1)
            : HttpVersion::V1_1;
    }

    private static function detectHttps(): bool
    {
        return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }

    private static function detectHost(): string
    {
        /** @var string */
        return $_SERVER['SERVER_NAME'] ?? 'localhost';
    }

    private static function detectPort(): int
    {
        /** @var string|null $port */
        $port = $_SERVER['SERVER_PORT'] ?? null;

        if ($port === null) {
            return 80;
        }

        return (int) $port;
    }

    private static function detectIpAddress(): string
    {
        /** @var string */
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    public function withRoute(
        DispatchableRouteInterface $route,
    ): static {
        return clone (
            $this,
            [
                'route' => $route,
            ],
        );
    }

    public function withMethod(
        Method|string $method,
    ): static {
        if (!$method instanceof Method) {
            $method = Method::from($method);
        }

        return clone (
            $this,
            [
                'method' => $method,
            ],
        );
    }

    public function withPath(
        string $path,
    ): static {
        return clone (
            $this,
            [
                'path' => $path,
            ],
        );
    }

    public function withUri(
        string $uri,
    ): static {
        return clone (
            $this,
            [
                'uri' => $uri,
            ],
        );
    }

    public function withQueryString(
        string $queryString,
    ): static {
        return clone (
            $this,
            [
                'queryString' => $queryString,
            ],
        );
    }

    public function withProtocolVersion(
        HttpVersion $protocolVersion,
    ): static {
        return clone (
            $this,
            [
                'protocolVersion' => $protocolVersion,
            ],
        );
    }

    public function withHttps(
        bool $https,
    ): static {
        return clone (
            $this,
            [
                'https' => $https,
            ],
        );
    }

    public function withHost(
        string $host,
    ): static {
        return clone (
            $this,
            [
                'host' => $host,
            ],
        );
    }

    public function withPort(
        int $port,
    ): static {
        return clone (
            $this,
            [
                'port' => $port,
            ],
        );
    }

    public function withIpAddress(
        string $ipAddress,
    ): static {
        return clone (
            $this,
            [
                'ipAddress' => $ipAddress,
            ],
        );
    }

    public function input(
        InputContext $context,
    ): InputContextInterface {
        return match ($context) { // @codeCoverageIgnore
            InputContext::GET => $this->get,
            InputContext::POST => $this->post,
            InputContext::COOKIE => $this->cookies,
        };
    }

    public function prefers(
        string ...$supported,
    ): ?string {
        if (!$this->headers->has('Accept')) {
            return $supported[0] ?? null;
        }

        foreach ($this->headers->getWeighted('Accept')->getWeightedPairs() as $pair) {
            if ($pair->weight === 0.0) {
                continue;
            }

            $match = $this->matchNegotiation($pair->value, $supported);

            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /**
     * @param string[] $supported
     */
    private function matchNegotiation(
        string $clientType,
        array $supported,
    ): ?string {
        if ($clientType === '*/*') {
            return $supported[0] ?? null;
        }

        [$clientMime, $clientSubtype] = $this->splitNegotiationType($clientType);

        foreach ($supported as $type) {
            if (\strcasecmp($type, $clientType) === 0) {
                return $type;
            }
        }

        if ($clientSubtype === '*') {
            foreach ($supported as $type) {
                [$mime,] = $this->splitNegotiationType($type);

                if (\strcasecmp($mime, $clientMime) === 0) {
                    return $type;
                }
            }
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitNegotiationType(string $type): array
    {
        $parts = \explode('/', $type, 2);

        return [
            $parts[0],
            $parts[1] ?? '*',
        ];
    }

    public function accepts(
        string $mimeType,
    ): bool {
        return $this->prefers($mimeType) !== null;
    }

    public function acceptsAny(
        string ...$mimeTypes,
    ): bool {
        if (\sizeof($mimeTypes) === 0) {
            return false;
        }

        return $this->prefers(...$mimeTypes) !== null;
    }

    public function acceptsJson(): bool
    {
        return $this->accepts('application/json');
    }

    public function acceptsHtml(): bool
    {
        return $this->accepts('text/html');
    }

    public function acceptsCsv(): bool
    {
        return $this->accepts('text/csv');
    }

    public function acceptsXml(): bool
    {
        return $this->accepts('application/xml');
    }

    public function acceptsText(): bool
    {
        return $this->accepts('text/plain');
    }

    public function isModified(
        ?string $etag = null,
        ?InstantInterface $lastModified = null,
    ): bool {
        return !$this->isNotModified(
            etag: $etag,
            lastModified: $lastModified,
        );
    }

    public function isNotModified(
        ?string $etag = null,
        ?InstantInterface $lastModified = null,
    ): bool {
        if ($etag !== null && $this->headers->has('If-None-Match')) {
            return $this->matchesIfNoneMatch($etag);
        }

        if ($lastModified !== null && $this->headers->has('If-Modified-Since')) {
            return $this->matchesIfModifiedSince($lastModified);
        }

        return false;
    }

    private function matchesIfNoneMatch(
        string $etag,
    ): bool {
        $value = $this->headers->string('If-None-Match');

        if (\trim($value) === '*') {
            return true;
        }

        $target = $this->normalizeEtag($etag);

        foreach (\explode(',', $value) as $candidate) {
            $candidate = \trim($candidate);

            if ($candidate === '') {
                continue;
            }

            if ($this->normalizeEtag($candidate) === $target) {
                return true;
            }
        }

        return false;
    }

    private function matchesIfModifiedSince(
        InstantInterface $lastModified,
    ): bool {
        $value = $this->headers->string('If-Modified-Since');
        $clientTime = \DateTimeImmutable::createFromFormat('D, d M Y H:i:s \G\M\T', $value);

        if ($clientTime === false) {
            return false;
        }

        return $lastModified->toUnixTimestamp() <= $clientTime->getTimestamp();
    }

    private function normalizeEtag(
        string $etag,
    ): string {
        if (\str_starts_with($etag, 'W/')) {
            $etag = \substr($etag, 2);
        }

        if (\strlen($etag) >= 2 && $etag[0] === '"' && $etag[-1] === '"') {
            $etag = \substr($etag, 1, -1);
        }

        return $etag;
    }

    public function isGet(): bool
    {
        return $this->method === Method::GET;
    }

    public function isHead(): bool
    {
        return $this->method === Method::HEAD;
    }

    public function isPost(): bool
    {
        return $this->method === Method::POST;
    }

    public function isPut(): bool
    {
        return $this->method === Method::PUT;
    }

    public function isDelete(): bool
    {
        return $this->method === Method::DELETE;
    }

    public function isConnect(): bool
    {
        return $this->method === Method::CONNECT;
    }

    public function isOptions(): bool
    {
        return $this->method === Method::OPTIONS;
    }

    public function isTrace(): bool
    {
        return $this->method === Method::TRACE;
    }

    public function isPatch(): bool
    {
        return $this->method === Method::PATCH;
    }

    public function isQuery(): bool
    {
        return $this->method === Method::QUERY;
    }

    public function hasRoute(): bool
    {
        return isset($this->route);
    }
}
