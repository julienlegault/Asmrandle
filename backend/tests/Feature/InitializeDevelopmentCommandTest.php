<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InitializeDevelopmentCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_initialization_seeds_the_bundled_card_list_only_once(): void
    {
        $this->app['env'] = 'local';

        $this->artisan('cards:initialize-development')->assertSuccessful();
        $count = DB::table('cards')->count();
        $this->assertGreaterThan(20, $count);
        $this->assertDatabaseHas('cards', ['slug' => 'rumbling-sentry']);

        $this->artisan('cards:initialize-development')->assertSuccessful();
        $this->assertSame($count, DB::table('cards')->count());
    }
}
