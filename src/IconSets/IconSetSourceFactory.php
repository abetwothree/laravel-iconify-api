<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\InstalledPackages as InstalledPackagesContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\ComposerCollectionSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\ComposerIconSetsSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\NpmCollectionSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\NpmIconSetsSource;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\PathSource;
use Illuminate\Contracts\Container\BindingResolutionException;
use InvalidArgumentException;

class IconSetSourceFactory
{
    protected const array PATH_SOURCES = [NpmIconSetsSource::NAME, NpmCollectionSource::NAME, PathSource::NAME];

    protected const array NPM_SOURCES = [NpmIconSetsSource::NAME, NpmCollectionSource::NAME];

    /**
     * Gives the v1 `icons_location` while it still replaces the npm source paths, else null.
     *
     * Only a non-empty string applies. The boot-time deprecation checks the same rule, so the two never disagree.
     */
    public static function legacyIconsLocation(): ?string
    {
        $location = config('iconify-api.icons_location');

        return is_string($location) && $location !== '' ? $location : null;
    }

    /**
     * Builds one source per `iconify-api.sources` entry, in config order.
     *
     * @return list<IconSetSource>
     *
     * @throws InvalidArgumentException When an entry is not a usable source definition.
     */
    public function make(): array
    {
        $sources = [];

        foreach (config()->array('iconify-api.sources') as $index => $entry) {
            $sources[] = $this->build($index, $entry);
        }

        return $sources;
    }

    /**
     * Validates one config entry as written, then builds its source.
     */
    protected function build(int|string $index, mixed $entry): IconSetSource
    {
        $name = is_array($entry) ? ($entry['source'] ?? null) : null;

        if (! is_array($entry) || ! is_string($name)) {
            throw new InvalidArgumentException("iconify-api.sources.{$index} is not a valid icon set source.");
        }

        if (in_array($name, self::PATH_SOURCES, true)) {
            $path = $entry['path'] ?? null;

            if (! is_string($path) || $path === '') {
                throw new InvalidArgumentException("iconify-api.sources.{$index} ({$name}) needs a path.");
            }

            return $this->buildPathSource($name, $path);
        }

        return match ($name) {
            ComposerIconSetsSource::NAME => new ComposerIconSetsSource(app(InstalledPackagesContract::class)),
            ComposerCollectionSource::NAME => new ComposerCollectionSource(app(InstalledPackagesContract::class)),
            default => $this->buildCustomSource($index, $name, $entry),
        };
    }

    /**
     * Builds a folder-backed source; a v1 `icons_location` replaces the npm paths.
     */
    protected function buildPathSource(string $name, string $path): IconSetSource
    {
        $legacy = self::legacyIconsLocation();

        if ($legacy !== null && in_array($name, self::NPM_SOURCES, true)) {
            $path = $legacy;
        }

        return match ($name) {
            NpmIconSetsSource::NAME => new NpmIconSetsSource($path),
            NpmCollectionSource::NAME => new NpmCollectionSource($path),
            default => new PathSource($path),
        };
    }

    /**
     * Builds a user-supplied source class, handing it its whole config entry as `$options`.
     *
     * @param  array<array-key, mixed>  $entry
     */
    protected function buildCustomSource(int|string $index, string $class, array $entry): IconSetSource
    {
        $message = "iconify-api.sources.{$index} is not a valid icon set source.";

        try {
            $source = class_exists($class) && is_subclass_of($class, IconSetSource::class)
                ? app()->make($class, ['options' => $entry])
                : null;
        } catch (BindingResolutionException $exception) {
            throw new InvalidArgumentException($message, previous: $exception);
        }

        if (! $source instanceof IconSetSource) {
            throw new InvalidArgumentException($message);
        }

        return $source;
    }
}
