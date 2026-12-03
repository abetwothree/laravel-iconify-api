<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-import-type TIcons from IconFinder
 * @phpstan-import-type TAliases from IconFinder
 * @phpstan-import-type TIconDefaults from IconFinder
 *
 * @phpstan-type TIconEntryArray = array{
 *     icons: TIcons,
 *     aliases: TAliases,
 *     defaults?: TIconDefaults,
 *     not_found?: list<string>,
 * }
 *
 * @implements Arrayable<string, TIcons|TAliases|TIconDefaults|list<string>>
 */
final readonly class IconEntry implements Arrayable, JsonSerializable
{
    /**
     * Holds the icons, aliases and defaults found for one name, or the names that were not found.
     *
     * A null `$defaults` means none were recorded, which differs from an empty array.
     *
     * @param  TIcons  $icons
     * @param  TAliases  $aliases
     * @param  TIconDefaults|null  $defaults
     * @param  list<string>  $notFound
     */
    public function __construct(
        public array $icons = [],
        public array $aliases = [],
        public ?array $defaults = null,
        public array $notFound = [],
    ) {}

    /**
     * Builds the entry for a name that no icon set holds.
     *
     * @param  TIconDefaults|null  $defaults
     */
    public static function missing(string $name, ?array $defaults = null): self
    {
        return new self(defaults: $defaults, notFound: [$name]);
    }

    /**
     * Reads a stored entry back, or returns null when it is malformed so the caller treats it as a miss.
     */
    public static function fromArray(mixed $value): ?self
    {
        if (! is_array($value) || ! is_array($value['icons'] ?? null) || ! is_array($value['aliases'] ?? null)) {
            return null;
        }

        $defaults = $value['defaults'] ?? null;
        $notFound = $value['not_found'] ?? [];

        if (($defaults !== null && ! is_array($defaults)) || ! self::isListOfStrings($notFound)) {
            return null;
        }

        if (! self::holdsIconData($value['icons'], $value['aliases'])) {
            return null;
        }

        /** @var TIcons $icons */
        $icons = $value['icons'];
        /** @var TAliases $aliases */
        $aliases = $value['aliases'];

        /** @var TIconDefaults|null $defaults */
        return new self($icons, $aliases, $defaults, $notFound);
    }

    /**
     * Tells whether the name was found, which is when nothing is listed as not found.
     */
    public function isFound(): bool
    {
        return $this->notFound === [];
    }

    /**
     * Writes the cache shape, leaving out null defaults and an empty `not_found`.
     *
     * @return TIconEntryArray
     */
    public function toArray(): array
    {
        $array = ['icons' => $this->icons, 'aliases' => $this->aliases];

        if ($this->defaults !== null) {
            $array['defaults'] = $this->defaults;
        }

        if ($this->notFound !== []) {
            $array['not_found'] = $this->notFound;
        }

        return $array;
    }

    /**
     * Serialises as the array form.
     *
     * @return TIconEntryArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Tells whether every icon is an array and every alias an array naming a string parent.
     *
     * The renderer's steps take these as arrays, so a value of another type would throw there instead of missing.
     *
     * @param  array<array-key, mixed>  $icons
     * @param  array<array-key, mixed>  $aliases
     */
    private static function holdsIconData(array $icons, array $aliases): bool
    {
        foreach ($icons as $icon) {
            if (! is_array($icon)) {
                return false;
            }
        }

        foreach ($aliases as $alias) {
            if (! is_array($alias) || ! is_string($alias['parent'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tells whether a value is a list holding only strings.
     *
     * @phpstan-assert-if-true list<string> $value
     */
    private static function isListOfStrings(mixed $value): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! is_string($item)) {
                return false;
            }
        }

        return true;
    }
}
