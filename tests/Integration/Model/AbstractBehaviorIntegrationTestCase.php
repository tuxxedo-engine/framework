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

use Fixture\Model\Comment;
use Fixture\Model\Sentinel;
use Fixture\Model\User;
use Tuxxedo\Database\Query\Statement\CountStatementInterface;
use Tuxxedo\Database\Query\Statement\ExistsStatementInterface;
use Tuxxedo\Database\Query\Statement\SelectStatementInterface;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Temporal\InstantInterface;

abstract class AbstractBehaviorIntegrationTestCase extends AbstractModelIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
        $this->createProfilesTable();
        $this->createCommentsTable();
        $this->createSentinelsTable();
    }

    private function seedComment(
        int $id,
        string $body,
        string $createdAt,
        ?string $deletedAt,
    ): void {
        $this->connection->insert(
            table: 'comments',
        )
            ->set(column: 'id', value: $id)
            ->set(column: 'post_id', value: 100)
            ->set(column: 'user_id', value: 200)
            ->set(column: 'body', value: $body)
            ->set(column: 'createdAt', value: $createdAt)
            ->set(column: 'deletedAt', value: $deletedAt)
            ->execute();
    }

    private function countComments(
        string $whereColumn,
        int|string $whereValue,
    ): int {
        return $this->connection->count(
            table: 'comments',
        )
            ->where(column: $whereColumn, value: $whereValue)
            ->count();
    }

    private function fetchSentinelState(
        int $id,
    ): ?string {
        $result = $this->connection->select(
            table: 'sentinels',
        )
            ->select('state')
            ->where(column: 'id', value: $id)
            ->limit(1)
            ->execute();

        if (\sizeof($result) === 0) {
            return null;
        }

        $row = $result->fetchAssoc();

        $state = $row['state'] ?? null;

        return \is_string($state)
            ? $state
            : null;
    }

    public function testCreatedAtPopulatedOnInsert(): void
    {
        $user = new User();
        $user->name = 'Alice';
        $user->email = 'alice@example.test';

        $saved = $this->modelsManager->save($user);

        self::assertInstanceOf(
            InstantInterface::class,
            $saved->createdAt,
        );
    }

    public function testUpdatedAtPopulatedOnInsert(): void
    {
        $user = new User();
        $user->name = 'Bob';
        $user->email = 'bob@example.test';

        $saved = $this->modelsManager->save($user);

        self::assertInstanceOf(
            InstantInterface::class,
            $saved->updatedAt,
        );
    }

    public function testUpdatedAtBumpedOnUpdateAndCreatedAtPreserved(): void
    {
        $user = new User();
        $user->name = 'Carla';
        $user->email = 'carla@example.test';

        $saved = $this->modelsManager->save($user);
        $originalCreatedAt = $saved->createdAt;
        $originalUpdatedAt = $saved->updatedAt;

        self::assertInstanceOf(
            InstantInterface::class,
            $originalCreatedAt,
        );

        self::assertInstanceOf(
            InstantInterface::class,
            $originalUpdatedAt,
        );

        \usleep(microseconds: 1_100_000);

        $saved->name = 'Carla Renamed';
        (void) $this->modelsManager->save($saved);

        self::assertInstanceOf(
            InstantInterface::class,
            $saved->updatedAt,
        );

        self::assertSame(
            $originalCreatedAt->format('Y-m-d H:i:s'),
            $saved->createdAt?->format('Y-m-d H:i:s'),
        );

        self::assertGreaterThan(
            $originalUpdatedAt->toUnixTimestamp(),
            $saved->updatedAt->toUnixTimestamp(),
        );
    }

    public function testSaveUnchangedExistingUserDoesNotBumpUpdatedAt(): void
    {
        $user = new User();
        $user->name = 'Dave';
        $user->email = 'dave@example.test';

        $saved = $this->modelsManager->save($user);

        self::assertInstanceOf(
            InstantInterface::class,
            $saved->updatedAt,
        );

        $originalTimestamp = $saved->updatedAt->toUnixTimestamp();

        \usleep(microseconds: 1_100_000);

        (void) $this->modelsManager->save($saved);

        self::assertSame(
            $originalTimestamp,
            $saved->updatedAt->toUnixTimestamp(),
        );
    }

    public function testSoftDeleteSetsDeletedAtWithoutRemovingRow(): void
    {
        $this->seedComment(
            id: 1,
            body: 'hello',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: null,
        );

        $comment = $this->modelsManager->fetchById(
            class: Comment::class,
            id: 1,
        );

        (void) $this->modelsManager->delete($comment);

        self::assertSame(
            1,
            $this->connection->count(
                table: 'comments',
            )
                ->where(column: 'id', value: 1)
                ->whereNotNull(column: 'deletedAt')
                ->count(),
        );
    }

    public function testFindByIdentifierExcludesSoftDeletedByDefault(): void
    {
        $this->seedComment(
            id: 2,
            body: 'gone',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: '2026-01-02 00:00:00',
        );

        $result = $this->modelsManager->findById(
            class: Comment::class,
            id: 2,
        );

        self::assertNull(
            $result,
        );
    }

    public function testFindByIdentifierWithIncludeDeletedReturnsSoftDeleted(): void
    {
        $this->seedComment(
            id: 3,
            body: 'gone',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: '2026-01-02 00:00:00',
        );

        $result = $this->modelsManager->findById(
            class: Comment::class,
            id: 3,
            includeDeleted: true,
        );

        self::assertInstanceOf(
            Comment::class,
            $result,
        );
    }

    public function testFindAllExcludesSoftDeletedRows(): void
    {
        $this->seedComment(
            id: 4,
            body: 'alive',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: null,
        );

        $this->seedComment(
            id: 5,
            body: 'dead',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: '2026-01-02 00:00:00',
        );

        $comments = \iterator_to_array(
            $this->modelsManager->findAll(Comment::class),
        );

        self::assertCount(
            1,
            $comments,
        );
    }

    public function testSoftDeleteFilterIsNotBypassedByOrCriteria(): void
    {
        $this->seedComment(
            id: 10,
            body: 'mine',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: '2026-01-02 00:00:00',
        );

        $this->seedComment(
            id: 11,
            body: 'featured',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: null,
        );

        $comments = \iterator_to_array(
            $this->modelsManager->findAll(
                class: Comment::class,
                criteria: static function (SelectStatementInterface $statement): void {
                    $statement
                        ->where(column: 'body', value: 'mine')
                        ->orWhere(column: 'body', value: 'featured');
                },
            ),
            preserve_keys: false,
        );

        self::assertCount(
            1,
            $comments,
        );

        self::assertSame(
            11,
            $comments[0]->id,
        );

        $first = $this->modelsManager->findFirst(
            class: Comment::class,
            criteria: static function (SelectStatementInterface $statement): void {
                $statement
                    ->where(column: 'body', value: 'mine')
                    ->orWhere(column: 'body', value: 'nothing');
            },
        );

        self::assertNull(
            $first,
        );

        $count = $this->modelsManager->count(
            class: Comment::class,
            criteria: static function (CountStatementInterface $statement): void {
                $statement
                    ->where(column: 'body', value: 'mine')
                    ->orWhere(column: 'body', value: 'featured');
            },
        );

        self::assertSame(
            1,
            $count,
        );

        $exists = $this->modelsManager->exists(
            class: Comment::class,
            criteria: static function (ExistsStatementInterface $statement): void {
                $statement
                    ->where(column: 'body', value: 'mine')
                    ->orWhere(column: 'body', value: 'nothing');
            },
        );

        self::assertFalse(
            $exists,
        );

        $query = $this->modelsManager->query(Comment::class)
            ->where(column: 'body', value: 'mine')
            ->orWhere(column: 'body', value: 'featured');

        self::assertSame(
            1,
            $query->totalCount,
        );

        self::assertCount(
            1,
            \iterator_to_array($query, preserve_keys: false),
        );
    }

    public function testFindByIdIsNotBypassedByOrCriteria(): void
    {
        $this->seedComment(
            id: 20,
            body: 'shared',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: null,
        );

        $this->seedComment(
            id: 21,
            body: 'private',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: null,
        );

        $result = $this->modelsManager->findById(
            class: Comment::class,
            id: 21,
            criteria: static function (SelectStatementInterface $statement): void {
                $statement
                    ->where(column: 'body', value: 'shared')
                    ->orWhere(column: 'body', value: 'public');
            },
        );

        self::assertNull(
            $result,
        );

        $exists = $this->modelsManager->existsById(
            class: Comment::class,
            id: 21,
            criteria: static function (ExistsStatementInterface $statement): void {
                $statement
                    ->where(column: 'body', value: 'shared')
                    ->orWhere(column: 'body', value: 'public');
            },
        );

        self::assertFalse(
            $exists,
        );
    }

    public function testForceDeleteRemovesRowIgnoringSoftDelete(): void
    {
        $this->seedComment(
            id: 6,
            body: 'nuke',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: null,
        );

        $comment = $this->modelsManager->fetchById(
            class: Comment::class,
            id: 6,
        );

        (void) $this->modelsManager->forceDelete($comment);

        self::assertSame(
            0,
            $this->countComments(
                whereColumn: 'id',
                whereValue: 6,
            ),
        );
    }

    public function testFetchByIdentifierThrowsForSoftDeletedByDefault(): void
    {
        $this->seedComment(
            id: 7,
            body: 'ghost',
            createdAt: '2026-01-01 00:00:00',
            deletedAt: '2026-01-02 00:00:00',
        );

        $this->expectException(ModelException::class);

        (void) $this->modelsManager->fetchById(
            class: Comment::class,
            id: 7,
        );
    }

    public function testCustomBehaviorSetsStateOnInsert(): void
    {
        $sentinel = new Sentinel();
        $sentinel->state = 'ignored';

        $saved = $this->modelsManager->save($sentinel);

        self::assertSame(
            'inserted',
            $saved->state,
        );

        self::assertSame(
            'inserted',
            $this->fetchSentinelState(
                id: (int) $saved->id,
            ),
        );
    }

    public function testCustomBehaviorSetsStateOnUpdate(): void
    {
        $sentinel = new Sentinel();
        $saved = $this->modelsManager->save($sentinel);

        $saved->state = 'about to change';

        (void) $this->modelsManager->save($saved);

        self::assertSame(
            'updated',
            $saved->state,
        );

        self::assertSame(
            'updated',
            $this->fetchSentinelState(
                id: (int) $saved->id,
            ),
        );
    }
}
