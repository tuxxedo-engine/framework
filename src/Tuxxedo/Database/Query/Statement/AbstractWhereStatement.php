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
use Tuxxedo\Database\Query\Dialect\DialectInterface;
use Tuxxedo\Database\Query\FullText\FullText;
use Tuxxedo\Database\Query\Statement\CommonTable\CommonTableExpressions;
use Tuxxedo\Database\Query\Statement\Condition\BetweenCondition;
use Tuxxedo\Database\Query\Statement\Condition\BetweenConditionInterface;
use Tuxxedo\Database\Query\Statement\Condition\BetweenOperator;
use Tuxxedo\Database\Query\Statement\Condition\ColumnCondition;
use Tuxxedo\Database\Query\Statement\Condition\ColumnConditionInterface;
use Tuxxedo\Database\Query\Statement\Condition\ColumnStartsWithCondition;
use Tuxxedo\Database\Query\Statement\Condition\ColumnStartsWithConditionInterface;
use Tuxxedo\Database\Query\Statement\Condition\Condition;
use Tuxxedo\Database\Query\Statement\Condition\ConditionConjunction;
use Tuxxedo\Database\Query\Statement\Condition\ConditionInterface;
use Tuxxedo\Database\Query\Statement\Condition\ConditionOperator;
use Tuxxedo\Database\Query\Statement\Condition\ExistsCondition;
use Tuxxedo\Database\Query\Statement\Condition\ExistsConditionInterface;
use Tuxxedo\Database\Query\Statement\Condition\FullTextCondition;
use Tuxxedo\Database\Query\Statement\Condition\FullTextConditionInterface;
use Tuxxedo\Database\Query\Statement\Condition\GroupCondition;
use Tuxxedo\Database\Query\Statement\Condition\GroupConditionInterface;
use Tuxxedo\Database\Query\Statement\Condition\PatternCondition;
use Tuxxedo\Database\Query\Statement\Condition\PatternConditionInterface;
use Tuxxedo\Database\Query\Statement\Condition\RawCondition;
use Tuxxedo\Database\Query\Statement\Condition\RawConditionInterface;
use Tuxxedo\Database\Query\Statement\Condition\SubqueryComparisonCondition;
use Tuxxedo\Database\Query\Statement\Condition\SubqueryComparisonConditionInterface;
use Tuxxedo\Database\Query\Statement\Condition\SubqueryCondition;
use Tuxxedo\Database\Query\Statement\Condition\SubqueryConditionInterface;
use Tuxxedo\Database\Query\Statement\Join\Join;
use Tuxxedo\Database\Query\Statement\Join\JoinCondition;
use Tuxxedo\Database\Query\Statement\Join\JoinConditionInterface;
use Tuxxedo\Database\Query\Statement\Join\JoinInterface;
use Tuxxedo\Database\Query\Statement\Join\JoinType;
use Tuxxedo\Database\SqlException;

abstract class AbstractWhereStatement extends AbstractStatement implements WhereStatementInterface
{
    /**
     * @var list<ConditionInterface|BetweenCondition|ColumnCondition|RawCondition|SubqueryCondition|SubqueryComparisonCondition|ExistsCondition|GroupCondition|FullTextCondition|ColumnStartsWithCondition|PatternCondition>
     */
    protected array $conditions = [];

    /**
     * @var JoinInterface[]
     */
    protected array $joins = [];

    /**
     * @var \WeakMap<ConnectionInterface, array<string, true>>|null
     */
    private static ?\WeakMap $verifiedFullTextIndexes = null;

    private int $subqueryCounter = 0;

    protected int $parameterCounter = 0;

    protected ?CommonTableExpressions $commonTableExpressions = null;

    /**
     * @param list<string> $columns
     *
     * @throws SqlException
     */
    protected function addCommonTableExpression(
        string $name,
        SubqueryRenderableInterface $query,
        ?SubqueryRenderableInterface $recursive = null,
        array $columns = [],
        bool $distinct = false,
    ): void {
        $this->commonTableExpressions ??= new CommonTableExpressions();

        $this->commonTableExpressions->add(
            name: $name,
            query: $query,
            recursive: $recursive,
            columns: $columns,
            distinct: $distinct,
        );
    }

    /**
     * @throws SqlException
     */
    protected function generateWithSql(
        DialectInterface $dialect,
    ): string {
        if ($this->commonTableExpressions === null) {
            return '';
        }

        $rendered = $this->commonTableExpressions->render(
            dialect: $dialect,
            parameterPrefix: '',
        );

        foreach ($rendered['parameters'] as $key => $value) {
            $this->parameters[$key] = $value;
        }

        return $rendered['sql'];
    }

