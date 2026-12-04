<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-type TIconSetSummaryArray = array{
 *     prefix: string,
 *     lastModified?: int|float|string,
 *     left?: int|float|string,
 *     top?: int|float|string,
 *     width?: int|float|string,
 *     height?: int|float|string,
 *     provider?: string,
 * }
 *
 * @implements Arrayable<string, int|float|string>
 */
final readonly class IconSetSummary implements Arrayable, JsonSerializable
{
    /**
     * Keys of the numeric-looking fields, in the order a response writes them.
     *
     * @var list<string>
     */
    private const NUMERIC_KEYS = ['lastModified', 'left', 'top', 'width', 'height'];

    /**
     * Holds the root properties of an icon set that every icon set response carries.
     *
     * The numbers are as wide as a set file can hold, because the package does not validate or coerce them.
     */
    public function __construct(
        public string $prefix,
        public int|float|string|null $lastModified = null,
        public int|float|string|null $left = null,
        public int|float|string|null $top = null,
        public int|float|string|null $width = null,
        public int|float|string|null $height = null,
        public ?string $provider = null,
    ) {}

    /**
     * Reads a stored summary back, or returns null when it is malformed so the caller treats it as a miss.
     */
    public static function fromArray(mixed $value): ?self
    {
        if (! is_array($value) || ! is_string($value['prefix'] ?? null)) {
            return null;
        }

        foreach (self::NUMERIC_KEYS as $key) {
            $field = $value[$key] ?? null;

            if ($field !== null && ! is_int($field) && ! is_float($field) && ! is_string($field)) {
                return null;
            }
        }

        $provider = $value['provider'] ?? null;

        if ($provider !== null && ! is_string($provider)) {
            return null;
        }

        return new self(
            $value['prefix'],
            self::number($value['lastModified'] ?? null),
            self::number($value['left'] ?? null),
            self::number($value['top'] ?? null),
            self::number($value['width'] ?? null),
            self::number($value['height'] ?? null),
            $provider,
        );
    }

    /**
     * Writes the cache and response shape, leaving out null fields.
     *
     * @return TIconSetSummaryArray
     */
    public function toArray(): array
    {
        $array = ['prefix' => $this->prefix];

        foreach (['lastModified' => $this->lastModified, 'left' => $this->left, 'top' => $this->top,
            'width' => $this->width, 'height' => $this->height] as $key => $field) {
            if ($field !== null) {
                $array[$key] = $field;
            }
        }

        if ($this->provider !== null) {
            $array['provider'] = $this->provider;
        }

        return $array;
    }

    /**
     * Serialises as the array form.
     *
     * @return TIconSetSummaryArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Narrows a value already checked to be int, float, string or null.
     */
    private static function number(mixed $value): int|float|string|null
    {
        return is_int($value) || is_float($value) || is_string($value) ? $value : null;
    }
}
