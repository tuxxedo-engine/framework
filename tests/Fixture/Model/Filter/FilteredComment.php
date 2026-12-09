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

use Tuxxedo\Model\Attribute\Column\CreatedAt;
use Tuxxedo\Model\Attribute\Column\DeletedAt;
use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Column\Text;
use Tuxxedo\Model\Attribute\Filter;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Temporal\InstantInterface;

#[Table(name: 'comments')]
#[Filter(
    filter: BodyChoiceFilter::class,
    arguments: [
        'first' => 'first',
        'second' => 'second',
    ],
)]
class FilteredComment
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[Integer(name: 'post_id')]
    public int $postId = 0;

    #[Integer(name: 'user_id')]
    public int $userId = 0;

    #[Text]
    public string $body = '';

    #[CreatedAt]
    public ?InstantInterface $createdAt = null;

    #[DeletedAt]
    public ?InstantInterface $deletedAt = null;
}
