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

namespace Tuxxedo\Mail\Transport\SmtpMail\Config;

use Tuxxedo\Container\ContainerInterface;
use Tuxxedo\Mail\MailException;
use Tuxxedo\Mail\Transport\MailTransportInterface;
use Tuxxedo\Mail\Transport\SmtpMail\SmtpAuth;
use Tuxxedo\Mail\Transport\SmtpMail\SmtpSocket;
use Tuxxedo\Mail\Transport\SmtpMail\SmtpTls;
use Tuxxedo\Mail\Transport\SmtpMail\SmtpTransport;
use Tuxxedo\Mail\Transport\SmtpMail\SmtpTransportMode;
use Tuxxedo\Mail\Transport\SmtpMail\Xoauth\XoauthTokenProviderInterface;

class SmtpTransportConfig implements SmtpTransportConfigInterface
{
    /**
     * @throws MailException
     */
    public function __construct(
        public readonly string $host = 'localhost',
        public readonly int $port = 587,
        public readonly SmtpTls $tls = SmtpTls::STARTTLS,
        public readonly SmtpAuth $auth = SmtpAuth::NONE,
        public readonly string $username = '',
        #[\SensitiveParameter] public readonly string $password = '',
        public readonly ?XoauthTokenProviderInterface $xoauthTokenProvider = null,
        public readonly int $connectTimeout = 30,
        public readonly int $readTimeout = 30,
        public readonly SmtpTransportMode $mode = SmtpTransportMode::REUSE_CONNECTION,
        public readonly int $reuseLimit = 0,
        public readonly ?string $ehloDomain = null,
        public readonly bool $verifyPeer = true,
        public readonly ?string $caFile = null,
        public readonly ?string $unixSocket = null,
        public readonly bool $allowPlaintextAuth = false,
    ) {
        if ($this->port < 1 || $this->port > 65535) {
            throw MailException::fromInvalidSmtpPort(
                port: $this->port,
            );
        }

        if ($this->connectTimeout < 1) {
            throw MailException::fromInvalidSmtpTimeout(
                option: 'connectTimeout',
                value: $this->connectTimeout,
            );
        }

        if ($this->readTimeout < 1) {
            throw MailException::fromInvalidSmtpTimeout(
                option: 'readTimeout',
                value: $this->readTimeout,
            );
        }

        if ($this->reuseLimit < 0) {
            throw MailException::fromInvalidSmtpReuseLimit(
                value: $this->reuseLimit,
            );
        }
    }

    public function createTransport(
        ContainerInterface $container,
    ): MailTransportInterface {
        return new SmtpTransport(
            config: $this,
            socket: new SmtpSocket(),
        );
    }
}
