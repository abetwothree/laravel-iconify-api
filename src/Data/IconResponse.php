<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-import-type TIcons from IconFinder
 * @phpstan-import-type TAliases from IconFinder
 *
 * @phpstan-type TIconResponseArray = array{
 *     prefix: string,
 *     lastModified?: int|float|string,
 *     left?: int|float|string,
 *     top?: int|float|string,
 *     width?: int|float|string,
 *     height?: int|float|string,
 *     provider?: string,
 *     icons: TIcons,
 *     aliases: TAliases,
 *     not_found: list<string>,
 * }
 *
 * @implements Arrayable<string, int|float|string|TIcons|TAliases|list<string>>
 */
final readonly class IconResponse implements Arrayable, JsonSerializable
{
    /**
     * Holds an icon set response: the set's root summary, the icons and aliases found, and the names not found.
     *
     * @param  TIcons  $icons
     * @param  TAliases  $aliases
     * @param  list<string>  $notFound
     */
    public function __construct(
        public IconSetSummary $summary,
        public array $icons = [],
        public array $aliases = [],
        public array $notFound = [],
    ) {}

    /**
     * Writes the API shape: the summary's keys, then icons, aliases and not_found, which stays when empty.
     *
     * @return TIconResponseArray
     */
    public function toArray(): array
    {
        return [
            ...$this->summary->toArray(),
            'icons' => $this->icons,
            'aliases' => $this->aliases,
            'not_found' => $this->notFound,
        ];
    }

    /**
     * Serialises as the array form.
     *
     * @return TIconResponseArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
