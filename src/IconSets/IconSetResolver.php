<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets;

use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetSource;

class IconSetResolver implements IconSetResolverContract
{
    /** @var list<IconSetSource>|null */
    protected ?array $sources = null;

    /** @var array<string, IconSet> */
    protected array $resolved = [];

    /**
     * Takes the factory that builds the configured sources on first use.
     */
    public function __construct(protected IconSetSourceFactory $factory) {}

    /**
     * Rejects prefixes that could escape a source folder or carry control bytes.
     *
     * This is the one prefix rule; every source shares it, and upstream's `matchIconName` is never applied.
     */
    public static function isSafePrefix(string $prefix): bool
    {
        return $prefix !== ''
            && $prefix !== '.'
            && ! str_contains($prefix, '..')
            && preg_match('/[\/\\\\:\x00-\x1F\x7F]/', $prefix) !== 1;
    }

    /**
     * Drops unsafe prefixes, then removes duplicates and sorts as strings.
     *
     * @param  array<string>  $prefixes
     * @return list<string>
     */
    public static function canonicalPrefixes(array $prefixes): array
    {
        $prefixes = array_values(array_unique(array_filter($prefixes, self::isSafePrefix(...))));
        sort($prefixes, SORT_STRING);

        return $prefixes;
    }

    /**
     * Finds the set in the first source that holds it, remembering hits only.
     */
    public function resolve(string $prefix): IconSet
    {
        if (! self::isSafePrefix($prefix)) {
            throw IconSetNotFoundException::forPrefix($prefix);
        }

        if (isset($this->resolved[$prefix])) {
            return $this->resolved[$prefix];
        }

        foreach ($this->sources() as $source) {
            $set = $source->find($prefix);

            // A source answering with another prefix would make two sets share cache keys.
            if ($set !== null && $set->prefix === $prefix) {
                return $this->resolved[$prefix] = $set;
            }
        }

        throw IconSetNotFoundException::forPrefix($prefix);
    }

    /**
     * Lists the safe prefixes of every source. Not memoised here; a source may memoise its own scan per request.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        $prefixes = [];

        foreach ($this->sources() as $source) {
            array_push($prefixes, ...$source->prefixes());
        }

        return self::canonicalPrefixes($prefixes);
    }

    /**
     * Builds the configured sources once per instance.
     *
     * @return list<IconSetSource>
     */
    protected function sources(): array
    {
        return $this->sources ??= $this->factory->make();
    }
}
