<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\IconSets\ComposerInstalledPackages;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetLayout;
use AbeTwoThree\LaravelIconifyApi\IconSets\Sources\ComposerIconSetsSource;
use AbeTwoThree\LaravelIconifyApi\Tests\Fixtures\Composer\FakeInstalledPackages;

/**
 * Writes a fake iconify-set package folder and returns its path.
 */
function writeIconSetPackage(string $root, string $name, ?string $info, bool $withIcons = true): string
{
    $path = $root.'/'.$name;
    mkdir($path, 0777, true);

    if ($withIcons) {
        file_put_contents($path.'/icons.json', '{}');
    }

    if ($info !== null) {
        file_put_contents($path.'/info.json', $info);
    }

    return $path;
}

/**
 * Builds a source over fake iconify-set packages given as name => info.json contents (null for no icons.json).
 *
 * @param  array<string, array{info: string, icons?: bool}>  $definitions
 */
function iconSetsSourceFor(array $definitions): ComposerIconSetsSource
{
    $root = temporaryDirectory();
    $packages = [];

    foreach ($definitions as $name => $definition) {
        $packages[$name] = [
            'path' => writeIconSetPackage($root, $name, $definition['info'], $definition['icons'] ?? true),
            'version' => '1.0.0@abc',
            'type' => 'iconify-set',
        ];
    }

    return new ComposerIconSetsSource(new FakeInstalledPackages($packages));
}

it('finds a real iconify-set package', function () {
    $installed = new ComposerInstalledPackages;
    $set = (new ComposerIconSetsSource($installed))->find('heroicons');

    expect($set)->not->toBeNull()
        ->and($set->layout)->toBe(IconSetLayout::Split)
        ->and(normalisePath($set->iconsFile))->toContain('/iconify-set/heroicons/icons.json')
        ->and(normalisePath($set->infoFile))->toContain('/iconify-set/heroicons/info.json')
        ->and($set->source)->toBe('composer-icon-sets')
        ->and($set->version)->toBe('iconify-set/heroicons '.$installed->version('iconify-set/heroicons'));
});

it('does not find a set no package provides', fn () => expect((new ComposerIconSetsSource(new ComposerInstalledPackages))->find('mdi'))->toBeNull());

it('finds a third-party package by the prefix in its info file', function () {
    $source = iconSetsSourceFor(['acme/brand-icons' => ['info' => '{"prefix":"brand"}']]);

    expect($source->find('brand')?->prefix)->toBe('brand')
        ->and($source->find('brand')?->version)->toBe('acme/brand-icons 1.0.0@abc')
        ->and($source->find('brand-icons'))->toBeNull();
});

it('does not take a set by its package name when its info file names another prefix', function () {
    $source = iconSetsSourceFor(['iconify-set/foo' => ['info' => '{"prefix":"bar"}']]);

    expect($source->find('foo'))->toBeNull()
        ->and($source->find('bar')?->prefix)->toBe('bar')
        ->and($source->prefixes())->toBe(['bar']);
});

it('only takes a set by its package name when the package is an iconify-set', function () {
    $root = temporaryDirectory();
    $source = new ComposerIconSetsSource(new FakeInstalledPackages([
        'iconify-set/brand' => ['path' => writeIconSetPackage($root, 'brand', '{}'), 'version' => '1.0.0', 'type' => 'library'],
    ]));

    expect($source->find('brand'))->toBeNull()
        ->and($source->prefixes())->toBe([]);
});

it('gives another package that takes over a prefix at the same version its own cache token', function () {
    $root = temporaryDirectory();
    $first = new ComposerIconSetsSource(new FakeInstalledPackages([
        'iconify-set/foo' => ['path' => writeIconSetPackage($root, 'one', '{"prefix":"foo"}'), 'version' => '1.0.0@abc', 'type' => 'iconify-set'],
    ]));
    $second = new ComposerIconSetsSource(new FakeInstalledPackages([
        'acme/foo-icons' => ['path' => writeIconSetPackage($root, 'two', '{"prefix":"foo"}'), 'version' => '1.0.0@abc', 'type' => 'iconify-set'],
    ]));

    expect($first->find('foo')?->cacheToken())->not->toBeNull()
        ->not->toBe($second->find('foo')?->cacheToken());
});

