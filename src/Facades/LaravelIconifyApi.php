<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Facades;

use BackedEnum;
use Illuminate\Support\Facades\Facade;

/**
 * @method static string icon(string|BackedEnum $name, array<string, mixed> $options = [])
 * @method static list<string> prefixes()
 * @method static string cacheStore()
 * @method static string|null domain()
 * @method static string path()
 *
 * @see \AbeTwoThree\LaravelIconifyApi\LaravelIconifyApi
 */
class LaravelIconifyApi extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \AbeTwoThree\LaravelIconifyApi\LaravelIconifyApi::class;
    }
}
