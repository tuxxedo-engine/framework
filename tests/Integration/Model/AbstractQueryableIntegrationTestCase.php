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

use Fixture\Model\Category;
use Fixture\Model\Comment;
use Fixture\Model\Country;
use Fixture\Model\Post;
use Fixture\Model\User;
use Tuxxedo\Database\Query\Statement\Aggregate\AggregateFunction;
use Tuxxedo\Database\Query\Statement\Condition\ConditionOperator;
use Tuxxedo\Database\Query\Statement\Order\OrderDirection;
use Tuxxedo\Database\Query\Statement\SelectStatementInterface;
use Tuxxedo\Database\Query\Statement\WhereStatementInterface;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Model\Relation;
use Tuxxedo\Model\RelationSubqueryInterface;

abstract class AbstractQueryableIntegrationTestCase extends AbstractModelIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createCountriesTable();
        $this->createUsersTable();
        $this->createProfilesTable();
        $this->createPostsTable();
        $this->createCommentsTable();
        $this->createTagsTable();
        $this->createPostTagPivot();

        $this->seedCountry(
            id: 1,
            name: 'Sweden',
            code: 'SE',
        );

        $this->seedUser(
            id: 1,
            name: 'Alice',
            countryId: 1,
        );

        $this->seedUser(
            id: 2,
            name: 'Bob',
            countryId: 1,
        );

        $this->seedPost(
            id: 10,
            title: 'First',
            status: 'published',
            publishedAt: '2026-01-01 00:00:00',
            viewCount: 100,
            rating: '4.50',
        );

        $this->seedPost(
            id: 11,
            title: 'Second',
            status: 'draft',
            publishedAt: null,
            viewCount: 50,
            rating: '3.00',
        );

        $this->seedPost(
            id: 12,
            title: 'Third',
            status: 'published',
            publishedAt: '2026-01-05 00:00:00',
            viewCount: 200,
            rating: '5.00',
        );

        $this->seedPost(
            id: 13,
            title: 'Fourth',
            status: 'archived',
            publishedAt: '2026-01-03 00:00:00',
            viewCount: 10,
            rating: '2.00',
        );

        $this->seedComment(
            id: 100,
            postId: 10,
            userId: 2,
            body: 'nice',
        );

        $this->seedTag(
            id: 200,
            slug: 'php',
            name: 'PHP',
        );

        $this->seedPostTag(
            postId: 10,
            tagId: 200,
        );
    }

    private function seedCountry(
        int $id,
        string $name,
        string $code,
    ): void {
        $this->connection->insert(
            table: 'countries',
        )
            ->set(column: 'id', value: $id)
            ->set(column: 'name', value: $name)
            ->set(column: 'code', value: $code)
            ->execute();
    }

    private function seedUser(
        int $id,
        string $name,
        int $countryId,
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
            ->set(column: 'country_id', value: $countryId)
            ->execute();
    }

    private function seedPost(
        int $id,
        string $title,
        string $status,
        ?string $publishedAt,
        int $viewCount,
        string $rating,
    ): void {
        $this->connection->insert(
            table: 'posts',
        )
            ->set(column: 'id', value: $id)
            ->set(column: 'user_id', value: 1)
            ->set(column: 'title', value: $title)
            ->set(column: 'body', value: '')
            ->set(column: 'status', value: $status)
            ->set(column: 'publishedAt', value: $publishedAt)
            ->set(column: 'viewCount', value: $viewCount)
            ->set(column: 'rating', value: $rating)
            ->execute();
    }

    private function seedComment(
        int $id,
        int $postId,
        int $userId,
        string $body,
    ): void {
        $this->connection->insert(
            table: 'comments',
        )
            ->set(column: 'id', value: $id)
            ->set(column: 'post_id', value: $postId)
            ->set(column: 'user_id', value: $userId)
            ->set(column: 'body', value: $body)
            ->execute();
    }

    private function seedTag(
        int $id,
        string $slug,
        string $name,
    ): void {
        $this->connection->insert(
            table: 'tags',
        )
            ->set(column: 'id', value: $id)
            ->set(column: 'slug', value: $slug)
            ->set(column: 'name', value: $name)
            ->execute();
    }

    private function seedPostTag(
        int $postId,
        int $tagId,
    ): void {
        $this->connection->insert(
            table: 'post_tag',
        )
            ->set(column: 'post_id', value: $postId)
            ->set(column: 'tag_id', value: $tagId)
            ->execute();
    }

    private function seedDeletedComment(): void
    {
        $this->connection->insert(
            table: 'comments',
        )
            ->set(column: 'id', value: 101)
            ->set(column: 'post_id', value: 10)
            ->set(column: 'user_id', value: 1)
            ->set(column: 'body', value: 'gone')
            ->set(column: 'deletedAt', value: '2026-01-02 00:00:00')
            ->execute();
    }

    private function seedCategoryTree(): void
    {
        $this->createCategoriesTable();

        foreach ([[1, null, 'root'], [2, 1, 'child'], [3, 2, 'grandchild']] as [$id, $parentId, $name]) {
            $this->connection->insert(
                table: 'categories',
            )
                ->set(column: 'id', value: $id)
                ->set(column: 'parent_id', value: $parentId)
                ->set(column: 'name', value: $name)
                ->execute();
        }
    }

    /**
     * @param iterable<Category> $categories
     * @return list<string>
     */
    private function categoryNames(
        iterable $categories,
    ): array {
        $names = [];

        foreach ($categories as $category) {
            $names[] = $category->name;
        }

        return $names;
    }

    /**
     * @param iterable<Post> $posts
     * @return list<int|null>
     */
    private function postIds(
        iterable $posts,
    ): array {
        $ids = [];

        foreach ($posts as $post) {
            $ids[] = $post->id;
        }

        return $ids;
    }

    private function commentCount(): SelectStatementInterface
    {
        return $this->connection->select(
            table: 'comments',
        )
            ->selectCount()
            ->whereColumn(
                column: 'comments.post_id',
                other: 'posts.id',
            );
    }

    /**
     * @return Relation<Post>
     */
    private function alicePosts(): Relation
    {
        $user = $this->modelsManager->fetchById(
            class: User::class,
            id: 1,
        );

        self::assertInstanceOf(
            Relation::class,
            $user->posts,
        );

        return $user->posts;
    }

    public function testOffsetGetReturnsMaterializedItemByIndex(): void
    {
        $posts = $this->alicePosts()->orderBy(
            column: 'id',
        );

        self::assertInstanceOf(
            Post::class,
            $posts[0],
        );

        self::assertSame(
            10,
            $posts[0]->id,
        );
    }

    public function testOffsetExistsReturnsTrueForMaterializedIndex(): void
    {
        $posts = $this->alicePosts()->orderBy(
            column: 'id',
        );

        self::assertTrue(
            isset($posts[0]),
        );

        self::assertFalse(
            isset($posts[99]),
        );
    }

    public function testOffsetSetThrowsImmutableException(): void
    {
        $posts = $this->alicePosts();

        $this->expectException(ModelException::class);

        $posts[0] = new Post();
    }

    public function testOffsetUnsetThrowsImmutableException(): void
    {
        $posts = $this->alicePosts();

        $this->expectException(ModelException::class);

        unset($posts[0]);
    }

    public function testWhereFiltersByEqualityOperator(): void
    {
        $filtered = $this->alicePosts()->where(
            column: 'status',
            value: 'published',
        );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testWhereWithExplicitOperator(): void
    {
        $filtered = $this->alicePosts()->where(
            column: 'viewCount',
            value: 50,
            operator: ConditionOperator::GREATER_THAN,
        );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testOrWhereBroadensMatch(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'published',
            )
            ->orWhere(
                column: 'status',
                value: 'archived',
            );

        self::assertSame(
            3,
            $filtered->count(),
        );
    }

    public function testWhereNullFiltersUnpublishedPosts(): void
    {
        $filtered = $this->alicePosts()->whereNull(
            column: 'publishedAt',
        );

        self::assertSame(
            1,
            $filtered->count(),
        );
    }

    public function testWhereNotNullFiltersPublishedPosts(): void
    {
        $filtered = $this->alicePosts()->whereNotNull(
            column: 'publishedAt',
        );

        self::assertSame(
            3,
            $filtered->count(),
        );
    }

    public function testOrWhereNullAsAlternate(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'archived',
            )
            ->orWhereNull(
                column: 'publishedAt',
            );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testOrWhereNotNullAsAlternate(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'archived',
            )
            ->orWhereNotNull(
                column: 'publishedAt',
            );

        self::assertSame(
            3,
            $filtered->count(),
        );
    }

    public function testWhereInFiltersByIdSet(): void
    {
        $filtered = $this->alicePosts()->whereIn(
            column: 'id',
            values: [
                10,
                12,
            ],
        );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testWhereNotInFiltersByComplementSet(): void
    {
        $filtered = $this->alicePosts()->whereNotIn(
            column: 'status',
            values: [
                'draft',
            ],
        );

        self::assertSame(
            3,
            $filtered->count(),
        );
    }

    public function testOrWhereInAsAlternate(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'draft',
            )
            ->orWhereIn(
                column: 'id',
                values: [
                    12,
                ],
            );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testOrWhereNotInAsAlternate(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'archived',
            )
            ->orWhereNotIn(
                column: 'id',
                values: [
                    10,
                    11,
                    12,
                    13,
                ],
            );

        self::assertSame(
            1,
            $filtered->count(),
        );
    }

    public function testWhereBetweenFiltersRange(): void
    {
        $filtered = $this->alicePosts()->whereBetween(
            column: 'viewCount',
            from: 20,
            to: 150,
        );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testWhereNotBetweenFiltersOutsideRange(): void
    {
        $filtered = $this->alicePosts()->whereNotBetween(
            column: 'viewCount',
            from: 20,
            to: 150,
        );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testOrWhereBetweenAsAlternate(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'draft',
            )
            ->orWhereBetween(
                column: 'viewCount',
                from: 150,
                to: 300,
            );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testOrWhereNotBetweenAsAlternate(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'draft',
            )
            ->orWhereNotBetween(
                column: 'viewCount',
                from: 20,
                to: 250,
            );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testWhereColumnComparesColumnsOnSameRow(): void
    {
        $filtered = $this->alicePosts()->whereColumn(
            column: 'viewCount',
            other: 'user_id',
            operator: ConditionOperator::GREATER_THAN,
        );

        self::assertSame(
            4,
            $filtered->count(),
        );
    }

    public function testOrWhereColumnAsAlternate(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'draft',
            )
            ->orWhereColumn(
                column: 'viewCount',
                other: 'user_id',
                operator: ConditionOperator::LESS_THAN,
            );

        self::assertSame(
            1,
            $filtered->count(),
        );
    }

    public function testWhereRawEmitsCustomFragment(): void
    {
        $filtered = $this->alicePosts()->whereRaw(
            sql: 'user_id = 1 AND id > 11',
        );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testWhereLikeMatchesPattern(): void
    {
        $filtered = $this->alicePosts()->whereLike(
            column: 'title',
            pattern: 'F%',
        );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testWhereNotLikeExcludesPattern(): void
    {
        $filtered = $this->alicePosts()->whereNotLike(
            column: 'title',
            pattern: 'F%',
        );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testOrWhereLikeAsAlternate(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'draft',
            )
            ->orWhereLike(
                column: 'title',
                pattern: 'Th%',
            );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testOrWhereNotLikeAsAlternate(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'draft',
            )
            ->orWhereNotLike(
                column: 'title',
                pattern: 'F%',
            );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testWhereNotNegates(): void
    {
        $filtered = $this->alicePosts()->whereNot(
            callback: static function (WhereStatementInterface $statement): void {
                $statement->where(
                    column: 'status',
                    value: 'draft',
                );
            },
        );

        self::assertSame(
            3,
            $filtered->count(),
        );
    }

    public function testOrWhereNotAsAlternate(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'id',
                value: 10,
            )
            ->orWhereNot(
                callback: static function (WhereStatementInterface $statement): void {
                    $statement->where(
                        column: 'status',
                        value: 'draft',
                    );
                },
            );

        self::assertSame(
            3,
            $filtered->count(),
        );
    }

    public function testWhereGroupWrapsConditions(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'user_id',
                value: 1,
            )
            ->whereGroup(
                callback: static function (WhereStatementInterface $statement): void {
                    $statement
                        ->where(
                            column: 'status',
                            value: 'published',
                        )
                        ->orWhere(
                            column: 'status',
                            value: 'archived',
                        );
                },
            );

        self::assertSame(
            3,
            $filtered->count(),
        );
    }

    public function testOrWhereGroupWrapsAlternateConditions(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'draft',
            )
            ->orWhereGroup(
                callback: static function (WhereStatementInterface $statement): void {
                    $statement
                        ->where(
                            column: 'viewCount',
                            value: 150,
                            operator: ConditionOperator::GREATER_THAN,
                        )
                        ->where(
                            column: 'status',
                            value: 'published',
                        );
                },
            );

        self::assertSame(
            2,
            $filtered->count(),
        );
    }

    public function testInnerJoinRestrictsToMatchingUsers(): void
    {
        $joined = $this->alicePosts()->innerJoin(
            table: 'users',
            first: 'posts.user_id',
            second: 'users.id',
        );

        self::assertSame(
            4,
            $joined->count(),
        );
    }

    public function testLeftJoinKeepsPosts(): void
    {
        $joined = $this->alicePosts()->leftJoin(
            table: 'users',
            first: 'posts.user_id',
            second: 'users.id',
        );

        self::assertSame(
            4,
            $joined->count(),
        );
    }

    public function testRightJoinYieldsExpectedRowCount(): void
    {
        $joined = $this->alicePosts()->rightJoin(
            table: 'users',
            first: 'posts.user_id',
            second: 'users.id',
        );

        self::assertGreaterThanOrEqual(
            4,
            $joined->count(),
        );
    }

    public function testCrossJoinMultipliesRows(): void
    {
        $joined = $this->alicePosts()->crossJoin(
            table: 'users',
        );

        self::assertSame(
            8,
            $joined->count(),
        );
    }

    public function testPageAppliesLimitAndOffset(): void
    {
        $paged = $this->alicePosts()
            ->orderBy(
                column: 'id',
            )
            ->page(
                limit: 2,
                offset: 2,
            );

        $items = \iterator_to_array(
            $paged->fetchAll(),
            preserve_keys: false,
        );

        self::assertCount(
            2,
            $items,
        );

        self::assertSame(
            12,
            $items[0]->id,
        );
    }

    public function testSliceAppliesLimitAndOffset(): void
    {
        $sliced = $this->alicePosts()
            ->orderBy(
                column: 'id',
            )
            ->slice(
                limit: 2,
                offset: 1,
            );

        $items = [];

        foreach ($sliced as $item) {
            $items[] = $item;
        }

        self::assertCount(
            2,
            $items,
        );

        self::assertSame(
            11,
            $items[0]->id,
        );
    }

    /**
     * @return SelectStatementInterface
     */
    private function existingUserSubquery(int $userId): SelectStatementInterface
    {
        return $this->connection->select(
            table: 'users',
        )
            ->select('id')
            ->where(
                column: 'users.id',
                value: $userId,
            );
    }

    public function testWhereExistsPassesRowsWhenSubqueryHasResults(): void
    {
        $filtered = $this->alicePosts()->whereExists(
            subquery: $this->existingUserSubquery(
                userId: 1,
            ),
        );

        self::assertSame(
            4,
            $filtered->count(),
        );
    }

    public function testWhereNotExistsFiltersOutRowsWhenSubqueryHasResults(): void
    {
        $filtered = $this->alicePosts()->whereNotExists(
            subquery: $this->existingUserSubquery(
                userId: 1,
            ),
        );

        self::assertSame(
            0,
            $filtered->count(),
        );
    }

    public function testOrWhereExistsBroadensMatch(): void
    {
        $filtered = $this->alicePosts()
            ->where(column: 'status', value: 'draft')
            ->orWhereExists(
                subquery: $this->existingUserSubquery(
                    userId: 1,
                ),
            );

        self::assertSame(
            4,
            $filtered->count(),
        );
    }

    public function testOrWhereNotExistsBroadensMatch(): void
    {
        $filtered = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'draft',
            )
            ->orWhereNotExists(
                subquery: $this->existingUserSubquery(
                    userId: 999,
                ),
            );

        self::assertSame(
            4,
            $filtered->count(),
        );
    }

    public function testWhereHasFiltersByRelationExistence(): void
    {
        $filtered = $this->alicePosts()->whereHas(
            relationName: 'author',
        );

        self::assertSame(
            4,
            $filtered->count(),
        );
    }

    public function testWhereHasWithConstraintClosure(): void
    {
        $filtered = $this->alicePosts()->whereHas(
            relationName: 'author',
            callback: static function (SelectStatementInterface $statement): void {
                $statement->where(
                    column: 'name',
                    value: 'Bob',
                );
            },
        );

        self::assertSame(
            0,
            $filtered->count(),
        );
    }

    public function testWhereDoesntHaveExcludesRowsWhoseRelationExists(): void
    {
        $filtered = $this->alicePosts()->whereDoesntHave(
            relationName: 'author',
        );

        self::assertSame(
            0,
            $filtered->count(),
        );
    }

    public function testFirstReturnsNullWhenBuilderYieldsEmpty(): void
    {
        $result = $this->alicePosts()
            ->where(
                column: 'status',
                value: 'nonexistent-status',
            )
            ->first();

        self::assertNull(
            $result,
        );
    }

    public function testWhereHasHasManyRelationBuildsSubquery(): void
    {
        $filtered = $this->alicePosts()->whereHas(
            relationName: 'comments',
        );

        self::assertSame(
            1,
            $filtered->count(),
        );
    }

    public function testWhereHasBelongsToManyRelationBuildsSubquery(): void
    {
        $filtered = $this->alicePosts()->whereHas(
            relationName: 'tags',
        );

        self::assertSame(
            1,
            $filtered->count(),
        );
    }

    public function testWhereHasHasManyThroughRelationBuildsSubquery(): void
    {
        $filtered = $this->modelsManager->query(Country::class)
            ->whereHas(
                relationName: 'posts',
            );

        self::assertSame(
            1,
            $filtered->count(),
        );
    }

    public function testWhereHasNestedRelationPathAppliesConstraintToInnermostRelation(): void
    {
        $filtered = $this->alicePosts()->whereHas(
            relationName: 'comments.author',
            callback: static function (SelectStatementInterface $statement): void {
                $statement->where(
                    column: 'name',
                    value: 'Bob',
                );
            },
        );

        self::assertSame(
            1,
            $filtered->count(),
        );
    }

    public function testWhereHasNestedRelationPathExcludesRowsWhenInnermostConstraintFails(): void
    {
        $filtered = $this->alicePosts()->whereHas(
            relationName: 'comments.author',
            callback: static function (SelectStatementInterface $statement): void {
                $statement->where(
                    column: 'name',
                    value: 'Alice',
                );
            },
        );

        self::assertSame(
            0,
            $filtered->count(),
        );
    }

    public function testWhereHasNestedRelationPathSupportsThreeSegments(): void
    {
        $filtered = $this->alicePosts()->whereHas(
            relationName: 'comments.author.country',
            callback: static function (SelectStatementInterface $statement): void {
                $statement->where(
                    column: 'code',
                    value: 'SE',
                );
            },
        );

        self::assertSame(
            1,
            $filtered->count(),
        );
    }

    public function testWhereDoesntHaveNestedRelationPathExcludesRowsWhoseNestedRelationExists(): void
    {
        $filtered = $this->alicePosts()->whereDoesntHave(
            relationName: 'comments.author',
        );

        self::assertSame(
            3,
            $filtered->count(),
        );
    }

    public function testWhereHasThrowsForUnknownNestedRelationSegment(): void
    {
        $this->expectException(ModelException::class);

        (void) $this->alicePosts()->whereHas(
            relationName: 'comments.nonExistent',
        );
    }

    public function testWhereHasOnSelfReferencingRelationCorrelatesToOuterRow(): void
    {
        $this->seedCategoryTree();

        self::assertSame(
            [
                'child',
                'grandchild',
            ],
            $this->categoryNames(
                $this->modelsManager
                    ->query(Category::class)
                    ->whereHas('parent')
                    ->orderBy('id'),
            ),
        );
    }

    public function testWhereHasOnSelfReferencingRelationAliasesTheRelatedTable(): void
    {
        $this->seedCategoryTree();

        self::assertSame(
            [
                'child',
            ],
            $this->categoryNames(
                $this->modelsManager
                    ->query(Category::class)
                    ->whereHas(
                        relationName: 'parent',
                        callback: static function (RelationSubqueryInterface $parent): void {
                            $parent->where('categories_2.name', 'root');
                        },
                    ),
            ),
        );
    }

    public function testWhereDoesntHaveOnSelfReferencingRelation(): void
    {
        $this->seedCategoryTree();

        self::assertSame(
            [
                'grandchild',
            ],
            $this->categoryNames(
                $this->modelsManager
                    ->query(Category::class)
                    ->whereDoesntHave('children'),
            ),
        );
    }

    public function testToSelectCarriesQueryConditions(): void
    {
        $row = $this->modelsManager
            ->query(Post::class)
            ->where('status', 'published')
            ->toSelect()
            ->selectAggregate(
                function: AggregateFunction::COUNT,
                alias: 'total',
            )
            ->execute()
            ->fetchAssoc();

        self::assertEquals(
            2,
            $row['total'],
        );
    }

    public function testToSelectGroupsRows(): void
    {
        $result = $this->modelsManager
            ->query(Post::class)
            ->toSelect()
            ->select('status')
            ->selectAggregate(
                function: AggregateFunction::COUNT,
                alias: 'total',
            )
            ->groupBy('status')
            ->execute();

        $totals = [];

        foreach ($result as $row) {
            /** @var string $status */
            $status = $row->properties['status'];
            $totals[$status] = $row->properties['total'];
        }

        \ksort($totals);

        self::assertEquals(
            [
                'archived' => 1,
                'draft' => 1,
                'published' => 2,
            ],
            $totals,
        );
    }

    public function testToSelectAppliesSoftDeleteFilter(): void
    {
        $this->seedDeletedComment();

        $row = $this->modelsManager
            ->query(Comment::class)
            ->toSelect()
            ->selectAggregate(
                function: AggregateFunction::COUNT,
                alias: 'total',
            )
            ->execute()
            ->fetchAssoc();

        self::assertEquals(
            1,
            $row['total'],
        );
    }

    public function testToSelectKeepsDeletedRowsWhenTheQueryIncludesThem(): void
    {
        $this->seedDeletedComment();

        $row = $this->modelsManager
            ->query(
                class: Comment::class,
                includeDeleted: true,
            )
            ->toSelect()
            ->selectAggregate(
                function: AggregateFunction::COUNT,
                alias: 'total',
            )
            ->execute()
            ->fetchAssoc();

        self::assertEquals(
            2,
            $row['total'],
        );
    }

    public function testRelationToSelectCarriesTheRelationAndSoftDeleteFilter(): void
    {
        $this->seedDeletedComment();
        $this->seedComment(
            id: 102,
            postId: 11,
            userId: 1,
            body: 'elsewhere',
        );

        $post = $this->modelsManager->fetchById(
            class: Post::class,
            id: 10,
        );

        self::assertInstanceOf(
            Relation::class,
            $post->comments,
        );

        $row = $post->comments
            ->toSelect()
            ->selectCount(alias: 'total')
            ->execute()
            ->fetchAssoc();

        self::assertEquals(
            1,
            $row['total'],
        );
    }

    public function testRelationTotalCountSkipsSoftDeletedRows(): void
    {
        $this->seedDeletedComment();

        $post = $this->modelsManager->fetchById(
            class: Post::class,
            id: 10,
        );

        self::assertInstanceOf(
            Relation::class,
            $post->comments,
        );

        self::assertSame(
            1,
            $post->comments->totalCount,
        );
    }

    public function testBelongsToManyRelationToSelectKeepsThePivotJoin(): void
    {
        $this->seedTag(
            id: 201,
            slug: 'sql',
            name: 'SQL',
        );

        $this->seedPostTag(
            postId: 11,
            tagId: 201,
        );

        $post = $this->modelsManager->fetchById(
            class: Post::class,
            id: 10,
        );

        self::assertInstanceOf(
            Relation::class,
            $post->tags,
        );

        $row = $post->tags
            ->toSelect()
            ->selectCount(alias: 'total')
            ->execute()
            ->fetchAssoc();

        self::assertEquals(
            1,
            $row['total'],
        );
    }

    public function testHasManyThroughRelationToSelectCarriesRelationCriteria(): void
    {
        $country = $this->modelsManager->fetchById(
            class: Country::class,
            id: 1,
        );

        self::assertInstanceOf(
            Relation::class,
            $country->posts,
        );

        $row = $country->posts
            ->where('status', 'published')
            ->toSelect()
            ->selectCount(alias: 'total')
            ->execute()
            ->fetchAssoc();

        self::assertEquals(
            2,
            $row['total'],
        );
    }

    public function testEagerLoadedRelationToSelectCarriesTheRelation(): void
    {
        $this->seedComment(
            id: 102,
            postId: 11,
            userId: 1,
            body: 'elsewhere',
        );

        $post = $this->modelsManager
            ->query(Post::class)
            ->where('id', 10)
            ->with(
                [
                    'comments' => null,
                ],
            )
            ->first();

        self::assertInstanceOf(
            Post::class,
            $post,
        );

        self::assertInstanceOf(
            Relation::class,
            $post->comments,
        );

        $row = $post->comments
            ->toSelect()
            ->selectCount(alias: 'total')
            ->execute()
            ->fetchAssoc();

        self::assertEquals(
            1,
            $row['total'],
        );
    }

    public function testWhereHasCallbackConstrainsTheSameRelatedRow(): void
    {
        $this->seedComment(
            id: 101,
            postId: 10,
            userId: 1,
            body: 'meh',
        );

        $sameComment = $this->alicePosts()->whereHas(
            relationName: 'comments',
            callback: static function (RelationSubqueryInterface $comments): void {
                $comments
                    ->where(
                        column: 'body',
                        value: 'nice',
                    )
                    ->whereHas(
                        relationName: 'author',
                        callback: static function (RelationSubqueryInterface $author): void {
                            $author->where(
                                column: 'name',
                                value: 'Alice',
                            );
                        },
                    );
            },
        );

        self::assertSame(
            0,
            $sameComment->count(),
        );

        $anyComment = $this->alicePosts()
            ->whereHas(
                relationName: 'comments',
                callback: static function (RelationSubqueryInterface $comments): void {
                    $comments->where(
                        column: 'body',
                        value: 'nice',
                    );
                },
            )
            ->whereHas(
                relationName: 'comments.author',
                callback: static function (RelationSubqueryInterface $author): void {
                    $author->where(
                        column: 'name',
                        value: 'Alice',
                    );
                },
            );

        self::assertSame(
            1,
            $anyComment->count(),
        );
    }

    public function testWhereHasCallbackNestsAcrossSeveralLevels(): void
    {
        $filtered = $this->alicePosts()->whereHas(
            relationName: 'comments',
            callback: static function (RelationSubqueryInterface $comments): void {
                $comments->whereHas(
                    relationName: 'author',
                    callback: static function (RelationSubqueryInterface $author): void {
                        $author->whereHas(
                            relationName: 'country',
                            callback: static function (RelationSubqueryInterface $country): void {
                                $country->where(
                                    column: 'code',
                                    value: 'SE',
                                );
                            },
                        );
                    },
                );
            },
        );

        self::assertSame(
            1,
            $filtered->count(),
        );
    }

    public function testWhereHasCallbackSupportsNestedWhereDoesntHave(): void
    {
        $withoutBobAuthor = static function (RelationSubqueryInterface $comments): void {
            $comments->whereDoesntHave(
                relationName: 'author',
                callback: static function (RelationSubqueryInterface $author): void {
                    $author->where(
                        column: 'name',
                        value: 'Bob',
                    );
                },
            );
        };

        self::assertSame(
            0,
            $this->alicePosts()->whereHas(
                relationName: 'comments',
                callback: $withoutBobAuthor,
            )->count(),
        );

        $this->seedComment(
            id: 101,
            postId: 11,
            userId: 1,
            body: 'meh',
        );

        self::assertSame(
            1,
            $this->alicePosts()->whereHas(
                relationName: 'comments',
                callback: $withoutBobAuthor,
            )->count(),
        );
    }

    public function testWhereHasThrowsForUnknownRelationName(): void
    {
        $this->expectException(ModelException::class);

        (void) $this->alicePosts()->whereHas(
            relationName: 'nonExistent',
        );
    }

    public function testWhereHasThrowsWhenRelationLacksModelContext(): void
    {
        $orphan = Relation::createFromPrefetched(
            [],
        );

        $this->expectException(ModelException::class);

        (void) $orphan->whereHas(
            relationName: 'anything',
        );
    }

    public function testWhereSubqueryComparesWithSubqueryResult(): void
    {
        self::assertSame(
            [
                10,
            ],
            $this->postIds(
                $this->alicePosts()
                    ->whereSubquery(
                        subquery: $this->commentCount(),
                        value: 1,
                        operator: ConditionOperator::GREATER_THAN_OR_EQUAL,
                    )
                    ->fetchAll(),
            ),
        );
    }

    public function testOrWhereSubqueryAsAlternate(): void
    {
        self::assertSame(
            [
                10,
                12,
            ],
            $this->postIds(
                $this->alicePosts()
                    ->where(
                        column: 'id',
                        value: 12,
                    )
                    ->orWhereSubquery(
                        subquery: $this->commentCount(),
                        value: 1,
                    )
                    ->orderBy(
                        column: 'id',
                    )
                    ->fetchAll(),
            ),
        );
    }

    public function testOrderBySubqueryOrdersRelation(): void
    {
        self::assertSame(
            [
                10,
                11,
                12,
                13,
            ],
            $this->postIds(
                $this->alicePosts()
                    ->orderBySubquery(
                        subquery: $this->commentCount(),
                        direction: OrderDirection::DESC,
                    )
                    ->orderBy(
                        column: 'id',
                    )
                    ->fetchAll(),
            ),
        );
    }

    public function testOrderByAcceptsLowercaseDirection(): void
    {
        self::assertSame(
            [
                13,
                12,
                11,
                10,
            ],
            $this->postIds(
                $this->alicePosts()
                    ->orderBy(
                        column: 'id',
                        direction: 'desc',
                    )
                    ->fetchAll(),
            ),
        );
    }

    public function testOrderBySubqueryOrdersQuery(): void
    {
        self::assertSame(
            [
                10,
                11,
                12,
                13,
            ],
            $this->postIds(
                $this->modelsManager->query(Post::class)
                    ->orderBySubquery(
                        subquery: $this->commentCount(),
                        direction: 'desc',
                    )
                    ->orderBy(
                        column: 'id',
                    )
                    ->fetchAll(),
            ),
        );
    }
}