it('falls back to the package name when info has no prefix', function () {
    $source = iconSetsSourceFor(['acme/glyphs' => ['info' => '{}']]);

    expect($source->find('glyphs')?->prefix)->toBe('glyphs');
});

it('skips a package without an icons file', function () {
    $source = iconSetsSourceFor(['acme/broken' => ['info' => '{"prefix":"broken"}', 'icons' => false]]);

    expect($source->find('broken'))->toBeNull()
        ->and($source->prefixes())->not->toContain('broken');
});

it('lists each installed set once', function () {
    $source = iconSetsSourceFor([
        'acme/brand-icons' => ['info' => '{"prefix":"brand"}'],
        'acme/glyphs' => ['info' => '{}'],
        'acme/broken' => ['info' => '{"prefix":"broken"}', 'icons' => false],
        'other/glyphs' => ['info' => '{"prefix":"glyphs"}'],
    ]);

    expect($source->prefixes())->toBe(['brand', 'glyphs']);
});

it('does not build a path from an unsafe prefix', function () {
    $root = temporaryDirectory();
    writeIconSetPackage($root, 'secret', '{}');
    $source = new ComposerIconSetsSource(new FakeInstalledPackages([
        'iconify-set/../secret' => ['path' => $root.'/secret', 'version' => '1.0.0', 'type' => 'iconify-set'],
    ]));

    expect($source->find('../secret'))->toBeNull();
});

it('versions a set by its modified time when composer reports no version', function () {
    $root = temporaryDirectory();
    $path = writeIconSetPackage($root, 'unversioned', '{}');
    touch($path.'/icons.json', 1700000000);
    $packages = new class($path) extends FakeInstalledPackages
    {
        /**
         * Reports one unversioned package at the given path.
         */
        public function __construct(string $path)
        {
            parent::__construct(['iconify-set/unversioned' => ['path' => $path, 'version' => '', 'type' => 'iconify-set']]);
        }

        /**
         * Reports no version, so the set falls back to its modified time.
         */
        public function version(string $package): ?string
        {
            return null;
        }
    };

    expect((new ComposerIconSetsSource($packages))->find('unversioned')?->version)->toBe('iconify-set/unversioned mtime:1700000000');
});

it('keeps scanning past a broken package that shares a prefix with a good one', function () {
    $source = iconSetsSourceFor([
        'acme/glyphs' => ['info' => '{}', 'icons' => false],
        'other/glyphs' => ['info' => '{"prefix":"glyphs"}'],
    ]);

    expect($source->prefixes())->toBe(['glyphs'])
        ->and(normalisePath((string) $source->find('glyphs')?->iconsFile))->toContain('/other/glyphs/icons.json');
});

it('scans the installed packages once per source instance', function () {
    $root = temporaryDirectory();
    $packages = new class extends FakeInstalledPackages
    {
        /**
         * Starts with no packages installed.
         */
        public function __construct()
        {
            parent::__construct([]);
        }

        /**
         * Installs a fake package after the source was built.
         */
        public function install(string $name, string $path): void
        {
            $this->packages[$name] = ['path' => $path, 'version' => '1.0.0', 'type' => 'iconify-set'];
        }
    };
    $source = new ComposerIconSetsSource($packages);

    expect($source->find('late'))->toBeNull();

    $packages->install('acme/late', writeIconSetPackage($root, 'late', '{}'));

    expect($source->find('late'))->toBeNull()
        ->and((new ComposerIconSetsSource($packages))->find('late')?->prefix)->toBe('late');
});
