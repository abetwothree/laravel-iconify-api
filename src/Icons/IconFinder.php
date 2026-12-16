<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Icons;

use AbeTwoThree\LaravelIconifyApi\Data\FoundIcons;
use AbeTwoThree\LaravelIconifyApi\Data\IconEntry;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\Logging\PackageLogger;
use Psr\Log\LogLevel;

/**
 * @phpstan-import-type TIconSetData from IconFinderContract
 * @phpstan-import-type TIcons from IconFinderContract
 * @phpstan-import-type TAlias from IconFinderContract
 * @phpstan-import-type TAliases from IconFinderContract
 * @phpstan-import-type TIconDefaults from IconFinderContract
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
     * Takes the resolver that locates each icon set's files, and the logger that reports skipped icons.
     */
    public function __construct(
        protected IconSetResolverContract $resolver,
        protected PackageLogger $logger,
    ) {}

    /** {@inheritDoc} */
    public function find(string $prefix, array $icons): FoundIcons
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
     */
    public function findInData(string $prefix, array $iconsData, array $icons): FoundIcons
    {
        $defaults = $this->extractRootDefaults($iconsData);
        $rejectUnsafe = config()->boolean('iconify-api.reject_unsafe_bodies', false);

        /** @var array<array-key, IconEntry> $entries */
        $entries = [];

        foreach ($icons as $icon) {
            $entryIcons = [];
            $entryAliases = [];

            if (isset($iconsData['icons'][$icon])) {
                $entryIcons[$icon] = $iconsData['icons'][$icon];
            } elseif (! $this->appendAliasChain($iconsData, $entryIcons, $entryAliases, $icon, [])) {
                // The aliases walked before the chain broke stay on the entry, as the API has always returned them.
                $entries[$icon] = new IconEntry([], $entryAliases, $defaults, [$icon]);

                continue;
            }

            $entry = new IconEntry($entryIcons, $entryAliases, $defaults);

            // Checked here because every consumer, the API routes included, reads through find().
            if ($rejectUnsafe && $this->hasUnsafeBody($entry)) {
                $this->logger->logOnce(
                    ['unsafe-body', $prefix, $icon],
                    LogLevel::WARNING,
                    'Skipped an icon whose body failed IconBody::isSafe().',
                    ['prefix' => $prefix, 'icon' => $icon],
                );

                $entry = IconEntry::missing($icon, $defaults);
            }

            $entries[$icon] = $entry;
        }

        return new FoundIcons($entries);
    }

    /**
     * Collects the aliases walked from a name and the icon at the end of the chain, or returns false when it breaks.
     *
     * @param  TIconSetData  $iconsData
     * @param  TIcons  $icons  Receives the icon the chain ends at.
     * @param  TAliases  $aliases  Receives each alias walked.
     * @param  array<int, string>  $visited
     */
    protected function appendAliasChain(array $iconsData, array &$icons, array &$aliases, string $name, array $visited): bool
    {
        if (in_array($name, $visited, true) || ! isset($iconsData['aliases'][$name])) {
            return false;
        }

        $visited[] = $name;

        /** @var TAlias $alias */
        $alias = $iconsData['aliases'][$name];
        $aliases[$name] = $alias;

        $parent = $alias['parent'];

        if (isset($iconsData['icons'][$parent])) {
            $icons[$parent] = $iconsData['icons'][$parent];

            return true;
        }

        return $this->appendAliasChain($iconsData, $icons, $aliases, $parent, $visited);
    }

    /**
     * Whether any icon body in the entry fails IconBody::isSafe().
     */
    protected function hasUnsafeBody(IconEntry $entry): bool
    {
        foreach ($entry->icons as $icon) {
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
