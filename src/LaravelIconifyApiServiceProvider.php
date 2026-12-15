<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi;

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconFinder as IconFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoFinder as IconSetInfoFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\Contracts\IconSetInfoSummaryFinder as IconSetInfoSummaryFinderContract;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconFinderCached;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoFinderCached;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoSummaryFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\IconSetInfoSummaryFinderCached;
use AbeTwoThree\LaravelIconifyApi\Icons\RemoteFallbackIconFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\RemoteFallbackIconSetInfoSummaryFinder;
use AbeTwoThree\LaravelIconifyApi\Icons\Support\IconifySvgBuilder;
use AbeTwoThree\LaravelIconifyApi\Icons\Support\SvgIdReplacer;
use AbeTwoThree\LaravelIconifyApi\IconSets\ComposerInstalledPackages;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\IconSetResolver as IconSetResolverContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\Contracts\InstalledPackages as InstalledPackagesContract;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetResolver;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetSourceFactory;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteFallbackConfig;
use AbeTwoThree\LaravelIconifyApi\IconSets\Remote\RemoteIconSets;
use AbeTwoThree\LaravelIconifyApi\Logging\PackageLogger;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;
use RuntimeException;
use Spatie\LaravelPackageTools\Commands\InstallCommand;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class LaravelIconifyApiServiceProvider extends PackageServiceProvider
{
    /**
     * Boots the package unless iconify-api.enabled is off. The icons_location check and `about` run either way.
     */
    public function boot(): static
    {
        // icon() still applies the icons_location shim to a disabled package, so its notice runs before the guard.
        $this->checkRemovedIconsLocationConfig();

        if ($this->app->runningInConsole()) {
            $this->registerAboutCommand();
        }

        if (! config()->boolean('iconify-api.enabled')) {
            return $this;
        }

        parent::boot();

        return $this;
    }

    public function configurePackage(Package $package): void
    {
        /*
         * This class is a Package Service Provider
         *
         * More info: https://github.com/spatie/laravel-package-tools
         */
        $package
            ->name('laravel-iconify-api')
            ->hasConfigFile()
            ->hasViews('iconify-api')
            ->hasRoute('api')
            ->hasInstallCommand(function (InstallCommand $command) {
                $command
                    ->publishConfigFile()
                    ->askToStarRepoOnGitHub('abetwothree/laravel-iconify-api');
            });
    }

    /**
     * Bind the services here, not at boot, so they exist even while the package is disabled.
     */
    public function packageRegistered(): void
    {
        $this->registerServicesBindings();
    }

    /**
     * Run the boot-time checks and registrations that need the finished container.
     */
    public function packageBooted(): void
    {
        $this->checkRemovedHelperConfig();

        $this->registerBladeDirective();

        if (config()->boolean('iconify-api.inline.enabled', true)) {
            $this->registerIconComponent();
        }
    }

    /**
     * The inline.helper config was removed in 1.6. Fail fast when an upgrader
     * relied on it to declare a renamed helper that nothing declares now.
     */
    protected function checkRemovedHelperConfig(): void
    {
        if (config()->get('iconify-api.inline.helper') === null) {
            return;
        }

        $name = config()->get('iconify-api.inline.helper.name');

        // v1 only declared a renamed helper with a valid PHP function name, while
        // inline rendering and the helper were both on.
        if (is_string($name)
            && $name !== 'icon'
            && preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/D', $name) === 1
            && ! function_exists($name)
            && config()->get('iconify-api.inline.enabled', true) !== false
            && config()->get('iconify-api.inline.helper.enabled', true) !== false) {
            throw new RuntimeException(
                "The iconify-api.inline.helper config was removed in 1.6, so {$name}() is no longer declared. "
                ."Declare {$name}() yourself or call icon(), then remove inline.helper from config/iconify-api.php. "
                .'See https://github.com/abetwothree/laravel-iconify-api#using-a-different-helper-name'
            );
        }

        trigger_error(
            'The iconify-api.inline.helper config was removed in 1.6 and is ignored; icon() is always declared. '
            .'Remove inline.helper from config/iconify-api.php. '
            .'See https://github.com/abetwothree/laravel-iconify-api#upgrading-to-16',
            E_USER_DEPRECATED
        );
    }

    /**
     * Raises a deprecation for a leftover iconify-api.icons_location. It was replaced by sources in 2.0,
     * but until 3.0 it still sets the npm source paths, so a v1 config keeps working.
     */
    protected function checkRemovedIconsLocationConfig(): void
    {
        if (IconSetSourceFactory::legacyIconsLocation() === null) {
            return;
        }

        trigger_error(
            'The iconify-api.icons_location config was replaced by iconify-api.sources in 2.0. '
            .'Its value is still used as the path of the npm sources until 3.0. '
            .'Move it into iconify-api.sources and remove icons_location from config/iconify-api.php. '
            .'See https://github.com/abetwothree/laravel-iconify-api#upgrading-to-20',
            E_USER_DEPRECATED
        );
    }

    /**
     * Register @iconify as a call that runs on every render.
     *
     * Building the tag here would freeze it into the compiled view, so a config change
     * would need view:clear and no request could get its own CSP nonce. The directive's
     * optional argument is that nonce, passed straight to IconifyDirective::render().
     */
    protected function registerBladeDirective(): void
    {
        Blade::directive('iconify', function (string $expression): string {
            return '<?php echo app(\\'.IconifyDirective::class.'::class)->render('.$expression.'); ?>';
        });
    }

    /**
     * Add an Iconify section to `php artisan about`.
     *
     * The closure defers reading sources until `about` runs, so a broken config is reported, not thrown.
     */
    protected function registerAboutCommand(): void
    {
        AboutCommand::add('Iconify', fn (): array => [
            'Version' => $this->app->make(InstalledPackagesContract::class)
                ->prettyVersion('abetwothree/laravel-iconify-api') ?? 'unknown',
            'Cache store' => LaravelIconifyApi::cacheStore(),
            'Sources' => $this->describeSources(),
            'Remote fallback' => $this->describeRemoteFallback(),
            'Log channel' => $this->describeLogChannel(),
        ]);
    }

    /**
     * Lists each configured source with how many prefixes it holds, or the config error.
     */
    protected function describeSources(): string
    {
        try {
            $sources = $this->app->make(IconSetSourceFactory::class)->make();
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage();
        }

        $entries = array_values(config()->array('iconify-api.sources'));
        $described = [];

        foreach ($sources as $index => $source) {
            $entry = $entries[$index] ?? null;
            // The factory only builds entries that are arrays with a string `source`.
            $name = is_array($entry) && is_string($entry['source'] ?? null) ? $entry['source'] : '';
            $described[] = $name.': '.count($source->prefixes());
        }

        return $described === [] ? 'none' : implode(', ', $described);
    }

    /**
     * Says whether the remote fallback is on and which hosts it uses, or the config error.
     */
    protected function describeRemoteFallback(): string
    {
        try {
            $fallback = $this->app->make(RemoteFallbackConfig::class);
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage();
        }

        if (! $fallback->enabled) {
            return 'off';
        }

        return $fallback->active() ? 'on: '.implode(', ', $fallback->hosts) : 'off (no cache store)';
    }

    /**
     * Names the channel package logs go to, `off`, or the config error.
     *
     * Laravel answers an undefined channel with an emergency line on every call instead of an error, so it is flagged.
     */
    protected function describeLogChannel(): string
    {
        try {
            $channel = PackageLogger::channelFromConfig();
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage();
        }

        if ($channel === null) {
            return 'off';
        }

        return is_array(config()->get("logging.channels.{$channel}"))
            ? $channel
            : "{$channel} (not defined in config/logging.php)";
    }

    /**
     * Bind the package services, so they exist even while the package is disabled.
     */
    protected function registerServicesBindings(): void
    {
        $this->app->bind(InstalledPackagesContract::class, ComposerInstalledPackages::class);
        $this->app->scoped(IconSetResolverContract::class, IconSetResolver::class);

        // Not shared: every resolve reads the current config.
        $this->app->bind(RemoteFallbackConfig::class, fn (): RemoteFallbackConfig => RemoteFallbackConfig::fromConfig());

        // Scoped, not a singleton: its summary memo lets the API root reuse one fetch within a request only.
        $this->app->scoped(RemoteIconSets::class);

        // Scoped so its memo of logged lines lasts one request; the cache carries the daily limit across requests.
        $this->app->scoped(PackageLogger::class);

        // Iconify keeps its id counter for the lifetime of the page (packages/utils/src/svg/id.ts:23).
        // scoped() gives SvgIdReplacer one counter per request, so a long-lived Octane worker
        // does not carry it into the next page.
        $this->app->scoped(SvgIdReplacer::class);
        $this->app->scoped(IconifySvgBuilder::class);

        // The cache store is read when a finder is resolved, not captured at register
        // time, so a config change after boot still picks the right implementation.
        $this->bindFinder(IconFinderContract::class, IconFinderCached::class, IconFinder::class, RemoteFallbackIconFinder::class);
        $this->bindFinder(
            IconSetInfoSummaryFinderContract::class,
            IconSetInfoSummaryFinderCached::class,
            IconSetInfoSummaryFinder::class,
            RemoteFallbackIconSetInfoSummaryFinder::class,
        );
        $this->bindFinder(IconSetInfoFinderContract::class, IconSetInfoFinderCached::class, IconSetInfoFinder::class);
    }

    protected function registerIconComponent(): void
    {
        if (! config()->boolean('iconify-api.inline.component.enabled', true)) {
            return;
        }

        $name = config()->string('iconify-api.inline.component.name');

        if (blank($name) || $this->componentAliasExists($name)) {
            return;
        }

        Blade::component(Components\Icon::class, $name);
    }

    protected function componentAliasExists(string $name): bool
    {
        if (view()->exists('components.'.$name)) {
            return true;
        }

        if (view()->exists('components.'.str_replace('-', '.', $name))) {
            return true;
        }

        $bladeCompiler = app('blade.compiler');

        /** @var array<string, string> $aliases */
        $aliases = $bladeCompiler->getClassComponentAliases();

        return array_key_exists($name, $aliases);
    }

    /**
     * Bind a finder contract to its cached or plain class, chosen when it is resolved.
     *
     * When a remote decorator is given and the fallback is active, the chosen finder is wrapped in it.
     *
     * @param  class-string  $contract
     * @param  class-string  $cached
     * @param  class-string  $plain
     * @param  class-string|null  $remote
     */
    protected function bindFinder(string $contract, string $cached, string $plain, ?string $remote = null): void
    {
        $this->app->bind($contract, function (Application $app) use ($cached, $plain, $remote) {
            $finder = $app->make(LaravelIconifyApi::cacheStore() !== '' ? $cached : $plain);

            if ($remote === null || ! $app->make(RemoteFallbackConfig::class)->active()) {
                return $finder;
            }

            return $app->make($remote, ['inner' => $finder]);
        });
    }
}
