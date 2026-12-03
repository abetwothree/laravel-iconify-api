<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoFinder as IconSetInfoFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;

/**
 * @phpstan-import-type TIconSetInfo from IconSetInfoFinderContract
 */
class IconSetInfoFinderCached implements IconSetInfoFinderContract
{
    /**
     * Takes the uncached finder, the cache and the resolver that keys entries on the set.
     */
    public function __construct(
        protected IconSetInfoFinder $infoFinder,
        protected CacheRepository $cacheRepository,
        protected IconSetResolverContract $resolver,
    ) {}

    /** {@inheritDoc} */
    public function find(string $prefix): array
    {
        $set = $this->resolver->resolve($prefix);
        $cachedInfo = $this->cacheRepository->getIconSetInfo($set);

        if ($cachedInfo !== null) {
            return $cachedInfo;
        }

        $info = $this->infoFinder->find($prefix);
        $this->cacheRepository->setIconSetInfo($set, $info);

        return $info;
    }
}
