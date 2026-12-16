<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

use Countable;
use Generator;
use Illuminate\Contracts\Support\Arrayable;
use IteratorAggregate;
use JsonSerializable;

/**
 * Holds found icon entries; iterate with `foreach` for `IconEntry` objects, since `collect()` and `Arr::from()` yield
 * `TIconEntryArray` arrays (Laravel checks `Arrayable` before `Traversable`).
 *
 * @phpstan-import-type TIconEntryArray from IconEntry
 *
 * @implements IteratorAggregate<string, IconEntry>
 * @implements Arrayable<array-key, TIconEntryArray>
 */
final readonly class FoundIcons implements Arrayable, Countable, IteratorAggregate, JsonSerializable
{
    /**
     * Holds the entry found for each requested icon name.
     *
     * The entries stay private so callers never see the int key PHP makes of a name like `24`.
     *
     * @param  array<array-key, IconEntry>  $entries
     */
    public function __construct(private array $entries = []) {}

    /**
     * Returns the entry for a name, or null when there is none.
     */
    public function get(string $name): ?IconEntry
    {
        return $this->entries[$name] ?? null;
    }

    /**
     * Combines two collections, the later entry winning, without renumbering any key.
     */
    public function merge(self $other): self
    {
        return new self(array_replace($this->entries, $other->entries));
    }

    /**
     * Tells whether it holds no entries.
     */
    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    /**
     * Yields each entry under its name as a string.
     *
     * @return Generator<string, IconEntry>
     */
    public function getIterator(): Generator
    {
        foreach ($this->entries as $name => $entry) {
            yield (string) $name => $entry;
        }
    }

    /**
     * Counts the entries.
     */
    public function count(): int
    {
        return count($this->entries);
    }

    /**
     * Maps each name to its entry's array form.
     *
     * @return array<array-key, TIconEntryArray>
     */
    public function toArray(): array
    {
        return array_map(static fn (IconEntry $entry): array => $entry->toArray(), $this->entries);
    }

    /**
     * Serialises as the array form.
     *
     * @return array<array-key, TIconEntryArray>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
