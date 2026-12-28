<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScoreCopiedMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_share_flag_migration_preserves_existing_values(): void
    {
        $migration = require database_path('migrations/2026_11_24_000000_rename_first_ten_copied_to_score_copied.php');
        $migration->down();
        DB::table('game_results')->insert([
            'submission_id' => (string) Str::uuid(), 'date' => '2026-03-19', 'hard_mode' => false,
            'score' => 10, 'first_ten' => true, 'first_ten_copied' => true,
            'answers' => json_encode(array_fill(0, 10, true)), 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $migration->up();
        $this->assertSame(1, DB::table('game_results')->value('score_copied'));
    }
}
