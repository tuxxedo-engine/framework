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
use Tuxxedo\Model\Attribute\Column\BigInteger;
use Tuxxedo\Model\Attribute\Column\DateTime;
use Tuxxedo\Model\Attribute\Column\Decimal;
use Tuxxedo\Model\Attribute\Column\Enumeration;
use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Column\Text;
use Tuxxedo\Model\Attribute\Column\Varchar;
use Tuxxedo\Model\Attribute\Filter;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Temporal\InstantInterface;

#[Table(name: 'posts')]
#[Filter(
    filter: PostStatusFilter::class,
    arguments: [
        'status' => PostStatus::PUBLISHED,
    ],
)]
class FilteredPost
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[Integer(name: 'user_id')]
    public int $userId = 0;

    #[Varchar(length: 255)]
    public string $title = '';

    #[Text]
    public string $body = '';

    #[Enumeration(enum: PostStatus::class)]
    public PostStatus $status = PostStatus::DRAFT;

    #[DateTime]
    public ?InstantInterface $publishedAt = null;

    #[BigInteger]
    public int $viewCount = 0;

    #[Decimal(precision: 10, scale: 2)]
    public string $rating = '0.00';
}