    protected function nextParameterOffset(): int
    {
        return $this->parameterCounter++;
    }

    protected function generateWhereSql(
        DialectInterface $dialect,
    ): string {
        return $this->generateJoinSql($dialect) . $this->generateConditionSql($dialect);
    }

    protected function generateJoinSql(
        DialectInterface $dialect,
    ): string {
        $sql = '';

        foreach ($this->joins as $join) {
            $type = match ($join->type) {
                JoinType::INNER => 'INNER JOIN',
                JoinType::LEFT  => 'LEFT JOIN',
                JoinType::RIGHT => 'RIGHT JOIN',
                JoinType::CROSS => 'CROSS JOIN',
            };

            $sql .= ' ' . $type . ' ' . $this->tableReference($dialect, $join->identifier, $join->alias);

            if (\sizeof($join->conditions) > 0) {
                $sql .= ' ON' . $this->renderConditions($join->conditions, $dialect);
            }
        }

        return $sql;
    }

    protected function generateConditionSql(
        DialectInterface $dialect,
    ): string {
        $sql = '';

        if (\sizeof($this->conditions) > 0) {
            $this->subqueryCounter = 0;
            $sql .= ' WHERE' . $this->renderConditions($this->conditions, $dialect);
        }

        return $sql;
    }

    /**
     * @param list<ConditionInterface|BetweenCondition|ColumnCondition|RawCondition|SubqueryCondition|SubqueryComparisonCondition|ExistsCondition|GroupCondition|FullTextCondition|ColumnStartsWithCondition|PatternCondition> $conditions
     */
    private function renderConditions(
        array $conditions,
        DialectInterface $dialect,
    ): string {
        $sql = '';

        foreach ($conditions as $index => $condition) {
            if ($index > 0) {
                $sql .= ' ' . $condition->conjunction->name;
            }

            $sql .= $this->renderConditionBody($condition, $dialect);
        }

        return $sql;
    }

    private function renderConditionBody(
        ConditionInterface|BetweenCondition|ColumnCondition|RawCondition|SubqueryCondition|SubqueryComparisonCondition|ExistsCondition|GroupCondition|FullTextCondition|ColumnStartsWithCondition|PatternCondition $condition,
        DialectInterface $dialect,
    ): string {
        if ($condition instanceof BetweenConditionInterface) {
            return \sprintf(
                ' %s %s %s AND %s',
                $dialect->qualifiedIdentifier($condition->identifier),
                $condition->operator->value,
                $condition->from,
                $condition->to,
            );
        }

        if ($condition instanceof ColumnStartsWithConditionInterface) {
            return ' ' . $dialect->startsWith(
                $dialect->qualifiedIdentifier($condition->identifier),
                $dialect->qualifiedIdentifier($condition->prefix),
            );
        }

        if ($condition instanceof PatternConditionInterface) {
            return \sprintf(
                " %s %s %s ESCAPE '!'",
                $dialect->qualifiedIdentifier($condition->identifier),
                $dialect->conditionOperator(
                    $condition->negated
                        ? ConditionOperator::NOT_LIKE
                        : ConditionOperator::LIKE,
                ),
                $condition->parameter,
            );
        }

        if ($condition instanceof ColumnConditionInterface) {
            return \sprintf(
                ' %s %s %s',
                $dialect->qualifiedIdentifier($condition->identifier),
                $dialect->conditionOperator($condition->operator),
                $dialect->qualifiedIdentifier($condition->other),
            );
        }

        if ($condition instanceof RawConditionInterface) {
            return ' ' . $condition->sql;
        }

        if ($condition instanceof SubqueryConditionInterface) {
            return \sprintf(
                ' %s %s (%s)',
                $dialect->qualifiedIdentifier($condition->identifier),
                $dialect->conditionOperator($condition->operator),
                $this->renderConditionSubquery(
                    $condition->subquery,
                    $this->subqueryCounter++,
                    $dialect,
                ),
            );
        }

        if ($condition instanceof SubqueryComparisonConditionInterface) {
            return \sprintf(
                ' (%s) %s %s',
                $this->renderConditionSubquery(
                    $condition->subquery,
                    $this->subqueryCounter++,
                    $dialect,
                ),
                $dialect->conditionOperator($condition->operator),
                $condition->parameter,
            );
        }

        if ($condition instanceof ExistsConditionInterface) {
            return ($condition->negated ? ' NOT EXISTS (' : ' EXISTS (') .
                $this->renderConditionSubquery(
                    $condition->subquery,
                    $this->subqueryCounter++,
                    $dialect,
                ) .
                ')';
        }

        if ($condition instanceof FullTextConditionInterface) {
            return ' ' . $dialect->fullTextCondition(
                columns: $condition->columns,
                terms: $condition->terms,
            );
        }

        if ($condition instanceof GroupConditionInterface) {
            return ($condition->negated ? ' NOT (' : ' (') . \ltrim($this->renderConditions($condition->conditions, $dialect)) . ')';
        }

        if (
            $condition->operator === ConditionOperator::IS_NULL ||
            $condition->operator === ConditionOperator::IS_NOT_NULL
        ) {
            return \sprintf(
                ' %s %s',
                $dialect->qualifiedIdentifier($condition->identifier),
                $dialect->conditionOperator($condition->operator),
            );
        }

        if (
            $condition->operator === ConditionOperator::IN ||
            $condition->operator === ConditionOperator::NOT_IN
        ) {
            return \sprintf(
                ' %s %s (%s)',
                $dialect->qualifiedIdentifier($condition->identifier),
                $dialect->conditionOperator($condition->operator),
                $condition->parameter,
            );
        }

        return \sprintf(
            ' %s %s %s',
            $dialect->qualifiedIdentifier($condition->identifier),
            $dialect->conditionOperator($condition->operator),
            $condition->parameter,
        );
    }

