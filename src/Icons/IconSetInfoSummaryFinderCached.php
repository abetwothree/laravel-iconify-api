<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use AbeTwoThree\LaravelIconifyApi\Data\IconSetSummary;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;

class IconSetInfoSummaryFinderCached implements IconSetInfoSummaryFinderContract
{
    /**
     * Takes the cache, the uncached finder and the resolver that keys entries on the set.
     */
    public function __construct(
        protected CacheRepository $cacheRepository,
        protected IconSetInfoSummaryFinder $iconSetInfoSummaryFinder,
        protected IconSetResolverContract $resolver,
    ) {}

    /** {@inheritDoc} */
    public function find(string $prefix): IconSetSummary
    {
        $set = $this->resolver->resolve($prefix);

        $iconSetInfo = $this->cacheRepository->getIconSetInfoSummary($set);

        if ($iconSetInfo === null) {
            $iconSetInfo = $this->iconSetInfoSummaryFinder->find($prefix);

            $this->cacheRepository->setIconSetInfoSummary($set, $iconSetInfo);
        }

        return $iconSetInfo;
    }
}
