<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_game_assets_are_served_with_the_correct_content_type(): void
    {
        $this->get('/game/game.css')->assertOk()->assertHeader('content-type', 'text/css; charset=utf-8');
        $this->get('/game/game.js')->assertOk()->assertHeader('content-type', 'text/javascript; charset=utf-8');
        $this->get('/game/score-history.js')->assertOk();
        $this->get('/game/missing.js')->assertNotFound();
    }
}
