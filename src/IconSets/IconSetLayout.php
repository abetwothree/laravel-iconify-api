<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets;

enum IconSetLayout: string
{
    /** A folder holding `icons.json` and `info.json`. */
    case Split = 'split';

    /** One `{prefix}.json` file holding both the icons and the info. */
    case Combined = 'combined';

    /** Fetched from a remote Iconify API; it has no files. */
    case Remote = 'remote';
}
