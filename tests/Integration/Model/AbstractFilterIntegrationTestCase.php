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

namespace Integration\Model;

use Fixture\Model\Filter\DraftPost;
use Fixture\Model\Filter\FilteredAuthor;
use Fixture\Model\Filter\FilteredComment;
use Fixture\Model\Filter\FilteredPost;
use Tuxxedo\Database\Query\Statement\CountStatementInterface;
use Tuxxedo\Database\Query\Statement\ExistsStatementInterface;

abstract class AbstractFilterIntegrationTestCase extends AbstractModelIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
        $this->createPostsTable();
        $this->createCommentsTable();

        $this->seedUser(1, 'Alice');
        $this->seedUser(2, 'Bob');

        $this->seedPost(10, 1, 'Published by Alice', 'published');
        $this->seedPost(11, 1, 'Draft by Alice', 'draft');
        $this->seedPost(12, 2, 'Draft by Bob', 'draft');

        $this->seedComment(20, 'first', null);
        $this->seedComment(21, 'second', null);
        $this->seedComment(22, 'third', null);
        $this->seedComment(23, 'second', '2026-01-01 00:00:00');
    }

    private function seedUser(
        int $id,
        string $name,
    ): void {
        $this->connection->insert(
            table: 'users',
        )
            ->set(column: 'id', value: $id)
            ->set(column: 'name', value: $name)
            ->set(column: 'email', value: \strtolower($name) . '@example.test')
            ->set(column: 'isActive', value: 1)
            ->set(column: 'postCount', value: 0)
            ->set(column: 'score', value: 0.0)
            ->execute();
    }

    private function seedPost(
        int $id,
        int $userId,
        string $title,
        string $status,
    ): void {
        $this->connection->insert(
            table: 'posts',
        )
            ->set(column: 'id', value: $id)
            ->set(column: 'user_id', value: $userId)
            ->set(column: 'title', value: $title)
            ->set(column: 'body', value: '')
            ->set(column: 'status', value: $status)
            ->set(column: 'viewCount', value: 0)
            ->set(column: 'rating', value: '0.00')
            ->execute();
    }

    private function seedComment(
        int $id,
        string $body,
        ?string $deletedAt,
    ): void {
        $this->connection->insert(
            table: 'comments',
        )
            ->set(column: 'id', value: $id)
            ->set(column: 'post_id', value: 10)
            ->set(column: 'user_id', value: 1)
            ->set(column: 'body', value: $body)
            ->set(column: 'createdAt', value: '2026-01-01 00:00:00')
            ->set(column: 'deletedAt', value: $deletedAt)
            ->execute();
    }

    /**
     * @param iterable<FilteredPost|DraftPost|FilteredComment|FilteredAuthor> $models
     * @return list<int|null>
     */
    private static function ids(
        iterable $models,
    ): array {
        $ids = [];

        foreach ($models as $model) {
            $ids[] = $model->id;
        }

        \sort($ids);

        return $ids;
    }

    public function testFindAllAppliesFilter(): void
    {
        self::assertSame(
            [
                10,
            ],
            self::ids($this->modelsManager->findAll(FilteredPost::class)),
        );
    }

    public function testFilterArgumentsArePerDeclaration(): void
    {
        self::assertSame(
            [
                11,
                12,
            ],
            self::ids($this->modelsManager->findAll(DraftPost::class)),
        );
    }

    public function testFindByIdAppliesFilter(): void
    {
        self::assertNull(
            $this->modelsManager->findById(FilteredPost::class, 11),
        );

        self::assertInstanceOf(
            FilteredPost::class,
            $this->modelsManager->findById(FilteredPost::class, 10),
        );
    }

    public function testCountAndExistsApplyFilter(): void
    {
        self::assertSame(
            1,
            $this->modelsManager->count(
                FilteredPost::class,
                static function (CountStatementInterface $statement): void {
                    $statement->whereNotNull(
                        column: 'id',
                    );
                },
            ),
        );

        self::assertFalse(
            $this->modelsManager->exists(
                FilteredPost::class,
                static function (ExistsStatementInterface $statement): void {
                    $statement->where(
                        column: 'id',
                        value: 12,
                    );
                },
            ),
        );
    }

    public function testQueryAppliesFilter(): void
    {
        self::assertSame(
            [
                10,
            ],
            self::ids($this->modelsManager->query(FilteredPost::class)->fetchAll()),
        );
    }

    public function testFilterUsingOrWhereStaysGrouped(): void
    {
        self::assertSame(
            [
                20,
                21,
            ],
            self::ids($this->modelsManager->findAll(FilteredComment::class)),
        );
    }

    public function testIncludeDeletedKeepsCustomFilters(): void
    {
        self::assertSame(
            [
                20,
                21,
                23,
            ],
            self::ids(
                $this->modelsManager->findAll(
                    FilteredComment::class,
                    includeDeleted: true,
                ),
            ),
        );
    }

    public function testLazyRelationAppliesTargetFilters(): void
    {
        $author = $this->modelsManager->findById(FilteredAuthor::class, 1);

        self::assertInstanceOf(FilteredAuthor::class, $author);
        self::assertNotNull($author->posts);

        self::assertSame(
            [
                10,
            ],
            self::ids($author->posts),
        );
    }

    public function testEagerRelationAppliesTargetFilters(): void
    {
        $author = $this->modelsManager->findById(
            FilteredAuthor::class,
            1,
            with: [
                'posts' => null,
            ],
        );

        self::assertInstanceOf(FilteredAuthor::class, $author);
        self::assertNotNull($author->posts);

        self::assertSame(
            [
                10,
            ],
            self::ids($author->posts),
        );
    }

    public function testWhereHasAppliesTargetFilters(): void
    {
        self::assertSame(
            [
                1,
            ],
            self::ids(
                $this->modelsManager->query(FilteredAuthor::class)
                    ->whereHas(
                        relationName: 'posts',
                    )
                    ->fetchAll(),
            ),
        );
    }
}
