<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-type TIconSetInfoArray = array<array-key, mixed>
 *
 * @implements Arrayable<array-key, mixed>
 */
final readonly class IconSetInfo implements Arrayable, JsonSerializable
{
    /**
     * Every key of the set's info, unvalidated, with `prefix` always a string.
     *
     * @var TIconSetInfoArray
     */
    public array $info;

    /**
     * Holds a set's info under its prefix.
     *
     * `info` cannot be promoted: writing `prefix` keeps an existing key in place and appends a missing one last.
     *
     * @param  TIconSetInfoArray  $info
     */
    public function __construct(
        public string $prefix,
        array $info,
    ) {
        $info['prefix'] = $prefix;
        $this->info = $info;
    }

    /**
     * Reads a stored info back, or returns null when it is malformed so the caller treats it as a miss.
     */
    public static function fromArray(mixed $value): ?self
    {
        if (! is_array($value) || ! is_string($value['prefix'] ?? null)) {
            return null;
        }

        return new self($value['prefix'], $value);
    }

    /**
     * Writes the cache and response shape.
     *
     * @return TIconSetInfoArray
     */
    public function toArray(): array
    {
        return $this->info;
    }

    /**
     * Serialises as the array form.
     *
     * @return TIconSetInfoArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
