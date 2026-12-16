<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Tests\Feature\Http;

use AbeTwoThree\LaravelIconifyApi\Tests\TestCase;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\Test;

/**
 * A class-based test, because Pest binds every test in this folder to the shared TestCase and
 * the route domain has to be configured before the provider loads the routes.
 */
final class RouteDomainTest extends TestCase
{
    /**
     * Pin the route domain before the provider loads the routes.
     *
     * @param  Application  $app
     */
    public function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('iconify-api.route_domain', 'icons.example.test');
    }

    /**
     * Serve the collections endpoint on the configured host and 404 on any other.
     */
    #[Test]
    public function it_serves_the_api_only_on_the_configured_route_domain(): void
    {
        $this->get('http://icons.example.test/iconify/api/collections')->assertOk();
        $this->get('http://localhost/iconify/api/collections')->assertNotFound();
    }
}
