<?php

namespace Tests;

use Illuminate\Support\Facades\DB;

trait CreatesTestCards
{
    protected function createTestCards(): void
    {
        for ($i = 0; $i < 25; $i++) {
            DB::table('cards')->insert([
                'scryfall_id' => "id-{$i}",
                'slug' => "card-{$i}",
                'name' => "Card {$i}",
                'image_url' => "https://example.test/{$i}.jpg",
                'art_url' => "https://example.test/{$i}-art.jpg",
                'inclusion' => $i + 1,
                'potential_decks' => 100,
                'legal' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
