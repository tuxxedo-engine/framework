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

use Tuxxedo\Http\Client\Config\HttpClientConfig;
use Tuxxedo\Http\Client\Config\HttpClientConfigInterface;
use Tuxxedo\Http\Client\RetryPolicy;
use Tuxxedo\Temporal\Duration;

return static fn (): HttpClientConfigInterface => new HttpClientConfig(
    connectTimeout: Duration::fromSeconds(5),
    timeout: Duration::fromSeconds(15),
    retry: new RetryPolicy(
        times: 2,
    ),
    exposeEngineVersion: true,
);
