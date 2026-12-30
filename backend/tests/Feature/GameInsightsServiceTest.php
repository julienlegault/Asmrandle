<?php

namespace Tests\Feature;

use App\Services\GameInsightsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class GameInsightsServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_game_insights_flag_suspicious_submissions_and_ignore_missing_devices(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $this->insertResult(['device_id' => 'fast', 'score' => 10, 'duration_ms' => 20000]);
        $this->insertResult(['device_id' => 'slowperfect', 'score' => 10, 'duration_ms' => 40000]);
        $this->insertResult(['device_id' => 'repeat']);
        $this->insertResult(['device_id' => 'repeat']);
        $this->insertResult(['device_id' => null, 'score' => 10, 'duration_ms' => null]);

        $insights = app(GameInsightsService::class)->build('2026-03-20');

        $this->assertSame(1, $insights['suspicious']['fastPerfects']);
        $this->assertSame(2, $insights['suspicious']['repeatSubmissions']);
        $this->assertSame(3, $insights['suspicious']['total']);
        $this->assertSame(1, $insights['speed']['buckets'][0]['count']);
        $this->assertSame(1, $insights['speed']['buckets'][1]['count']);
        $this->assertSame(2, $insights['speed']['buckets'][3]['count']);
    }

    public function test_game_insights_keep_recent_rows_for_each_suspicious_category(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $this->insertResult(['device_id' => 'fast', 'date' => '2026-03-19', 'score' => 10, 'duration_ms' => 20000]);
        for ($i = 0; $i < 22; $i++) {
            $this->insertResult([
                'device_id' => 'repeat', 'date' => '2026-03-20', 'score' => $i === 0 ? 10 : 5,
                'duration_ms' => $i === 0 ? 20000 : 50000,
            ]);
        }

        $suspicious = app(GameInsightsService::class)->build('2026-03-20')['suspicious'];
        $this->assertSame(23, $suspicious['total']);
        $this->assertCount(20, $suspicious['rows']);
        $this->assertSame(2, $suspicious['fastPerfects']);
        $this->assertCount(2, $suspicious['fastRows']);
        $this->assertContains('fast', array_column($suspicious['fastRows'], 'device'));
        $this->assertSame(22, $suspicious['repeatSubmissions']);
        $this->assertCount(20, $suspicious['repeatRows']);
        $this->assertTrue($suspicious['fastRows'][0]['repeat']);
    }

    public function test_weekday_play_averages_use_game_days_including_days_without_plays(): void
    {
        foreach (array_merge(
            array_fill(0, 5, '2026-03-18 07:00:00'),
            ['2026-03-19 05:59:00'],
            array_fill(0, 6, '2026-03-19 06:00:00'),
        ) as $createdAt) {
            DB::table('practice_plays')->insert(['created_at' => $createdAt]);
        }

        $times = app(GameInsightsService::class)->build('2026-03-20')['playTimes'];
        $this->assertEquals(['label' => 'Wednesday', 'count' => 6, 'average' => 1.5], $times['weekdays'][2]);
        $this->assertEquals(['label' => 'Thursday', 'count' => 6, 'average' => 1.2], $times['weekdays'][3]);
        $this->assertSame(6, $times['minutes'][intdiv(strtotime('2026-03-19 06:00:00 UTC'), 60)]);
    }

    public function test_speed_bands_include_fractional_seconds_and_all_long_runs(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $durations = [
            [0, 32999], [33000, 40999], [41000, 49999], [50000, 55999],
            [56000, 59999], [60000, 70999], [71000, 119999], [120000, 179999],
            [180000, 299999], [300000, 600000],
        ];
        foreach ($durations as $index => $band) {
            foreach ($band as $duration) {
                $this->insertResult(['score' => $index + 1, 'duration_ms' => $duration]);
            }
        }
        $this->insertResult(['score' => 10, 'duration_ms' => null]);

        $buckets = app(GameInsightsService::class)->build('2026-03-20')['speed']['buckets'];
        $this->assertCount(count($durations), $buckets);
        foreach ($buckets as $index => $bucket) {
            $this->assertSame(2, $bucket['count']);
            $this->assertEquals($index + 1, $bucket['averageScore']);
        }
    }

    public function test_game_insights_calculate_returning_device_share_and_next_day_retention(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $this->insertResult(['device_id' => 'returner', 'date' => '2026-03-18', 'created_at' => '2026-03-18 12:00:00']);
        $this->insertResult(['device_id' => 'returner', 'date' => '2026-03-19', 'created_at' => '2026-03-19 12:00:00']);
        $this->insertResult(['device_id' => 'newcomer', 'date' => '2026-03-20', 'created_at' => '2026-03-20 12:00:00']);

        $players = app(GameInsightsService::class)->build('2026-03-20')['players'];

        $this->assertSame(2, $players['uniqueDevices']);
        $this->assertEquals(33.3, $players['returningRate']);
        $this->assertEquals(50.0, $players['retention'][0]['rate']);
    }

    private function insertResult(array $overrides): void
    {
        // Helper rows are completed runs unless a test passes completed_at explicitly.
        DB::table('game_results')->insert(array_merge([
            'submission_id' => (string) Str::uuid(), 'device_id' => null, 'date' => '2026-03-19',
            'hard_mode' => false, 'score' => 5, 'first_ten' => false, 'score_copied' => false,
            'answers' => json_encode(array_fill(0, 10, true)), 'duration_ms' => 50000,
            'completed_at' => $overrides['created_at'] ?? '2026-03-19 12:00:00',
            'created_at' => '2026-03-19 12:00:00', 'updated_at' => now(),
        ], $overrides));
    }

    public function test_top_players_rank_by_days_then_games_within_range_with_daily_average_scores(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $this->insertResult(['device_id' => 'dev-11111', 'date' => '2026-03-18', 'score' => 10]);
        $this->insertResult(['device_id' => 'dev-11111', 'date' => '2026-03-19', 'score' => 4]);
        $this->insertResult(['device_id' => 'dev-11111', 'date' => '2026-03-19', 'score' => 7]);
        $this->insertResult(['device_id' => 'dev-22222', 'date' => '2026-03-18', 'score' => 2]);
        $this->insertResult(['device_id' => 'dev-22222', 'date' => '2026-03-19', 'score' => 3]);
        $this->insertResult(['device_id' => 'dev-22222', 'date' => '2026-03-19', 'score' => 3]);
        $this->insertResult(['device_id' => 'dev-22222', 'date' => '2026-03-19', 'score' => 3]);
        $this->insertResult(['device_id' => 'dev-33333', 'date' => '2026-03-16', 'score' => 1]);
        $this->insertResult(['device_id' => 'dev-33333', 'date' => '2026-03-17', 'score' => 1]);
        $this->insertResult(['device_id' => 'dev-33333', 'date' => '2026-03-18', 'score' => 1]);
        $this->insertResult(['device_id' => 'dev-33333', 'date' => '2026-03-19', 'score' => 1]);
        $this->insertResult(['device_id' => 'dev-44444', 'date' => '2026-03-01', 'score' => 10]);
        $this->insertResult(['device_id' => null, 'date' => '2026-03-19', 'score' => 10]);

        $top = app(GameInsightsService::class)->build('2026-03-20', '2026-03-16')['topPlayers'];

        $players = $top['players'];
        $this->assertSame(['2026-03-16', '2026-03-17', '2026-03-18', '2026-03-19', '2026-03-20'], $top['dates']);
        $this->assertSame(['33333', '22222', '11111'], array_column($players, 'label'));
        $this->assertSame([4, 2, 2], array_column($players, 'daysPlayed'));
        $this->assertSame([4, 4, 3], array_column($players, 'games'));
        $this->assertSame(['2026-03-18' => 2.0, '2026-03-19' => 3.0], $players[1]['scores']);
        $this->assertSame(5.5, $players[2]['scores']['2026-03-19']);
    }

    public function test_top_player_days_are_marked_when_any_game_qualifies(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $this->insertResult(['device_id' => 'dev-11111', 'date' => '2026-03-18', 'duration_ms' => 60000]);
        $this->insertResult(['device_id' => 'dev-11111', 'date' => '2026-03-19', 'duration_ms' => 59999]);
        $this->insertResult(['device_id' => 'dev-11111', 'date' => '2026-03-19', 'first_ten' => true]);
        $this->insertResult(['device_id' => 'dev-11111', 'date' => '2026-03-19', 'score_copied' => true]);

        $marks = app(GameInsightsService::class)->build('2026-03-20', '2026-03-18')['topPlayers']['players'][0]['marks'];

        $this->assertSame(['speedy' => false, 'firstTen' => false, 'copied' => false], $marks['2026-03-18']);
        $this->assertSame(['speedy' => true, 'firstTen' => true, 'copied' => true], $marks['2026-03-19']);
    }

    public function test_top_players_are_limited_to_ten_devices(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        for ($i = 1; $i <= 11; $i++) {
            $this->insertResult(['device_id' => 'dev-'.str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'date' => '2026-03-19', 'score' => $i % 10]);
        }

        $players = app(GameInsightsService::class)->build('2026-03-20', '2026-03-19')['topPlayers']['players'];

        $this->assertCount(10, $players);
        $this->assertSame(1, $players[0]['daysPlayed']);
    }
}
