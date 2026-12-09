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

namespace Tuxxedo\Model;

use Tuxxedo\Database\Query\Statement\Condition\ConditionOperator;
use Tuxxedo\Database\Query\Statement\Join\JoinConditionInterface;
use Tuxxedo\Database\Query\Statement\Order\OrderDirection;
use Tuxxedo\Database\Query\Statement\SelectStatementInterface;
use Tuxxedo\Database\Query\Statement\SubqueryRenderableInterface;
use Tuxxedo\Database\Query\Statement\WhereStatementInterface;
use Tuxxedo\Database\SqlException;
use Tuxxedo\Pagination\PagedInterface;

/**
 * @template TModel of object
 *
 * @extends PagedInterface<TModel>
 * @extends \IteratorAggregate<int, TModel>
 * @extends \ArrayAccess<int, TModel>
 */
interface QueryableInterface extends PagedInterface, \IteratorAggregate, \Countable, \ArrayAccess
{
    public int $totalCount {
        get;
    }

    /**
     * @var int<0, max>
     */
    public int $count {
        get;
    }

    /**
     * @return \Generator<int, TModel>
     */
    public function getIterator(): \Generator;

    #[\NoDiscard]
    public function isMaterialized(): bool;

    /**
     * @throws ModelException
     */
    #[\NoDiscard]
    public function toSelect(): SelectStatementInterface;

    /**
     * @param SubqueryRenderableInterface|string|int|float|bool|null|non-empty-array<string|int|float|bool|null> $value
     */
    #[\NoDiscard]
    public function where(
        string $column,
        SubqueryRenderableInterface|string|int|float|bool|null|array $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @param SubqueryRenderableInterface|string|int|float|bool|null|non-empty-array<string|int|float|bool|null> $value
     */
    #[\NoDiscard]
    public function orWhere(
        string $column,
        SubqueryRenderableInterface|string|int|float|bool|null|array $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    #[\NoDiscard]
    public function whereNull(
        string $column,
    ): static;

    #[\NoDiscard]
    public function whereNotNull(
        string $column,
    ): static;

    #[\NoDiscard]
    public function orWhereNull(
        string $column,
    ): static;

    #[\NoDiscard]
    public function orWhereNotNull(
        string $column,
    ): static;

    /**
     * @param SubqueryRenderableInterface|non-empty-array<string|int|float|bool|null> $values
     */
    #[\NoDiscard]
    public function whereIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static;

    /**
     * @param SubqueryRenderableInterface|non-empty-array<string|int|float|bool|null> $values
     */
    #[\NoDiscard]
    public function whereNotIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static;

    /**
     * @param SubqueryRenderableInterface|non-empty-array<string|int|float|bool|null> $values
     */
    #[\NoDiscard]
    public function orWhereIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static;

    /**
     * @param SubqueryRenderableInterface|non-empty-array<string|int|float|bool|null> $values
     */
    #[\NoDiscard]
    public function orWhereNotIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static;

    #[\NoDiscard]
    public function whereBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
    ): static;

    #[\NoDiscard]
    public function whereNotBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
    ): static;

