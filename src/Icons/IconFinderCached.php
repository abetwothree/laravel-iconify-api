<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;

class IconFinderCached implements IconFinderContract
{
    /**
     * Takes the uncached finder, the cache and the resolver that keys entries on the set.
     */
    public function __construct(
        protected IconFinder $iconFinder,
        protected CacheRepository $cacheRepository,
        protected IconSetResolverContract $resolver,
    ) {}

    /** {@inheritDoc} */
    public function find(string $prefix, array $icons): array
    {
        $set = $this->resolver->resolve($prefix);

        $cachedIcons = $this->cacheRepository->getIcons($set, $icons);

        if (count($cachedIcons['not_found']) === 0) {
            return $cachedIcons['found'];
        }

        $foundIcons = $this->iconFinder->find($prefix, $cachedIcons['not_found']);

        // PHP keys an icon named `24` as an int, which setIcon() would reject and array_merge() would renumber.
        foreach ($foundIcons as $icon => $iconData) {
            $this->cacheRepository->setIcon($set, (string) $icon, $iconData);
        }

        return array_replace($cachedIcons['found'], $foundIcons);
    }
}
