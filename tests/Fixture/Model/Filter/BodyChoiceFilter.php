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

use Tuxxedo\Database\Query\Statement\WhereStatementInterface;
use Tuxxedo\Model\Filter\FilterInterface;
use Tuxxedo\Model\MetaData\ModelMetaDataInterface;

class BodyChoiceFilter implements FilterInterface
{
    public function __construct(
        private readonly string $first,
        private readonly string $second,
    ) {
    }

    public function apply(
        WhereStatementInterface $query,
        ModelMetaDataInterface $metaData,
        string $qualifier,
    ): void {
        $query->where(
            column: $qualifier . '.body',
            value: $this->first,
        );

        $query->orWhere(
            column: $qualifier . '.body',
            value: $this->second,
        );
    }
}