    public function hasConstraints(): bool
    {
        return $this->hasConditionConstraints() || $this->hasJoinConstraints();
    }

    public function hasConditionConstraints(): bool
    {
        return \sizeof($this->conditions) > 0;
    }

    public function hasJoinConstraints(): bool
    {
        return \sizeof($this->joins) > 0;
    }

    /**
     * @param SubqueryRenderableInterface|string|int|float|bool|null|non-empty-array<string|int|float|bool|null> $value
     */
    public function where(
        string $column,
        SubqueryRenderableInterface|string|int|float|bool|null|array $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static {
        if (\is_string($operator)) {
            $operator = ConditionOperator::fromInput($operator);
        }

        if ($value instanceof SubqueryRenderableInterface) {
            $this->conditions[] = $this->buildSubqueryCondition(
                column: $column,
                operator: $operator,
                conjunction: ConditionConjunction::AND,
                values: $value,
            );

            return $this;
        }

        if (
            \is_array($value) &&
            $operator !== ConditionOperator::IN &&
            $operator !== ConditionOperator::NOT_IN
        ) {
            throw SqlException::fromArrayValueRequiresInOperator(
                operator: $operator,
            );
        }

        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $value;
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::AND,
            identifier: $column,
            operator: $operator,
            parameter: \is_array($value)
                ? ':' . $parameterKey . '[]'
                : ':' . $parameterKey,
        );

        return $this;
    }

    /**
     * @param SubqueryRenderableInterface|string|int|float|bool|null|non-empty-array<string|int|float|bool|null> $value
     */
    public function orWhere(
        string $column,
        SubqueryRenderableInterface|string|int|float|bool|null|array $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static {
        if (\is_string($operator)) {
            $operator = ConditionOperator::fromInput($operator);
        }

        if ($value instanceof SubqueryRenderableInterface) {
            $this->conditions[] = $this->buildSubqueryCondition(
                column: $column,
                operator: $operator,
                conjunction: ConditionConjunction::OR,
                values: $value,
            );

            return $this;
        }

        if (
            \is_array($value) &&
            $operator !== ConditionOperator::IN &&
            $operator !== ConditionOperator::NOT_IN
        ) {
            throw SqlException::fromArrayValueRequiresInOperator(
                operator: $operator,
            );
        }

        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $value;
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::OR,
            identifier: $column,
            operator: $operator,
            parameter: \is_array($value)
                ? ':' . $parameterKey . '[]'
                : ':' . $parameterKey,
        );

        return $this;
    }

    public function orWhereNull(
        string $column,
    ): static {
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::OR,
            identifier: $column,
            operator: ConditionOperator::IS_NULL,
        );

