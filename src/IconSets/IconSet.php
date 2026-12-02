<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets;

readonly class IconSet
{
    /**
     * Describes where one icon set lives on disk and which source supplied it.
     *
     * @param  string  $iconsFile  `icons.json` (Split) or `{prefix}.json` (Combined).
     * @param  string  $infoFile  `info.json` (Split) or the same file as `$iconsFile` (Combined).
     * @param  string  $source  A source name constant, or a custom source's own id.
     */
    public function __construct(
        public string $prefix,
        public IconSetLayout $layout,
        public string $iconsFile,
        public string $infoFile,
        public string $source,
        public string $version,
    ) {}

    /**
     * A short token for cache keys that changes whenever the installed set does.
     *
     * Hashing the source with the version means an upgrade, or a move between sources at the
     * same version, reads a fresh entry instead of a stale one.
     */
    public function cacheToken(): string
    {
        return substr(hash('sha256', $this->source."\0".$this->version), 0, 16);
    }
}
