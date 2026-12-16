<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use AbeTwoThree\LaravelIconifyApi\Data\IconEntry;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\Support\IconDataResolver;
use AbeTwoThree\LaravelIconifyApi\Icons\Support\IconifySvgBuilder;
use AbeTwoThree\LaravelIconifyApi\Icons\Support\SvgIdReplacer;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSet;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use AbeTwoThree\LaravelIconifyApi\Logging\PackageLogger;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;

require __DIR__.'/../../vendor/autoload.php';

// IconFinder reads config() on every find(), and this bridge runs without a Laravel app.
// An empty repository gives every switch its default, which is the upstream-matching one.
Container::getInstance()->instance('config', new Repository);

$input = file_get_contents('php://stdin');

if ($input === false) {
    fwrite(STDERR, "Unable to read stdin\n");
    exit(1);
}

$payload = json_decode($input, true);

if (! is_array($payload) || ! isset($payload['mode']) || ! is_string($payload['mode'])) {
    fwrite(STDERR, "Invalid payload\n");
    exit(1);
}

$mode = $payload['mode'];

/**
 * Builds an IconFinder over the given resolver, with a logger that stays silent because no log channel is set.
 */
function parityIconFinder(IconSetResolverContract $resolver): IconFinder
{
    $unusedCache = new class extends CacheRepository
    {
        /**
         * Skips reading the cache config, which this bridge never loads; a logger with no channel never calls it.
         */
        public function __construct() {}
    };

    return new IconFinder($resolver, new PackageLogger($unusedCache));
}

/**
 * Resolves a found icon and prints its built SVG as JSON, or null when there is nothing to render.
 *
 * @param  IconEntry|null  $entry  The finder's entry for the name.
 * @param  array<string, mixed>  $customisations  Iconify customisations to build with.
 */
function renderFound(?IconEntry $entry, string $name, array $customisations): never
{
    if ($entry === null || ! $entry->isFound()) {
        echo json_encode(null, JSON_THROW_ON_ERROR);
        exit(0);
    }

    $icon = (new IconDataResolver)->resolve($entry, $name, $entry->defaults ?? []);

    if ($icon === null) {
        echo json_encode(null, JSON_THROW_ON_ERROR);
        exit(0);
    }

    echo json_encode((new IconifySvgBuilder)->build($icon, $customisations), JSON_THROW_ON_ERROR);
    exit(0);
}

if ($mode === 'build') {
    $builder = new IconifySvgBuilder;
    $icon = is_array($payload['icon'] ?? null) ? $payload['icon'] : [];
    $customisations = is_array($payload['customisations'] ?? null) ? $payload['customisations'] : [];

    $result = $builder->build($icon, $customisations);
    echo json_encode($result, JSON_THROW_ON_ERROR);
    exit(0);
}

if ($mode === 'ids') {
    $replacer = new SvgIdReplacer;
    $body = is_string($payload['body'] ?? null) ? $payload['body'] : '';
    $times = is_int($payload['times'] ?? null) ? $payload['times'] : 1;
    $times = max(1, $times);

    $outputs = [];

    for ($i = 0; $i < $times; $i++) {
        $outputs[] = $replacer->replace($body);
    }

    echo json_encode(['outputs' => $outputs], JSON_THROW_ON_ERROR);
    exit(0);
}

if ($mode === 'icon-data') {
    $iconSet = is_array($payload['iconSet'] ?? null) ? $payload['iconSet'] : [];
    $name = is_string($payload['name'] ?? null) ? $payload['name'] : '';
    $customisations = is_array($payload['customisations'] ?? null) ? $payload['customisations'] : [];

    $tempFile = tempnam(sys_get_temp_dir(), 'iconify-parity-');

    if ($tempFile === false) {
        fwrite(STDERR, "Unable to create temp file\n");
        exit(1);
    }

    file_put_contents($tempFile, json_encode($iconSet, JSON_THROW_ON_ERROR));

    $prefix = is_string($iconSet['prefix'] ?? null) ? $iconSet['prefix'] : 'test';

    $resolver = new class($tempFile, $prefix) implements IconSetResolverContract
    {
        /**
         * Takes the temp file holding the vector's icon set and the prefix it is served under.
         */
        public function __construct(private string $path, private string $prefix) {}

        /**
         * Serves every prefix from the temp file, as one combined set.
         */
        public function resolve(string $prefix): IconSet
        {
            return new IconSet($prefix, IconSetLayout::Combined, $this->path, $this->path, 'parity', '0');
        }

        /**
         * Lists the one prefix the vector's icon set is served under.
         *
         * @return list<string>
         */
        public function prefixes(): array
        {
            return [$this->prefix];
        }
    };

    $found = parityIconFinder($resolver)->find($prefix, [$name]);

    @unlink($tempFile);

    renderFound($found->get($name), $name, $customisations);
}

if ($mode === 'remote-icon-data') {
    $response = is_array($payload['response'] ?? null) ? $payload['response'] : [];
    $name = is_string($payload['name'] ?? null) ? $payload['name'] : '';
    $customisations = is_array($payload['customisations'] ?? null) ? $payload['customisations'] : [];

    // Upstream getIcons() omits aliases when there are none, and findInData() requires the key.
    $response['aliases'] ??= [];
    $prefix = is_string($response['prefix'] ?? null) ? $response['prefix'] : 'test';

    // findInData() never touches the resolver; a remote response is the data.
    $resolver = new class implements IconSetResolverContract
    {
        /**
         * Fails loudly, because findInData() must not resolve a local set.
         */
        public function resolve(string $prefix): IconSet
        {
            throw new LogicException('findInData() must not resolve a local set.');
        }

        /**
         * Lists no prefixes.
         *
         * @return list<string>
         */
        public function prefixes(): array
        {
            return [];
        }
    };

    $found = parityIconFinder($resolver)->findInData($prefix, $response, [$name]);
    renderFound($found->get($name), $name, $customisations);
}

fwrite(STDERR, "Unsupported mode\n");
exit(1);
