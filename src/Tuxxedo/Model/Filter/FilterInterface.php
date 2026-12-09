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

namespace Tuxxedo\Model\Filter;

use Tuxxedo\Database\Query\Statement\WhereStatementInterface;
use Tuxxedo\Model\MetaData\ModelMetaDataInterface;

interface FilterInterface
{
    public function apply(
        WhereStatementInterface $query,
        ModelMetaDataInterface $metaData,
        string $qualifier,
    ): void;
}