    #[\NoDiscard]
    public function orWhereBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
    ): static;

    #[\NoDiscard]
    public function orWhereNotBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
    ): static;

    #[\NoDiscard]
    public function whereColumn(
        string $column,
        string $other,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    #[\NoDiscard]
    public function orWhereColumn(
        string $column,
        string $other,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @param array<string, string|int|float|bool|null> $bindings
     */
    #[\NoDiscard]
    public function whereRaw(
        string $sql,
        array $bindings = [],
    ): static;

    #[\NoDiscard]
    public function whereLike(
        string $column,
        string $pattern,
    ): static;

    #[\NoDiscard]
    public function whereNotLike(
        string $column,
        string $pattern,
    ): static;

    #[\NoDiscard]
    public function orWhereLike(
        string $column,
        string $pattern,
    ): static;

    #[\NoDiscard]
    public function orWhereNotLike(
        string $column,
        string $pattern,
    ): static;

    /**
     * @param non-empty-list<string> $columns
     */
    #[\NoDiscard]
    public function whereFullText(
        array $columns,
        string $search,
    ): static;

    /**
     * @param non-empty-list<string> $columns
     */
    #[\NoDiscard]
    public function orWhereFullText(
        array $columns,
        string $search,
    ): static;

    #[\NoDiscard]
    public function whereSubquery(
        SubqueryRenderableInterface $subquery,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    #[\NoDiscard]
    public function orWhereSubquery(
        SubqueryRenderableInterface $subquery,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @param (\Closure(JoinConditionInterface): void)|null $on
     */
    #[\NoDiscard]
    public function innerJoin(
        string $table,
        ?string $first = null,
        ?string $second = null,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $alias = null,
        ?\Closure $on = null,
    ): static;

    /**
     * @param (\Closure(JoinConditionInterface): void)|null $on
     */
    #[\NoDiscard]
    public function leftJoin(
        string $table,
        ?string $first = null,
        ?string $second = null,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $alias = null,
        ?\Closure $on = null,
    ): static;

    /**
     * @param (\Closure(JoinConditionInterface): void)|null $on
     */
    #[\NoDiscard]
    public function rightJoin(
        string $table,
        ?string $first = null,
        ?string $second = null,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $alias = null,
        ?\Closure $on = null,
    ): static;

    #[\NoDiscard]
    public function crossJoin(
        string $table,
        ?string $alias = null,
    ): static;

    #[\NoDiscard]
    public function whereColumnStartsWith(
        string $column,
        string $prefixColumn,
    ): static;

    #[\NoDiscard]
    public function orWhereColumnStartsWith(
        string $column,
        string $prefixColumn,
    ): static;

    #[\NoDiscard]
    public function whereStartsWith(
        string $column,
        string $prefix,
    ): static;

    #[\NoDiscard]
    public function orWhereStartsWith(
        string $column,
        string $prefix,
    ): static;

    #[\NoDiscard]
    public function whereMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static;

    #[\NoDiscard]
    public function whereNotMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static;

    #[\NoDiscard]
    public function orWhereMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static;

    #[\NoDiscard]
    public function orWhereNotMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static;

    #[\NoDiscard]
    public function orderBy(
        string $column,
        OrderDirection|string $direction = OrderDirection::ASC,
    ): static;

    #[\NoDiscard]
    public function orderBySubquery(
        SubqueryRenderableInterface $subquery,
        OrderDirection|string $direction = OrderDirection::ASC,
    ): static;

    /**
     * @throws SqlException
     */
    #[\NoDiscard]
    public function orderByFullTextRelevance(
        string $column,
        string $search,
        OrderDirection|string $direction = OrderDirection::DESC,
    ): static;

    #[\NoDiscard]
    public function page(
        int $limit,
        ?int $offset = null,
    ): static;

    #[\NoDiscard]
    public function whereExists(
        SubqueryRenderableInterface $subquery,
    ): static;

    #[\NoDiscard]
    public function whereNotExists(
        SubqueryRenderableInterface $subquery,
    ): static;

    #[\NoDiscard]
    public function orWhereExists(
        SubqueryRenderableInterface $subquery,
    ): static;

    #[\NoDiscard]
    public function orWhereNotExists(
        SubqueryRenderableInterface $subquery,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function whereHas(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
        ConditionOperator|string $operator = ConditionOperator::GREATER_THAN_OR_EQUAL,
        int $count = 1,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function whereDoesntHave(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function orWhereHas(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function orWhereDoesntHave(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function withCount(
        string $relationName,
        ?string $alias = null,
        ?\Closure $callback = null,
        bool $distinct = false,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function withSum(
        string $relationName,
        string $column,
        ?string $alias = null,
        ?\Closure $callback = null,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function withAvg(
        string $relationName,
        string $column,
        ?string $alias = null,
        ?\Closure $callback = null,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function withMin(
        string $relationName,
        string $column,
        ?string $alias = null,
        ?\Closure $callback = null,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function withMax(
        string $relationName,
        string $column,
        ?string $alias = null,
        ?\Closure $callback = null,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function orderByCount(
        string $relationName,
        OrderDirection|string $direction = OrderDirection::ASC,
        ?\Closure $callback = null,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function orderBySum(
        string $relationName,
        string $column,
        OrderDirection|string $direction = OrderDirection::ASC,
        ?\Closure $callback = null,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function orderByAvg(
        string $relationName,
        string $column,
        OrderDirection|string $direction = OrderDirection::ASC,
        ?\Closure $callback = null,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function orderByMin(
        string $relationName,
        string $column,
        OrderDirection|string $direction = OrderDirection::ASC,
        ?\Closure $callback = null,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function orderByMax(
        string $relationName,
        string $column,
        OrderDirection|string $direction = OrderDirection::ASC,
        ?\Closure $callback = null,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function withAggregate(
        string $property,
        ?\Closure $callback = null,
        mixed ...$arguments,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    #[\NoDiscard]
    public function orderByAggregate(
        string $property,
        OrderDirection|string $direction = OrderDirection::ASC,
        ?\Closure $callback = null,
        mixed ...$arguments,
    ): static;

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     * @return static
     */
    #[\NoDiscard]
    public function whereGroup(
        \Closure $callback,
    ): static;

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     * @return static
     */
    #[\NoDiscard]
    public function orWhereGroup(
        \Closure $callback,
    ): static;

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     * @return static
     */
    #[\NoDiscard]
    public function whereNot(
        \Closure $callback,
    ): static;

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     * @return static
     */
    #[\NoDiscard]
    public function orWhereNot(
        \Closure $callback,
    ): static;

    /**
     * @return TModel|null
     */
    #[\NoDiscard]
    public function first(): ?object;

    /**
     * @return \Generator<int, TModel>
     */
    #[\NoDiscard]
    public function fetchAll(): \Generator;
}
