<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\IconSets\ComposerInstalledPackages;
use Composer\InstalledVersions;

it('lists installed iconify-set packages once each', function () {
    $names = (new ComposerInstalledPackages)->packagesOfType('iconify-set');

    expect($names)->toContain('iconify-set/heroicons')
        ->and($names)->toBe(array_values(array_unique($names)));
});

it('resolves an install path and a version', function () {
    $packages = new ComposerInstalledPackages;
    $pretty = (string) InstalledVersions::getPrettyVersion('iconify-set/heroicons');
    $reference = InstalledVersions::getReference('iconify-set/heroicons');
    $expected = is_string($reference) && $reference !== '' ? $pretty.'@'.$reference : $pretty;

    expect($packages->installPath('iconify-set/heroicons').'/icons.json')->toBeFile()
        ->and($packages->version('iconify-set/heroicons'))->toBe($expected);
});

it('returns null for a package that is not installed', function () {
    expect((new ComposerInstalledPackages)->installPath('acme/not-installed'))->toBeNull()
        ->and((new ComposerInstalledPackages)->version('acme/not-installed'))->toBeNull();
});

it('gives the pretty version alone, or null for a missing package', function () {
    $packages = new ComposerInstalledPackages;

    expect($packages->prettyVersion('iconify-set/heroicons'))->toBe((string) InstalledVersions::getPrettyVersion('iconify-set/heroicons'))
        ->and($packages->prettyVersion('acme/not-installed'))->toBeNull();
});

it('lists nothing for a type no package has', fn () => expect((new ComposerInstalledPackages)->packagesOfType('acme-no-such-type'))->toBe([]));
