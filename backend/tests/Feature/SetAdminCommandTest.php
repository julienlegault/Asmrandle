<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SetAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_command_creates_and_updates_credentials(): void
    {
        $this->artisan('admin:set', ['username' => 'admin'])
            ->expectsQuestion('Password (12-72 bytes)', 'a-long-password')
            ->expectsQuestion('Confirm password', 'a-long-password')
            ->assertSuccessful();
        $this->assertTrue(Hash::check('a-long-password', DB::table('admin_accounts')->value('password')));

        $this->artisan('admin:set', ['username' => 'admin'])
            ->expectsQuestion('Password (12-72 bytes)', 'another-password')
            ->expectsQuestion('Confirm password', 'another-password')
            ->assertSuccessful();
        $this->assertSame(1, DB::table('admin_accounts')->count());
        $this->assertTrue(Hash::check('another-password', DB::table('admin_accounts')->value('password')));

        $this->artisan('admin:set', ['username' => 'admin'])
            ->expectsQuestion('Password (12-72 bytes)', 'short')
            ->expectsQuestion('Confirm password', 'short')
            ->assertFailed();
        $this->assertTrue(Hash::check('another-password', DB::table('admin_accounts')->value('password')));
    }
}
