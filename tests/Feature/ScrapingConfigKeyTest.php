<?php

namespace Tests\Feature;

use App\Models\ScrapingConfig;
use Tests\TestCase;

class ScrapingConfigKeyTest extends TestCase
{
    public function test_saved_keys_stay_out_of_page_data(): void
    {
        $config = new ScrapingConfig([
            'type' => ScrapingConfig::TYPE_JSON_FEED,
            'auth_credentials' => ['key' => 'sample-key-123'],
        ]);

        // The importers still read it...
        $this->assertSame('sample-key-123', $config->auth_credentials['key']);

        // ...but a page that passes the whole config does not carry it.
        $this->assertArrayNotHasKey('auth_credentials', $config->toArray());
        $this->assertStringNotContainsString('sample-key-123', $config->toJson());
    }
}
