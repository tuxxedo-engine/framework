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

namespace Unit\Collection;

use Fixture\Collection\IntTestEnum;
use Fixture\Collection\StringTestEnum;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Collection\Collection;
use Tuxxedo\Collection\CollectionException;
use Tuxxedo\Intl\Locale;

class CollectionTest extends TestCase
{
    /**
     * @param string ...$values
     * @return Collection<int, string>
     */
    private function strings(
        string ...$values,
    ): Collection {
        return new Collection(
            \array_values($values),
        );
    }

    /**
     * @return Collection<int, int>
     */
    private function intRange(
        int $start,
        int $end,
    ): Collection {
        return new Collection(
            \range($start, $end),
        );
    }

    /**
     * @param int ...$values
     * @return Collection<int, int>
     */
    private function ints(
        int ...$values,
    ): Collection {
        return new Collection(
            \array_values($values),
        );
    }

    public function testCreate(): void
    {
        $collection = $this->strings('Hello', 'World');

        self::assertSame($collection->current(), 'Hello');
    }

    public function testCount(): void
    {
        $collection = $this->strings('Kalle', 'Christopher', 'Ali');

        self::assertSame($collection->count(), 3);
    }

    public function testIterate(): void
    {
        $i = 0;
        $collection = $this->strings('Foo', 'Bar');

        foreach ($collection as $value) {
            self::assertTrue($collection->containsKey($collection->key()));
            self::assertTrue($collection->contains($value));

            $i++;
        }

        self::assertSame($collection->count(), $i);
    }

    public function testKeyThrowsWhenIteratorInvalid(): void
    {
        $collection = new Collection([]);

        $this->expectException(CollectionException::class);
        $collection->key();
    }

    public function testContainsKey(): void
    {
        $collection = $this->strings('Foo', 'Bar', 'Baz');

        self::assertFalse($collection->containsKey());
        self::assertFalse($collection->containsKey(3));
    }

    public function testMap(): void
    {
        $collection = $this->strings('Lorem', 'Ipsum');
        $collection->map(\strtoupper(...));

        self::assertSame($collection->values(), ['LOREM', 'IPSUM']);

        $collection->map(
            static fn (string $v): string => \substr($v, 0, 1),
        );

        self::assertSame($collection->values(), ['L', 'I']);
    }

    public function testFilter(): void
    {
        $scandinavia = ['DK', 'NO', 'SE'];
        $republics = ['FI', 'IS'];
        $nordics = $scandinavia + $republics;

        $collection = $this->strings(...$nordics);
        $collection->filter(
            static fn (string $v): bool => \in_array($v, $scandinavia, true),
        );

        self::assertSame($collection->values(), $scandinavia);
        self::assertSame($collection->count(), 3);
    }

    public function testMerge(): void
    {
        $scandinavia = $this->strings('DK', 'NO', 'SE');
        $republics = $this->strings('FI', 'IS');

        /** @var Collection<int, string> $nordics */
        $nordics = new Collection();

        $nordics = $nordics->merge($scandinavia)->merge($republics);

        self::assertSame($nordics->count(), 5);
        self::assertTrue($nordics->contains('FI'));
    }

    public function testContains(): void
    {
        $range1 = $this->intRange(1, 10);
        $range2 = $this->intRange(1, 100);

        self::assertTrue($range1->contains(8));
        self::assertFalse($range1->contains(42));

        self::assertFalse($range1->contains());
        self::assertTrue($range2->contains($range1));
        self::assertFalse($range1->contains($range2));
        self::assertTrue($range1->contains($range1));
    }

    public function testArrayAccess(): void
    {
        $ints = $this->intRange(1, 5);
        $strings = $this->strings('Foo', 'Bar', 'Baz');

        self::assertSame($ints[2], 3);
        self::assertTrue(isset($strings[2]));

        unset($strings[2]);

        self::assertFalse(isset($strings[2]));

        $strings[2] = 'qux';

        self::assertSame($strings[2], 'qux');
    }

    public function testArrayAccessAppend(): void
    {
        $strings = $this->strings('Foo', 'Bar');

        $strings[] = 'Baz';

        self::assertCount(3, $strings);
        self::assertSame($strings[2], 'Baz');
        self::assertSame($strings->last(), 'Baz');
    }

    public function testAppend(): void
    {
        $range = $this->intRange(1, 4);
        $range->append(5);

        self::assertSame($range->last(), 5);
    }

    public function testPop(): void
    {
        $strings = $this->strings('Kalle', 'Christopher', 'Ali');
        $strings->pop();

        self::assertFalse($strings->contains('Ali'));
    }

    public function testShift(): void
    {
        $ints = $this->intRange(0, 5);
        $ints->shift();

        self::assertSame($ints->first(), 1);
    }

    public function testShiftKeepsRemainingKeys(): void
    {
        $collection = new Collection(
            collection: [
                3 => 'a',
                7 => 'b',
                9 => 'c',
            ],
        );

        $collection->shift();

        self::assertSame(
            [
                7 => 'b',
                9 => 'c',
            ],
            $collection->toArray(),
        );
    }