        return $this;
    }

    public function orWhereNotNull(
        string $column,
    ): static {
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::OR,
            identifier: $column,
            operator: ConditionOperator::IS_NOT_NULL,
        );

        return $this;
    }

    public function whereNull(
        string $column,
    ): static {
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::AND,
            identifier: $column,
            operator: ConditionOperator::IS_NULL,
        );

        return $this;
    }

    public function whereNotNull(
        string $column,
    ): static {
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::AND,
            identifier: $column,
            operator: ConditionOperator::IS_NOT_NULL,
        );

        return $this;
    }

    /**
     * @param SubqueryRenderableInterface|non-empty-array<string|int|float|bool|null> $values
     */
    public function whereIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static {
        if ($values instanceof SubqueryRenderableInterface) {
            $this->conditions[] = $this->buildSubqueryCondition(
                column: $column,
                operator: ConditionOperator::IN,
                conjunction: ConditionConjunction::AND,
                values: $values,
            );

            return $this;
        }

        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $values;
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::AND,
            identifier: $column,
            operator: ConditionOperator::IN,
            parameter: ':' . $parameterKey . '[]',
        );

        return $this;
    }

    /**
     * @param SubqueryRenderableInterface|non-empty-array<string|int|float|bool|null> $values
     */
    public function whereNotIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static {
        if ($values instanceof SubqueryRenderableInterface) {
            $this->conditions[] = $this->buildSubqueryCondition(
                column: $column,
                operator: ConditionOperator::NOT_IN,
                conjunction: ConditionConjunction::AND,
                values: $values,
            );

            return $this;
        }

        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $values;
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::AND,
            identifier: $column,
            operator: ConditionOperator::NOT_IN,
            parameter: ':' . $parameterKey . '[]',
        );

        return $this;
    }

    /**
     * @param SubqueryRenderableInterface|non-empty-array<string|int|float|bool|null> $values
     */
    public function orWhereIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static {
        if ($values instanceof SubqueryRenderableInterface) {
            $this->conditions[] = $this->buildSubqueryCondition(
                column: $column,
                operator: ConditionOperator::IN,
                conjunction: ConditionConjunction::OR,
                values: $values,
            );

            return $this;
        }

        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $values;
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::OR,
            identifier: $column,
            operator: ConditionOperator::IN,
            parameter: ':' . $parameterKey . '[]',
        );

        return $this;
    }

    /**
     * @param SubqueryRenderableInterface|non-empty-array<string|int|float|bool|null> $values
     */
    public function orWhereNotIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static {
        if ($values instanceof SubqueryRenderableInterface) {
            $this->conditions[] = $this->buildSubqueryCondition(
                column: $column,
                operator: ConditionOperator::NOT_IN,
                conjunction: ConditionConjunction::OR,
                values: $values,
            );

            return $this;
        }

        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $values;
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::OR,
            identifier: $column,
            operator: ConditionOperator::NOT_IN,
            parameter: ':' . $parameterKey . '[]',
        );

        return $this;
    }

    private function buildSubqueryCondition(
        string $column,
        ConditionOperator $operator,
        ConditionConjunction $conjunction,
        SubqueryRenderableInterface $values,
    ): SubqueryCondition {
        return new SubqueryCondition(
            conjunction: $conjunction,
            identifier: $column,
            operator: $operator,
            subquery: $values,
        );
    }

    private function renderConditionSubquery(
        SubqueryRenderableInterface $subquery,
        int $index,
        DialectInterface $dialect,
    ): string {
        return $this->mergeSubquery(
            subquery: $subquery,
            prefix: 'subq_' . $index . '_',
            dialect: $dialect,
        );
    }

    protected function mergeSubquery(
        SubqueryRenderableInterface $subquery,
        string $prefix,
        DialectInterface $dialect,
    ): string {
        $rendered = $subquery->renderSubquery(
            dialect: $dialect,
            parameterPrefix: $prefix,
        );

        foreach ($rendered['parameters'] as $key => $value) {
            $this->parameters[$key] = $value;
        }

        return $rendered['sql'];
    }

    public function innerJoin(
        string $table,
        ?string $first = null,
        ?string $second = null,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $alias = null,
        ?\Closure $on = null,
    ): static {
        return $this->buildJoin(
            type: JoinType::INNER,
            table: $table,
            first: $first,
            second: $second,
            operator: $operator,
            alias: $alias,
            on: $on,
        );
    }

    public function leftJoin(
        string $table,
        ?string $first = null,
        ?string $second = null,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $alias = null,
        ?\Closure $on = null,
    ): static {
        return $this->buildJoin(
            type: JoinType::LEFT,
            table: $table,
            first: $first,
            second: $second,
            operator: $operator,
            alias: $alias,
            on: $on,
        );
    }

    public function rightJoin(
        string $table,
        ?string $first = null,
        ?string $second = null,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $alias = null,
        ?\Closure $on = null,
    ): static {
        return $this->buildJoin(
            type: JoinType::RIGHT,
            table: $table,
            first: $first,
            second: $second,
            operator: $operator,
            alias: $alias,
            on: $on,
        );
    }

    public function crossJoin(
        string $table,
        ?string $alias = null,
    ): static {
        $this->joins[] = new Join(
            type: JoinType::CROSS,
            identifier: $table,
            alias: $alias,
        );

        return $this;
    }

    public function whereColumnStartsWith(
        string $column,
        string $prefixColumn,
    ): static {
        $this->conditions[] = new ColumnStartsWithCondition(
            conjunction: ConditionConjunction::AND,
            identifier: $column,
            prefix: $prefixColumn,
        );

        return $this;
    }

    public function orWhereColumnStartsWith(
        string $column,
        string $prefixColumn,
    ): static {
        $this->conditions[] = new ColumnStartsWithCondition(
            conjunction: ConditionConjunction::OR,
            identifier: $column,
            prefix: $prefixColumn,
        );

        return $this;
    }

    public function whereStartsWith(
        string $column,
        string $prefix,
    ): static {
        $this->conditions[] = $this->buildStartsWith(
            column: $column,
            prefix: $prefix,
            conjunction: ConditionConjunction::AND,
        );

        return $this;
    }

    public function orWhereStartsWith(
        string $column,
        string $prefix,
    ): static {
        $this->conditions[] = $this->buildStartsWith(
            column: $column,
            prefix: $prefix,
            conjunction: ConditionConjunction::OR,
        );

        return $this;
    }

    public function whereMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static {
        $this->conditions[] = $this->buildMatches(
            column: $column,
            pattern: $pattern,
            wildcard: $wildcard,
            single: $single,
            conjunction: ConditionConjunction::AND,
            negated: false,
        );

        return $this;
    }

    public function whereNotMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static {
        $this->conditions[] = $this->buildMatches(
            column: $column,
            pattern: $pattern,
            wildcard: $wildcard,
            single: $single,
            conjunction: ConditionConjunction::AND,
            negated: true,
        );

        return $this;
    }

    public function orWhereMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static {
        $this->conditions[] = $this->buildMatches(
            column: $column,
            pattern: $pattern,
            wildcard: $wildcard,
            single: $single,
            conjunction: ConditionConjunction::OR,
            negated: false,
        );

        return $this;
    }

    public function orWhereNotMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static {
        $this->conditions[] = $this->buildMatches(
            column: $column,
            pattern: $pattern,
            wildcard: $wildcard,
            single: $single,
            conjunction: ConditionConjunction::OR,
            negated: true,
        );

        return $this;
    }

    public function whereBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
        BetweenOperator|string $operator = BetweenOperator::BETWEEN,
    ): static {
        if (\is_string($operator)) {
            $operator = BetweenOperator::fromInput($operator);
        }

        $parameterKey = 'between_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey . '_from'] = $from;
        $this->parameters[$parameterKey . '_to'] = $to;
        $this->conditions[] = new BetweenCondition(
            conjunction: ConditionConjunction::AND,
            identifier: $column,
            operator: $operator,
            from: ':' . $parameterKey . '_from',
            to: ':' . $parameterKey . '_to',
        );

        return $this;
    }

    public function whereNotBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
    ): static {
        return $this->whereBetween(
            column: $column,
            from: $from,
            to: $to,
            operator: BetweenOperator::NOT_BETWEEN,
        );
    }

    public function orWhereBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
        BetweenOperator|string $operator = BetweenOperator::BETWEEN,
    ): static {
        if (\is_string($operator)) {
            $operator = BetweenOperator::fromInput($operator);
        }

        $parameterKey = 'between_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey . '_from'] = $from;
        $this->parameters[$parameterKey . '_to'] = $to;
        $this->conditions[] = new BetweenCondition(
            conjunction: ConditionConjunction::OR,
            identifier: $column,
            operator: $operator,
            from: ':' . $parameterKey . '_from',
            to: ':' . $parameterKey . '_to',
        );

        return $this;
    }

    public function orWhereNotBetween(
        string $column,
        string|int|float|bool $from,
        string|int|float|bool $to,
    ): static {
        return $this->orWhereBetween(
            column: $column,
            from: $from,
            to: $to,
            operator: BetweenOperator::NOT_BETWEEN,
        );
    }

    public function whereLike(
        string $column,
        string $pattern,
    ): static {
        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $pattern;
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::AND,
            identifier: $column,
            operator: ConditionOperator::LIKE,
            parameter: ':' . $parameterKey,
        );

        return $this;
    }

    public function whereNotLike(
        string $column,
        string $pattern,
    ): static {
        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $pattern;
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::AND,
            identifier: $column,
            operator: ConditionOperator::NOT_LIKE,
            parameter: ':' . $parameterKey,
        );

        return $this;
    }

    public function orWhereLike(
        string $column,
        string $pattern,
    ): static {
        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $pattern;
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::OR,
            identifier: $column,
            operator: ConditionOperator::LIKE,
            parameter: ':' . $parameterKey,
        );

        return $this;
    }

    public function orWhereNotLike(
        string $column,
        string $pattern,
    ): static {
        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $pattern;
        $this->conditions[] = new Condition(
            conjunction: ConditionConjunction::OR,
            identifier: $column,
            operator: ConditionOperator::NOT_LIKE,
            parameter: ':' . $parameterKey,
        );

        return $this;
    }

    public function whereFullText(
        array $columns,
        string $search,
    ): static {
        return $this->addFullTextCondition(
            columns: $columns,
            search: $search,
            conjunction: ConditionConjunction::AND,
        );
    }

    public function orWhereFullText(
        array $columns,
        string $search,
    ): static {
        return $this->addFullTextCondition(
            columns: $columns,
            search: $search,
            conjunction: ConditionConjunction::OR,
        );
    }

    public function whereColumn(
        string $column,
        string $other,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static {
        if (\is_string($operator)) {
            $operator = ConditionOperator::fromInput($operator);
        }

        $this->conditions[] = new ColumnCondition(
            conjunction: ConditionConjunction::AND,
            identifier: $column,
            operator: $operator,
            other: $other,
        );

        return $this;
    }

    public function orWhereColumn(
        string $column,
        string $other,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static {
        if (\is_string($operator)) {
            $operator = ConditionOperator::fromInput($operator);
        }

        $this->conditions[] = new ColumnCondition(
            conjunction: ConditionConjunction::OR,
            identifier: $column,
            operator: $operator,
            other: $other,
        );

        return $this;
    }

    /**
     * @param array<string, string|int|float|bool|null> $bindings
     */
    public function whereRaw(
        string $sql,
        array $bindings = [],
    ): static {
        $prefix = 'raw_' . $this->nextParameterOffset() . '_';

        $rewritten = \preg_replace_callback(
            '/(?<!:):([a-zA-Z_][a-zA-Z0-9_]*)/',
            static fn (array $matches): string => isset($bindings[$matches[1]])
                ? ':' . $prefix . $matches[1]
                : $matches[0],
            $sql,
        );

        foreach ($bindings as $key => $value) {
            $this->parameters[$prefix . $key] = $value;
        }

        $this->conditions[] = new RawCondition(
            conjunction: ConditionConjunction::AND,
            sql: $rewritten ?? $sql,
        );

        return $this;
    }

    public function whereSubquery(
        SubqueryRenderableInterface $subquery,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static {
        $this->conditions[] = $this->buildSubqueryComparison(
            subquery: $subquery,
            value: $value,
            operator: $operator,
            conjunction: ConditionConjunction::AND,
        );

        return $this;
    }

    public function orWhereSubquery(
        SubqueryRenderableInterface $subquery,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static {
        $this->conditions[] = $this->buildSubqueryComparison(
            subquery: $subquery,
            value: $value,
            operator: $operator,
            conjunction: ConditionConjunction::OR,
        );

        return $this;
    }

    public function whereExists(
        SubqueryRenderableInterface $subquery,
    ): static {
        $this->conditions[] = $this->buildExists(
            subquery: $subquery,
            conjunction: ConditionConjunction::AND,
            negated: false,
        );

        return $this;
    }

    public function whereNotExists(
        SubqueryRenderableInterface $subquery,
    ): static {
        $this->conditions[] = $this->buildExists(
            subquery: $subquery,
            conjunction: ConditionConjunction::AND,
            negated: true,
        );

        return $this;
    }

    public function orWhereExists(
        SubqueryRenderableInterface $subquery,
    ): static {
        $this->conditions[] = $this->buildExists(
            subquery: $subquery,
            conjunction: ConditionConjunction::OR,
            negated: false,
        );

        return $this;
    }

    public function orWhereNotExists(
        SubqueryRenderableInterface $subquery,
    ): static {
        $this->conditions[] = $this->buildExists(
            subquery: $subquery,
            conjunction: ConditionConjunction::OR,
            negated: true,
        );

        return $this;
    }

    /**
     * @throws SqlException
     */
    /**
     * @throws SqlException
     */
    private function buildSubqueryComparison(
        SubqueryRenderableInterface $subquery,
        string|int|float|bool|null $value,
        ConditionOperator|string $operator,
        ConditionConjunction $conjunction,
    ): SubqueryComparisonCondition {
        if (\is_string($operator)) {
            $operator = ConditionOperator::fromInput($operator);
        }

        if (
            $operator === ConditionOperator::IN ||
            $operator === ConditionOperator::NOT_IN ||
            $operator === ConditionOperator::IS_NULL ||
            $operator === ConditionOperator::IS_NOT_NULL
        ) {
            throw SqlException::fromUnsupportedSubqueryComparisonOperator(
                operator: $operator,
            );
        }

        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $value;

        return new SubqueryComparisonCondition(
            conjunction: $conjunction,
            subquery: $subquery,
            operator: $operator,
            parameter: ':' . $parameterKey,
        );
    }

    /**
     * @param (\Closure(JoinConditionInterface): void)|null $on
     *
     * @throws SqlException
     */
    private function buildJoin(
        JoinType $type,
        string $table,
        ?string $first,
        ?string $second,
        ConditionOperator|string $operator,
        ?string $alias,
        ?\Closure $on,
    ): static {
        if (\is_string($operator)) {
            $operator = ConditionOperator::fromInput($operator);
        }

        if ($on !== null) {
            if ($first !== null || $second !== null) {
                throw SqlException::fromInvalidJoinCondition(
                    table: $table,
                );
            }

            $before = \sizeof($this->conditions);

            $on(new JoinCondition($this));

            $conditions = \array_slice($this->conditions, $before);
            $this->conditions = \array_slice($this->conditions, 0, $before);
        } elseif ($first !== null && $second !== null) {
            $conditions = [
                new ColumnCondition(
                    conjunction: ConditionConjunction::AND,
                    identifier: $first,
                    operator: $operator,
                    other: $second,
                ),
            ];
        } else {
            $conditions = [];
        }

        if (\sizeof($conditions) === 0) {
            throw SqlException::fromInvalidJoinCondition(
                table: $table,
            );
        }

        $this->joins[] = new Join(
            type: $type,
            identifier: $table,
            alias: $alias,
            conditions: $conditions,
        );

        return $this;
    }

    private function buildStartsWith(
        string $column,
        string $prefix,
        ConditionConjunction $conjunction,
    ): PatternCondition {
        return $this->buildPattern(
            column: $column,
            pattern: self::escapePattern($prefix) . '%',
            conjunction: $conjunction,
            negated: false,
        );
    }

    /**
     * @throws SqlException
     */
    private function buildMatches(
        string $column,
        string $pattern,
        string $wildcard,
        string $single,
        ConditionConjunction $conjunction,
        bool $negated,
    ): PatternCondition {
        if (
            \mb_strlen($wildcard, 'UTF-8') !== 1 ||
            \mb_strlen($single, 'UTF-8') !== 1 ||
            $wildcard === $single
        ) {
            throw SqlException::fromInvalidMatchWildcard(
                wildcard: $wildcard,
                single: $single,
            );
        }

        $translated = '';

        foreach (\mb_str_split($pattern, 1, 'UTF-8') as $character) {
            $translated .= match ($character) {
                $wildcard => '%',
                $single => '_',
                default => self::escapePattern($character),
            };
        }

        return $this->buildPattern(
            column: $column,
            pattern: $translated,
            conjunction: $conjunction,
            negated: $negated,
        );
    }

    private function buildPattern(
        string $column,
        string $pattern,
        ConditionConjunction $conjunction,
        bool $negated,
    ): PatternCondition {
        $parameterKey = 'where_' . $this->nextParameterOffset();

        $this->parameters[$parameterKey] = $pattern;

        return new PatternCondition(
            conjunction: $conjunction,
            identifier: $column,
            parameter: ':' . $parameterKey,
            negated: $negated,
        );
    }

    private static function escapePattern(
        string $value,
    ): string {
        return \str_replace(
            [
                '!',
                '%',
                '_',
            ],
            [
                '!!',
                '!%',
                '!_',
            ],
            $value,
        );
    }

    protected function tableReference(
        DialectInterface $dialect,
        string $table,
        ?string $alias,
    ): string {
        return $alias === null
            ? $dialect->identifier($table)
            : $dialect->identifier($table) . ' AS ' . $dialect->identifier($alias);
    }

    private function buildExists(
        SubqueryRenderableInterface $subquery,
        ConditionConjunction $conjunction,
        bool $negated,
    ): ExistsCondition {
        return new ExistsCondition(
            conjunction: $conjunction,
            negated: $negated,
            subquery: $subquery,
        );
    }

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     */
    public function whereGroup(
        \Closure $callback,
    ): static {
        return $this->buildGroup(
            callback: $callback,
            conjunction: ConditionConjunction::AND,
            negated: false,
        );
    }

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     */
    public function orWhereGroup(
        \Closure $callback,
    ): static {
        return $this->buildGroup(
            callback: $callback,
            conjunction: ConditionConjunction::OR,
            negated: false,
        );
    }

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     */
    public function whereNot(
        \Closure $callback,
    ): static {
        return $this->buildGroup(
            callback: $callback,
            conjunction: ConditionConjunction::AND,
            negated: true,
        );
    }

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     */
    public function orWhereNot(
        \Closure $callback,
    ): static {
        return $this->buildGroup(
            callback: $callback,
            conjunction: ConditionConjunction::OR,
            negated: true,
        );
    }

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     */
    private function buildGroup(
        \Closure $callback,
        ConditionConjunction $conjunction,
        bool $negated,
    ): static {
        $before = \sizeof($this->conditions);

        $callback($this);

        if (\sizeof($this->conditions) === $before) {
            return $this;
        }

        $added = \array_slice($this->conditions, $before);
        $this->conditions = \array_slice($this->conditions, 0, $before);
        $this->conditions[] = new GroupCondition(
            conjunction: $conjunction,
            negated: $negated,
            conditions: $added,
        );

        return $this;
    }

    /**
     * @param list<string> $columns
     *
     * @throws DatabaseException
     * @throws SqlException
     */
    private function addFullTextCondition(
        array $columns,
        string $search,
        ConditionConjunction $conjunction,
    ): static {
        if ($columns === []) {
            throw SqlException::fromFullTextWithoutColumns(); // @codeCoverageIgnore
        }

        $this->verifyFullTextIndex($columns);

        $this->conditions[] = new FullTextCondition(
            conjunction: $conjunction,
            columns: $columns,
            terms: FullText::terms($search),
        );

        return $this;
    }

    /**
     * @param non-empty-list<string> $columns
     *
     * @throws DatabaseException
     * @throws SqlException
     */
    private function verifyFullTextIndex(
        array $columns,
    ): void {
        $connection = $this->connection;

        if ($connection === null) {
            throw DatabaseException::fromNoConnectionAvailable();
        }

        $connection->dialect->fullTextCondition(
            columns: $columns,
            terms: [],
        );

        $table = null;
        $names = [];

        foreach ($columns as $column) {
            $separator = \strrpos($column, '.');
            $columnTable = $separator === false
                ? $this->table
                : \substr($column, 0, $separator);

            if ($table !== null && $table !== $columnTable) {
                throw SqlException::fromFullTextColumnsSpanTables(
                    columns: $columns,
                );
            }

            $table = $columnTable;
            $names[] = $separator === false
                ? $column
                : \substr($column, $separator + 1);
        }

        /** @var string $table */
        $index = FullText::indexName(
            table: $table,
            columns: $names,
        );

        self::$verifiedFullTextIndexes ??= new \WeakMap();
        $verified = self::$verifiedFullTextIndexes[$connection] ?? [];

        if (isset($verified[$table . '.' . $index])) {
            return;
        }

        $prepared = $connection->dialect->indexExists(
            table: $table,
            name: $index,
        );

        $result = $connection->query(
            sql: $prepared->sql,
            parameters: $prepared->parameters,
        );

        if (!$connection->dialect->interpretBoolean($result->fetchRow()[0])) {
            throw SqlException::fromFullTextIndexMissing(
                table: $table,
                index: $index,
            );
        }

        $verified[$table . '.' . $index] = true;
        self::$verifiedFullTextIndexes[$connection] = $verified;
    }
}
