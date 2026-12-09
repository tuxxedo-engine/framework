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

use Tuxxedo\Model\Attribute\Column\Boolean;
use Tuxxedo\Model\Attribute\Column\CreatedAt;
use Tuxxedo\Model\Attribute\Column\Double;
use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Column\Timestamp;
use Tuxxedo\Model\Attribute\Column\UpdatedAt;
use Tuxxedo\Model\Attribute\Column\Varchar;
use Tuxxedo\Model\Attribute\Relation\HasMany;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Model\Relation;
use Tuxxedo\Temporal\InstantInterface;

#[Table(name: 'users')]
class FilteredAuthor
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[Varchar(length: 255)]
    public string $name = '';

    #[Varchar(length: 255)]
    public string $email = '';

    #[Boolean]
    public bool $isActive = true;

    #[Integer]
    public int $postCount = 0;

    #[Double]
    public float $score = 0.0;

    #[Integer(name: 'country_id')]
    public ?int $countryId = null;

    #[Timestamp(nullable: true)]
    public ?InstantInterface $lastLoginAt = null;

    #[CreatedAt]
    public ?InstantInterface $createdAt = null;

    #[UpdatedAt]
    public ?InstantInterface $updatedAt = null;

    /**
     * @var Relation<FilteredPost>|null
     */
    #[HasMany(related: FilteredPost::class, foreignKey: 'user_id')]
    public ?Relation $posts = null;
}
