<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-type TRemotePrefixListArray = array{prefixes: list<string>, refresh_after: int}
 *
 * @implements Arrayable<string, list<string>|int>
 */
final readonly class RemotePrefixList implements Arrayable, JsonSerializable
{
    /**
     * Holds the prefixes the remote hosts serve and the time after which the list should be fetched again.
     *
     * @param  list<string>  $prefixes
     * @param  int  $refreshAfter  Unix timestamp.
     */
    public function __construct(
        public array $prefixes,
        public int $refreshAfter,
    ) {}

    /**
     * Reads a stored list back, or returns null when it is malformed so the caller treats it as a miss.
     */
    public static function fromArray(mixed $value): ?self
    {
        $prefixes = is_array($value) ? ($value['prefixes'] ?? null) : null;
        $refreshAfter = is_array($value) ? ($value['refresh_after'] ?? null) : null;

        if (! is_array($prefixes) || ! array_is_list($prefixes) || ! is_int($refreshAfter)) {
            return null;
        }

        foreach ($prefixes as $prefix) {
            if (! is_string($prefix)) {
                return null;
            }
        }

        return new self($prefixes, $refreshAfter);
    }

    /**
     * Writes the list in the shape the cache stores.
     *
     * @return TRemotePrefixListArray
     */
    public function toArray(): array
    {
        return ['prefixes' => $this->prefixes, 'refresh_after' => $this->refreshAfter];
    }

    /**
     * Writes the list as JSON in the same shape as toArray().
     *
     * @return TRemotePrefixListArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
