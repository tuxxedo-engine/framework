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

namespace Tuxxedo\Database\Query\Statement;

use Tuxxedo\Database\DatabaseException;
use Tuxxedo\Database\Driver\ConnectionInterface;
use Tuxxedo\Database\Hydrator\HydratableInterface;
use Tuxxedo\Database\Hydrator\HydratorInterface;
use Tuxxedo\Database\Query\Statement\Aggregate\AggregateFunction;
use Tuxxedo\Database\Query\Statement\Condition\BetweenOperator;
use Tuxxedo\Database\Query\Statement\Condition\ConditionOperator;
use Tuxxedo\Database\Query\Statement\Lock\LockMode;
use Tuxxedo\Database\Query\Statement\Lock\LockWait;
use Tuxxedo\Database\Query\Statement\Order\OrderDirection;
use Tuxxedo\Database\Query\Statement\Window\WindowFunction;
use Tuxxedo\Database\Query\Statement\Window\WindowInterface;
use Tuxxedo\Database\SqlException;

interface SelectStatementInterface extends WhereStatementInterface, SubqueryRenderableInterface, WithStatementInterface
{
    public function select(
        string ...$columns,
    ): static;

    public function alias(
        string $alias,
    ): static;

    public function selectAs(
        string $column,
        string $alias,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectAggregate(
        AggregateFunction $function,
        ?string $column = null,
        ?string $alias = null,
        bool $distinct = false,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectCount(
        ?string $column = null,
        ?string $alias = null,
        bool $distinct = false,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectSum(
        string $column,
        ?string $alias = null,
        bool $distinct = false,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectAvg(
        string $column,
        ?string $alias = null,
        bool $distinct = false,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectMin(
        string $column,
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectMax(
        string $column,
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectWindow(
        WindowFunction $function,
        ?string $alias = null,
        ?\Closure $over = null,
        ?string $column = null,
        ?int $argument = null,
        string|int|float|bool|null $default = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectRowNumber(
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectRank(
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectDenseRank(
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectPercentRank(
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectCumeDist(
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectNtile(
        int $buckets,
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectLag(
        string $column,
        ?string $alias = null,
        ?\Closure $over = null,
        int $offset = 1,
        string|int|float|bool|null $default = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectLead(
        string $column,
        ?string $alias = null,
        ?\Closure $over = null,
        int $offset = 1,
        string|int|float|bool|null $default = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectFirstValue(
        string $column,
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectLastValue(
        string $column,
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @param (\Closure(WindowInterface): void)|null $over
     *
     * @throws SqlException
     */
    public function selectNthValue(
        string $column,
        int $n,
        ?string $alias = null,
        ?\Closure $over = null,
    ): static;

    /**
     * @throws SqlException
     */
    public function havingCount(
        int $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $column = null,
        bool $distinct = false,
    ): static;

    /**
     * @throws SqlException
     */
    public function havingSum(
        string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        bool $distinct = false,
    ): static;

    /**
     * @throws SqlException
     */
    public function havingAvg(
        string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        bool $distinct = false,
    ): static;

    /**
     * @throws SqlException
     */
    public function havingMin(
        string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @throws SqlException
     */
    public function havingMax(
        string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @throws SqlException
     */
    public function orHavingCount(
        int $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $column = null,
        bool $distinct = false,
    ): static;

    /**
     * @throws SqlException
     */
    public function orHavingSum(
        string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        bool $distinct = false,
    ): static;

    /**
     * @throws SqlException
     */
    public function orHavingAvg(
        string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        bool $distinct = false,
    ): static;

    /**
     * @throws SqlException
     */
    public function orHavingMin(
        string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @throws SqlException
     */
    public function orHavingMax(
        string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    public function selectRaw(
        string $sql,
        ?string $alias = null,
    ): static;

    /**
     * @throws SqlException
     */
    public function havingAggregate(
        AggregateFunction $function,
        ?string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        bool $distinct = false,
    ): static;

    /**
     * @throws SqlException
     */
    public function orHavingAggregate(
        AggregateFunction $function,
        ?string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        bool $distinct = false,
    ): static;

    public function selectSubquery(
        SubqueryRenderableInterface $subquery,
        string $alias,
    ): static;

    public function distinct(): static;

    public function orderBy(
        string $column,
        OrderDirection|string $direction = OrderDirection::ASC,
    ): static;

    public function orderBySubquery(
        SubqueryRenderableInterface $subquery,
        OrderDirection|string $direction = OrderDirection::ASC,
    ): static;

    /**
     * @throws DatabaseException
     * @throws SqlException
     */
    public function orderByFullTextRelevance(
        string $column,
        string $search,
        OrderDirection|string $direction = OrderDirection::DESC,
    ): static;

    public function groupBy(
        string ...$columns,
    ): static;

    public function having(
        string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    public function orHaving(
        string $column,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @param non-empty-array<string|int|float|bool|null> $values
     */
    public function havingIn(
        string $column,
        array $values,
    ): static;

    /**
     * @param non-empty-array<string|int|float|bool|null> $values
     */
    public function havingNotIn(
        string $column,
        array $values,
    ): static;

    public function havingNull(
        string $column,
    ): static;

    public function havingNotNull(
        string $column,
    ): static;

    /**
     * @param non-empty-array<string|int|float|bool|null> $values
     */
    public function orHavingIn(
        string $column,
        array $values,
    ): static;

    /**
     * @param non-empty-array<string|int|float|bool|null> $values
     */
    public function orHavingNotIn(
        string $column,
        array $values,
    ): static;

    public function orHavingNull(
        string $column,
    ): static;

    public function orHavingNotNull(
        string $column,
    ): static;

    public function havingBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
        BetweenOperator|string $operator = BetweenOperator::BETWEEN,
    ): static;

    public function havingNotBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
    ): static;

    public function orHavingBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
        BetweenOperator|string $operator = BetweenOperator::BETWEEN,
    ): static;

    public function orHavingNotBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
    ): static;

    public function limit(
        int $limit,
        ?int $offset = null,
    ): static;

    public function lock(
        LockMode $mode = LockMode::UPDATE,
        LockWait $wait = LockWait::WAIT,
    ): static;

    /**
     * @template TClassName of object
     *
     * @param class-string<TClassName>|class-string<TClassName&HydratableInterface>|\Closure(mixed[] $properties): TClassName $class
     * @return TClassName|null
     *
     * @throws DatabaseException
     * @throws SqlException
     */
    #[\NoDiscard]
    public function fetch(
        string|\Closure $class,
        ?HydratorInterface $hydrator = null,
        ?ConnectionInterface $connection = null,
    ): ?object;

    /**
     * @template TClassName of object
     *
     * @param class-string<TClassName>|class-string<TClassName&HydratableInterface>|\Closure(mixed[] $properties): TClassName $class
     * @return \Generator<int, TClassName>
     *
     * @throws DatabaseException
     * @throws SqlException
     */
    #[\NoDiscard]
    public function fetchAll(
        string|\Closure $class,
        ?HydratorInterface $hydrator = null,
        ?ConnectionInterface $connection = null,
    ): \Generator;
}