    public function testShiftOnEmptyCollectionDoesNothing(): void
    {
        $collection = new Collection();

        $collection->shift();

        self::assertSame(
            0,
            $collection->count(),
        );
    }

    public function testPrepend(): void
    {
        $ints = $this->intRange(1, 5);
        $ints->prepend(0);

        self::assertSame($ints->first(), 0);
    }

    public function testClear(): void
    {
        $ints = $this->intRange(1, 5);

        self::assertSame($ints->count(), 5);

        $ints->clear();

        self::assertSame($ints->count(), 0);
    }

    public function testFirstLastKey(): void
    {
        $nordics = $this->strings('DK', 'FI', 'IS', 'NO', 'SE');

        self::assertSame($nordics->firstKey(), 0);
        self::assertSame($nordics->lastKey(), 4);

        $nordics->clear();

        self::assertNull($nordics->firstKey());
        self::assertNull($nordics->lastKey());
    }

    public function testFirstLastValue(): void
    {
        $nordics = $this->strings('DK', 'FI', 'IS', 'NO', 'SE');

        self::assertSame($nordics->first(), 'DK');
        self::assertSame($nordics->last(), 'SE');

        $nordics->clear();

        self::assertNull($nordics->first());
        self::assertNull($nordics->last());
    }

    public function testSortIntValues(): void
    {
        $ints = $this->ints(1, 2, 3, 4, 5);
        $ints->sort();

        self::assertSame($ints->values(), [1, 2, 3, 4, 5]);

        $ints->reverse();

        self::assertSame($ints->values(), [5, 4, 3, 2, 1]);
    }

    public function testSortIntKeys(): void
    {
        $ints = $this->intRange(1, 5);
        $ints->sortKeys();

        self::assertSame($ints->keys(), [0, 1, 2, 3, 4]);

        $ints->reverseKeys();

        self::assertSame($ints->keys(), [4, 3, 2, 1, 0]);
    }

    public function testSortString(): void
    {
        $collection = $this->strings('Foo', 'Bar', 'Baz');
        $collection->sort();

        self::assertSame($collection->values(), ['Bar', 'Baz', 'Foo']);

        $collection->reverse();

        self::assertSame($collection->values(), ['Foo', 'Baz', 'Bar']);
    }

    public function testSortStringCaseInsensitive(): void
    {
        $collection = $this->strings('Foo', 'Bar', 'Baz');

        $collection->merge(
            (clone $collection)->map(\strtolower(...)),
        );

        $collection->sort();

        self::assertSame(
            $collection->values(),
            [
                'Bar',
                'Baz',
                'Foo',
                'bar',
                'baz',
                'foo',
            ],
        );
    }

    public function testLocaleSortOrdersByLocaleAndKeepsKeys(): void
    {
        $collection = $this->strings('Zoë', 'Åse', 'anna', 'Bo');

        $collection->localeSort(Locale::parse('en-US'));

        self::assertSame(
            $collection->toArray(),
            [
                2 => 'anna',
                1 => 'Åse',
                3 => 'Bo',
                0 => 'Zoë',
            ],
        );

        $collection->localeSort(Locale::parse('da-DK'));

        self::assertSame($collection->values(), ['anna', 'Bo', 'Zoë', 'Åse']);

        $collection->reverse();

        self::assertSame($collection->values(), ['Åse', 'Zoë', 'Bo', 'anna']);
    }

    public function testLocaleSortKeysOrdersKeysByLocale(): void
    {
        $collection = new Collection(
            [
                'Zoë' => 1,
                'Åse' => 2,
                'anna' => 3,
            ],
        );

        $collection->localeSortKeys(Locale::parse('en-US'));

        self::assertSame($collection->keys(), ['anna', 'Åse', 'Zoë']);

        $collection->localeSortKeys(Locale::parse('da-DK'));

        self::assertSame($collection->keys(), ['anna', 'Zoë', 'Åse']);
    }

    public function testSortWithUsesTheComparatorAndKeepsKeys(): void
    {
        $collection = $this->strings('bb', 'a', 'ccc');

        $collection->sortWith(
            static fn (string $first, string $second): int => \strlen($second) <=> \strlen($first),
        );

        self::assertSame(
            $collection->toArray(),
            [
                2 => 'ccc',
                0 => 'bb',
                1 => 'a',
            ],
        );
    }

    public function testSortKeysWithUsesTheComparator(): void
    {
        $collection = $this->intRange(1, 3);

        $collection->sortKeysWith(
            static fn (int $first, int $second): int => $second <=> $first,
        );

        self::assertSame($collection->keys(), [2, 1, 0]);
    }

    public function testEnumRanges(): void
    {
        $stringValues = new Collection(
            \array_map(
                static fn (StringTestEnum $case): string => $case->value,
                StringTestEnum::cases(),
            ),
        );
        $intValues = new Collection(
            \array_map(
                static fn (IntTestEnum $case): int => $case->value,
                IntTestEnum::cases(),
            ),
        );

        self::assertFalse($stringValues->contains('IS'));
        self::assertTrue($stringValues->contains('Iceland'));
        self::assertSame($intValues->count(), 5);
    }
}
