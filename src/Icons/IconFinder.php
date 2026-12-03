<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use Illuminate\Support\Facades\Log;

/**
 * @phpstan-import-type TIconSetData from \AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder
 * @phpstan-import-type TAlias from \AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder
 * @phpstan-import-type TIconData from \AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder
 * @phpstan-import-type TFoundIcons from \AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder
 * @phpstan-import-type TIconDefaults from \AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder
 */
class IconFinder implements IconFinderContract
{
    /**
     * Icon set root properties that act as defaults for every icon in the set.
     *
     * Mirrors packages/utils/src/icon-set/validate-basic.ts:12-17.
     *
     * @var array<int, string>
     */
    protected const ROOT_DEFAULT_PROPS = ['left', 'top', 'width', 'height', 'rotate', 'hFlip', 'vFlip'];

    /**
     * Takes the resolver that locates each icon set's files.
     */
    public function __construct(
        protected IconSetResolverContract $resolver
    ) {}

    /** {@inheritDoc} */
    public function find(string $prefix, array $icons): array
    {
        $iconFile = $this->resolver->resolve($prefix)->iconsFile;

        /** @var TIconSetData $iconsData */
        $iconsData = json_decode((string) file_get_contents($iconFile), true);

        return $this->findInData($prefix, $iconsData, $icons);
    }

    /**
     * Finds icons and their alias chains in icon set data already decoded in memory.
     *
     * Shared by find() and by callers holding a set that has no file, such as a remote API response.
     *
     * @param  TIconSetData  $iconsData
     * @param  array<int, string>  $icons
     * @return TFoundIcons
     */
    public function findInData(string $prefix, array $iconsData, array $icons): array
    {
        /** @var TIconData $iconsSetInfo */
        $iconsSetInfo = [
            'icons' => [],
            'aliases' => [],
            'defaults' => $this->extractRootDefaults($iconsData),
        ];

        /** @var TFoundIcons $iconsResponse */
        $iconsResponse = [];

        $rejectUnsafe = config()->boolean('iconify-api.reject_unsafe_bodies', false);

        foreach ($icons as $icon) {
            $iconsResponse[$icon] = $iconsSetInfo;

            if (isset($iconsData['icons'][$icon])) {
                $iconsResponse[$icon]['icons'][$icon] = $iconsData['icons'][$icon];
            } elseif (! $this->appendAliasChain($iconsData, $iconsResponse[$icon], $icon, [])) {
                $iconsResponse[$icon]['not_found'][] = $icon;

                continue;
            }

            // Checked here because every consumer, the API routes included, reads through find().
            if ($rejectUnsafe && $this->hasUnsafeBody($iconsResponse[$icon])) {
                Log::warning('Skipped an icon whose body failed IconBody::isSafe().', [
                    'prefix' => $prefix,
                    'icon' => $icon,
                ]);

                $iconsResponse[$icon] = $iconsSetInfo;
                $iconsResponse[$icon]['not_found'][] = $icon;
            }
        }

        return $iconsResponse;
    }

    /**
     * @param  TIconSetData  $iconsData
     * @param  TIconData  $iconResponse
     * @param  array<int, string>  $visited
     */
    protected function appendAliasChain(array $iconsData, array &$iconResponse, string $name, array $visited): bool
    {
        if (in_array($name, $visited, true) || ! isset($iconsData['aliases'][$name])) {
            return false;
        }

        $visited[] = $name;

        /** @var TAlias $alias */
        $alias = $iconsData['aliases'][$name];
        $iconResponse['aliases'][$name] = $alias;

        $parent = $alias['parent'];

        if (isset($iconsData['icons'][$parent])) {
            $iconResponse['icons'][$parent] = $iconsData['icons'][$parent];

            return true;
        }

        return $this->appendAliasChain($iconsData, $iconResponse, $parent, $visited);
    }

    /**
     * Whether any icon body in the entry fails IconBody::isSafe().
     *
     * @param  TIconData  $iconData
     */
    protected function hasUnsafeBody(array $iconData): bool
    {
        foreach ($iconData['icons'] as $icon) {
            // Icon set JSON is unvalidated, so a missing or non-string body counts as unsafe.
            if (! is_string($icon['body'] ?? null) || ! IconBody::isSafe($icon['body'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  TIconSetData  $iconsData
     * @return TIconDefaults
     */
    protected function extractRootDefaults(array $iconsData): array
    {
        /** @var TIconDefaults $defaults */
        $defaults = [];

        foreach (self::ROOT_DEFAULT_PROPS as $property) {
            if (array_key_exists($property, $iconsData) && $iconsData[$property] !== null) {
                $defaults[$property] = $iconsData[$property];
            }
        }

        return $defaults;
    }
}
