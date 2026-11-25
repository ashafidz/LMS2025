<?php

namespace Tests\Feature\Security;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ForceHttpsTest extends TestCase
{
    protected function tearDown(): void
    {
        URL::forceScheme(null);

        parent::tearDown();
    }

    public function test_urls_use_https_in_production(): void
    {
        $this->app['env'] = 'production';
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', url('/'));
    }

    public function test_urls_keep_configured_scheme_outside_production(): void
    {
        config(['app.url' => 'http://localhost']);
        URL::useOrigin('http://localhost');
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('http://', url('/'));
    }
}
