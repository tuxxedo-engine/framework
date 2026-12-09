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

namespace Fixture\Model\Filter;

use Fixture\Model\PostStatus;
use Tuxxedo\Database\Query\Statement\WhereStatementInterface;
use Tuxxedo\Model\Filter\FilterInterface;
use Tuxxedo\Model\MetaData\ModelMetaDataInterface;

class PostStatusFilter implements FilterInterface
{
    public function __construct(
        private readonly PostStatus $status,
    ) {
    }

    public function apply(
        WhereStatementInterface $query,
        ModelMetaDataInterface $metaData,
        string $qualifier,
    ): void {
        $query->where(
            column: $qualifier . '.status',
            value: $this->status->value,
        );
    }
}
