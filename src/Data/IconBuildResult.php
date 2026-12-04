<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Data;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-type TIconBuildAttributes = array{viewBox: string, width?: string, height?: string}
 * @phpstan-type TIconBuildViewBox = array{0: int|float, 1: int|float, 2: int|float, 3: int|float}
 * @phpstan-type TIconBuildResultArray = array{
 *     attributes: TIconBuildAttributes,
 *     viewBox: TIconBuildViewBox,
 *     body: string,
 * }
 *
 * @implements Arrayable<string, TIconBuildAttributes|TIconBuildViewBox|string>
 */
final readonly class IconBuildResult implements Arrayable, JsonSerializable
{
    /**
     * Holds what upstream's `iconToSVG()` returns: the SVG attributes, the final view box and the body.
     *
     * @param  TIconBuildAttributes  $attributes
     * @param  TIconBuildViewBox  $viewBox
     */
    public function __construct(
        public array $attributes,
        public array $viewBox,
        public string $body,
    ) {}

    /**
     * Writes the result in the shape `build()` used to return.
     *
     * @return TIconBuildResultArray
     */
    public function toArray(): array
    {
        return ['attributes' => $this->attributes, 'viewBox' => $this->viewBox, 'body' => $this->body];
    }

    /**
     * Writes the result as JSON in the same shape as toArray().
     *
     * @return TIconBuildResultArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
