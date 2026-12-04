<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use AbeTwoThree\LaravelIconifyApi\Data\FoundIcons;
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
    public function find(string $prefix, array $icons): FoundIcons
    {
        $set = $this->resolver->resolve($prefix);

        $cachedIcons = $this->cacheRepository->getIcons($set, $icons);

        if ($cachedIcons->missing === []) {
            return $cachedIcons->found;
        }

        $foundIcons = $this->iconFinder->find($prefix, $cachedIcons->missing);

        foreach ($foundIcons as $icon => $entry) {
            $this->cacheRepository->setIcon($set, $icon, $entry);
        }

        return $cachedIcons->found->merge($foundIcons);
    }
}
