<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_login_protects_dashboard_and_password_change_revokes_session(): void
    {
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => Hash::make('a-long-password'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->post('/admin/login', ['username' => 'admin', 'password' => 'wrong'])
            ->assertSessionHasErrors('username');
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->post('/admin/login', ['username' => 'admin', 'password' => 'a-long-password'])
            ->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        DB::table('admin_accounts')->where('id', $id)->update(['password' => Hash::make('another-password')]);
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->post('/admin/login', ['username' => 'admin', 'password' => 'another-password'])->assertRedirect('/admin');
        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_admin_pages_show_admin_branding(): void
    {
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $favicon = '<link rel="icon" type="image/png" sizes="96x96" href="/favicons/admin-favicon.png">';

        $this->get('/admin/login')->assertOk()->assertSee($favicon, false);
        $this->withSession(['admin' => ['id' => $id, 'password_hash' => $hash]])
            ->get('/admin')->assertOk()->assertSee($favicon, false)
            ->assertSee('<h1><img src="/images/Logo-Play.png" alt="Admin dashboard"></h1>', false);
        $this->get('/favicons/admin-favicon.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/images/Logo-Play.png')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_dashboard_counts_completed_games_at_rollover_and_calculates_results(): void
    {
        Carbon::setTestNow('2026-03-16 05:59:59 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cards = [];
        for ($i = 0; $i < 20; $i++) {
            $cards[] = ['name' => "card-{$i}", 'img' => "https://example.test/{$i}.jpg", 'popularity' => $i + 0.25];
        }
        DB::table('daily_challenges')->insert([
            'date' => '2026-03-15', 'cards' => json_encode($cards), 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[false, true], [false, false], [true, true]] as [$hard, $first]) {
            $answers = array_fill(0, 10, true);
            $answers[0] = $first;
            $answers[3] = $answers[4] = ! $hard && $first;
            DB::table('game_results')->insert([
                'submission_id' => (string) Str::uuid(), 'date' => '2026-03-15', 'hard_mode' => $hard,
                'score' => count(array_filter($answers)), 'first_ten' => false,
                'answers' => json_encode($answers), 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('practice_plays')->insert([
            ['created_at' => '2026-03-15 05:59:59'],
            ['created_at' => '2026-03-15 06:00:00'],
            ['created_at' => '2026-03-16 05:59:59'],
            ['created_at' => '2026-03-16 06:00:00'],
        ]);
        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];
        $this->withSession($session)->get('/admin')->assertOk()
            ->assertViewHas('totalGames', 6)->assertViewHas('practiceToday', 2)
            ->assertViewHas('statsFrom', '2026-02-14')->assertViewHas('statsTo', '2026-03-15')
            ->assertViewHas('counts', [[0, 0, 0, 0, 0, 0, 0, 1, 0, 0, 1], [0, 0, 0, 0, 0, 0, 0, 0, 1, 0, 0]])
            ->assertViewHas('hardestQuestion', ['number' => 4, 'correct' => 1, 'percentage' => 1 / 3 * 100])
            ->assertSee('4: 33.3%')
            ->assertSee('Regular correct: 50.0%')->assertSee('Hard correct: 100.0%')
            ->assertSee('Combined correct: 66.7%')->assertSee('0.2500%')
            ->assertDontSee('class="bar combined"')
            ->assertDontSee('<span class="combined"></span> Combined', false)
            ->assertSee('https://example.test/0.jpg');
        Carbon::setTestNow('2026-03-16 06:00:00 UTC');
        $this->withSession($session)->get('/admin')->assertOk()
            ->assertViewHas('practiceToday', 1)->assertViewHas('hardestQuestion', null)
            ->assertViewHas('statsFrom', '2026-02-15')->assertViewHas('statsTo', '2026-03-16')
            ->assertSee('The daily challenge has not been started yet.');
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/admin/login', ['username' => 'nobody', 'password' => 'wrong'])->assertRedirect();
        }
        $this->post('/admin/login', ['username' => 'nobody', 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_admin_navigation_stays_on_the_forwarded_origin(): void
    {
        DB::table('admin_accounts')->insert([
            'username' => 'admin', 'password' => Hash::make('a-long-password'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withHeaders([
            'Host' => 'container:8000',
            'X-Forwarded-Host' => 'example-8000.app.github.dev',
            'X-Forwarded-Proto' => 'https',
        ]);
        $this->get('/admin')->assertHeader('Location', '/admin/login');
        $this->get('/admin/login')->assertSee('action="/admin/login"', false);
        $this->post('/admin/login', [])->assertHeader('Location', '/admin/login')->assertSessionHasErrors();
        $this->post('/admin/login', ['username' => 'admin', 'password' => 'wrong'])
            ->assertHeader('Location', '/admin/login')->assertSessionHasErrors('username');
        $this->post('/admin/login', ['username' => 'admin', 'password' => 'a-long-password'])
            ->assertHeader('Location', '/admin');
        $this->get('/admin')->assertOk()->assertSee('action="/admin/logout"', false);
        $this->post('/admin/logout')->assertHeader('Location', '/admin/login');
    }

    public function test_dashboard_displays_new_statistics(): void
    {
        Carbon::setTestNow('2026-03-20 05:59:59 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cards = [];
        for ($i = 0; $i < 20; $i++) {
            $cards[] = ['name' => "card-{$i}", 'img' => "https://example.test/{$i}.jpg", 'popularity' => $i + 0.25];
        }
        DB::table('daily_challenges')->insert([
            'date' => '2026-03-19', 'cards' => json_encode($cards), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Add game results for different days
        // Day 1 (2026-03-19 - today): 5 games, 2 shared including the first 10
        for ($i = 0; $i < 5; $i++) {
            $answers = array_fill(0, 10, true);
            DB::table('game_results')->insert([
                'submission_id' => (string) Str::uuid(), 'date' => '2026-03-19', 'hard_mode' => false,
                'score' => 10, 'first_ten' => $i === 0, 'score_copied' => $i < 2,
                'answers' => json_encode($answers), 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Day 2 (2026-03-18 - yesterday): 3 games, none with perfect 10
        for ($i = 0; $i < 3; $i++) {
            $answers = array_fill(0, 10, true);
            $answers[0] = false;
            DB::table('game_results')->insert([
                'submission_id' => (string) Str::uuid(), 'date' => '2026-03-18', 'hard_mode' => false,
                'score' => 9, 'first_ten' => false, 'score_copied' => $i === 0,
                'answers' => json_encode($answers), 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];
        $response = $this->withSession($session)->get('/admin')->assertOk();

        // Check view data
        $response->assertViewHas('firstTenCopied', true);
        $response->assertViewHas('scoresShared', 2)->assertViewHas('totalScoresShared', 3);
        $response->assertViewHas('perfectScoreStats', [
            'noPerfects' => 1,
            'totalDays' => 2,
            'percentage' => 50.0,
        ]);
        $response->assertViewHas('dailyPlaysPerDay', 4.0);
        $response->assertViewHas('allTimeAverageScore', 9.625);

        // Check displayed text
        $html = preg_replace('/\s+/', ' ', $response->getContent());
        $this->assertStringContainsString('<div class="stat-label">Days with no perfect 10s</div> <strong>1/2 <span class="muted">(50.0%)</span></strong>', $html);
        $this->assertStringContainsString('<div class="stat-label">Daily plays per day</div> <strong>4.0</strong>', $html);
        $this->assertStringContainsString('<div class="stat-label">Average score</div> <strong>9.63</strong>', $html);
        $this->assertStringContainsString('<div class="stat-label">Scores Shared</div> <strong>3</strong>', $html);

        preg_match_all('/data-detail-dialog="([^"]+)"/', $html, $triggers);
        $this->assertNotEmpty($triggers[1]);
        foreach ($triggers[1] as $dialog) {
            $this->assertStringContainsString('<dialog id="'.$dialog.'"', $html);
        }

        $this->withSession($session)->get('/admin?date=2026-03-18')->assertOk()
            ->assertViewHas('firstTenCopied', false)->assertViewHas('scoresShared', 1)
            ->assertViewHas('totalScoresShared', 3)
            ->assertSee('<div class="stat-label">First 10 copied</div><strong>—</strong>', false)
            ->assertSee('<div class="stat-label">Scores Shared</div><strong>1</strong>', false);
        $this->withSession($session)->get('/admin?date=2026-03-17')->assertOk()
            ->assertViewHas('firstTenCopied', false)->assertViewHas('scoresShared', 0);
    }

    public function test_speedy_runs_count_only_recorded_durations_under_one_minute_across_modes_and_dates(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([59999, 60000, null] as $duration) {
            DB::table('game_results')->insert([
                'submission_id' => (string) Str::uuid(), 'date' => '2026-03-19', 'hard_mode' => false,
                'score' => 0, 'first_ten' => false, 'answers' => json_encode(array_fill(0, 10, false)),
                'duration_ms' => $duration, 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('practice_plays')->insert(['duration_ms' => $duration, 'created_at' => now()]);
        }

        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];
        foreach (['/admin', '/admin?date=2026-03-18'] as $url) {
            $this->withSession($session)->get($url)->assertOk()
                ->assertViewHas('allTimeDurations', ['speedy' => 2, 'fastest' => 59999, 'average' => 59999.5])
                ->assertSee('<div class="stat-label">Speedy Runs</div>', false);
        }
    }

    public function test_duration_statistics_follow_selected_game_day_and_exclude_missing_durations(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];
        $this->withSession($session)->get('/admin')->assertOk()
            ->assertViewHas('dailyDurations', ['speedy' => 0, 'fastest' => null, 'average' => null])
            ->assertViewHas('allTimeDurations', ['speedy' => 0, 'fastest' => null, 'average' => null])
            ->assertSee('<div class="stat-label">Average Run Duration</div><strong class="duration-value">—</strong>', false)
            ->assertSee('<div class="stat-label">Average Run Duration</div>
                <strong class="duration-value">—</strong>', false);

        foreach ([['2026-03-19', 59999], ['2026-03-19', 60000], ['2026-03-18', 120000], ['2026-03-19', null]] as [$date, $duration]) {
            DB::table('game_results')->insert([
                'submission_id' => (string) Str::uuid(), 'date' => $date, 'hard_mode' => false,
                'score' => 0, 'first_ten' => false, 'answers' => json_encode(array_fill(0, 10, false)),
                'duration_ms' => $duration, 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach ([
            ['2026-03-19 05:59:59', 0], ['2026-03-19 06:00:00', 45000],
            ['2026-03-20 05:59:59', 80000], ['2026-03-20 06:00:00', 10000],
            ['2026-03-19 06:00:00', null],
        ] as [$createdAt, $duration]) {
            DB::table('practice_plays')->insert(['created_at' => $createdAt, 'duration_ms' => $duration]);
        }

        $this->withSession($session)->get('/admin?date=2026-03-19')->assertOk()
            ->assertViewHas('practiceToday', 3)
            ->assertViewHas('dailyDurations', ['speedy' => 2, 'fastest' => 45000, 'average' => 61249.75])
            ->assertViewHas('allTimeDurations', ['speedy' => 4, 'fastest' => 0, 'average' => 374999 / 7])
            ->assertSee('<div class="stat-label">Fastest Run</div><strong class="duration-value">45.0 s</strong>', false)
            ->assertSee('<div class="stat-label">Average Run Duration</div><strong class="duration-value">61.2 s</strong>', false)
            ->assertSee('<strong class="duration-value">53.6 s</strong>', false);
        $this->withSession($session)->get('/admin?date=2026-03-18')->assertOk()
            ->assertViewHas('dailyDurations', ['speedy' => 1, 'fastest' => 0, 'average' => 60000])
            ->assertSee('<div class="stat-label">Fastest Run</div><strong class="duration-value">0.0 s</strong>', false)
            ->assertSee('<div class="stat-label">Average Run Duration</div><strong class="duration-value">60.0 s</strong>', false);
        $this->withSession($session)->get('/admin')->assertOk()
            ->assertViewHas('dailyDurations', ['speedy' => 1, 'fastest' => 10000, 'average' => 10000]);
    }

    public function test_all_time_day_statistics_include_the_current_game_day(): void
    {
        Carbon::setTestNow('2026-03-20 05:59:59 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];

        $insertResult = function (string $date, int $score, string $createdAt): void {
            DB::table('game_results')->insert([
                'submission_id' => (string) Str::uuid(), 'date' => $date, 'hard_mode' => false,
                'score' => $score, 'first_ten' => false, 'answers' => json_encode(array_fill(0, 10, true)),
                'completed_at' => $createdAt, 'created_at' => $createdAt, 'updated_at' => $createdAt,
            ]);
        };
        $insertResult('2026-03-19', 9, '2026-03-19 06:00:00');
        $insertResult('2026-03-19', 9, '2026-03-20 05:59:59');

        $this->withSession($session)->get('/admin')->assertOk()
            ->assertViewHas('perfectScoreStats', ['noPerfects' => 1, 'totalDays' => 1, 'percentage' => 100.0])
            ->assertViewHas('dailyPlaysPerDay', 2.0);

        $insertResult('2026-03-17', 10, '2026-03-17 12:00:00');
        $insertResult('2026-03-17', 8, '2026-03-17 13:00:00');
        $insertResult('2026-03-18', 10, '2026-03-19 05:59:59');
        $insertResult('2026-03-20', 10, '2026-03-20 06:00:00');

        $this->withSession($session)->get('/admin?date=2026-03-17')->assertOk()
            ->assertViewHas('perfectScoreStats', ['noPerfects' => 1, 'totalDays' => 3, 'percentage' => (1 / 3) * 100])
            ->assertViewHas('dailyPlaysPerDay', 5 / 3)
            ->assertSee('1/3 <span class="muted">(33.3%)</span>', false);

        Carbon::setTestNow('2026-03-20 06:00:00 UTC');
        $this->withSession($session)->get('/admin')->assertOk()
            ->assertViewHas('perfectScoreStats', [
                'noPerfects' => 1, 'totalDays' => 4, 'percentage' => 25.0,
            ])
            ->assertViewHas('dailyPlaysPerDay', 1.5);
    }

    public function test_dashboard_allows_viewing_historical_dates(): void
    {
        Carbon::setTestNow('2026-03-20 06:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Insert game results for two different dates
        $cards = [];
        for ($i = 0; $i < 20; $i++) {
            $cards[] = ['name' => "card-{$i}", 'img' => "https://example.test/{$i}.jpg", 'popularity' => $i + 0.25];
        }
        DB::table('daily_challenges')->insertOrIgnore([
            'date' => '2026-03-18', 'cards' => json_encode($cards), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('daily_challenges')->insertOrIgnore([
            'date' => '2026-03-19', 'cards' => json_encode($cards), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Add game results for past dates
        for ($i = 0; $i < 5; $i++) {
            DB::table('game_results')->insert([
                'submission_id' => (string) Str::uuid(), 'date' => '2026-03-18', 'hard_mode' => false,
                'score' => 5, 'first_ten' => false, 'answers' => json_encode(array_fill(0, 10, false)),
                'completed_at' => '2026-03-18 12:00:00', 'created_at' => '2026-03-18 12:00:00', 'updated_at' => '2026-03-18 12:00:00',
            ]);
        }

        for ($i = 0; $i < 8; $i++) {
            DB::table('game_results')->insert([
                'submission_id' => (string) Str::uuid(), 'date' => '2026-03-19', 'hard_mode' => false,
                'score' => 7, 'first_ten' => false, 'answers' => json_encode(array_fill(0, 10, false)),
                'completed_at' => '2026-03-19 12:00:00', 'created_at' => '2026-03-19 12:00:00', 'updated_at' => '2026-03-19 12:00:00',
            ]);
        }

        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];

        // Test viewing today's date (default) - gameDate() will be 2026-03-20
        $this->withSession($session)->get('/admin')
            ->assertOk()
            ->assertViewHas('date', '2026-03-20')
            ->assertViewHas('gameDate', '2026-03-20')
            ->assertSee('date-selector', false)
            ->assertSee('max="2026-03-20"', false);

        // Test viewing historical date - yesterday
        $this->withSession($session)->get('/admin?date=2026-03-19')
            ->assertOk()
            ->assertViewHas('date', '2026-03-19')
            ->assertViewHas('gameDate', '2026-03-20')
            ->assertSee('(historical)', false)
            ->assertViewHas('results', function ($results) {
                return $results->count() === 8;
            });

        // Test viewing historical date - two days ago
        $this->withSession($session)->get('/admin?date=2026-03-18')
            ->assertOk()
            ->assertViewHas('date', '2026-03-18')
            ->assertViewHas('results', function ($results) {
                return $results->count() === 5;
            });

        // Test that future dates are rejected (redirects or ignores the parameter)
        $this->withSession($session)->get('/admin?date=2026-03-21')
            ->assertOk()
            ->assertViewHas('date', '2026-03-20'); // Should default back to today

        // Test invalid date format is handled gracefully
        $this->withSession($session)->get('/admin?date=invalid-date')
            ->assertOk()
            ->assertViewHas('date', '2026-03-20'); // Should default back to today
    }

    public function test_stat_history_returns_daily_values_and_null_for_days_without_data(): void
    {
        Carbon::setTestNow('2026-03-20 07:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];
        $insert = fn (int $score, ?int $duration) => DB::table('game_results')->insert([
            'submission_id' => (string) Str::uuid(), 'date' => '2026-03-19', 'hard_mode' => false,
            'score' => $score, 'first_ten' => false, 'answers' => json_encode(array_fill(0, 10, true)),
            'duration_ms' => $duration, 'completed_at' => '2026-03-19 08:00:00', 'created_at' => '2026-03-19 08:00:00', 'updated_at' => '2026-03-19 08:00:00',
        ]);
        $insert(10, 90000);
        $insert(7, 30000);
        DB::table('practice_plays')->insert(['created_at' => '2026-03-19 09:00:00', 'duration_ms' => 20000]);

        $history = fn (string $metric) => collect($this->withSession($session)
            ->getJson("/admin/stat-history?metric={$metric}&days=3")->assertOk()->json('data'))->pluck('value', 'date');

        $this->assertSame(['2026-03-18', '2026-03-19', '2026-03-20'], $history('games')->keys()->all());
        $this->assertSame(3, $history('games')['2026-03-19']);
        $this->assertSame(2, $history('dailyPlays')['2026-03-19']);
        $this->assertSame(1, $history('perfects')['2026-03-19']);
        $this->assertSame(2, $history('speedy')['2026-03-19']);
        $this->assertSame(20000, $history('fastest')['2026-03-19']);
        $this->assertNull($history('fastest')['2026-03-18']);
        $this->assertNull($history('avgDuration')['2026-03-20']);
        $this->assertEquals(46666.67, round($history('avgDuration')['2026-03-19'], 2));
        $this->withSession($session)->getJson('/admin/stat-history?metric=bogus')->assertStatus(400);
    }

    public function test_shares_history_marks_only_days_when_the_first_ten_was_copied(): void
    {
        Carbon::setTestNow('2026-03-20 07:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([
            ['2026-03-18', true, true],
            ['2026-03-18', false, true],
            ['2026-03-19', true, false],
            ['2026-03-19', false, true],
        ] as [$date, $firstTen, $copied]) {
            DB::table('game_results')->insert([
                'submission_id' => (string) Str::uuid(), 'date' => $date, 'hard_mode' => false,
                'score' => 10, 'first_ten' => $firstTen, 'score_copied' => $copied,
                'answers' => json_encode(array_fill(0, 10, true)), 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];
        $this->withSession($session)->getJson('/admin/stat-history?metric=shares&days=3')
            ->assertOk()->assertExactJson(['data' => [
                ['date' => '2026-03-18', 'value' => 2, 'firstTenCopied' => true],
                ['date' => '2026-03-19', 'value' => 1, 'firstTenCopied' => false],
                ['date' => '2026-03-20', 'value' => 0, 'firstTenCopied' => false],
            ]]);
        $this->withSession($session)->getJson('/admin/stat-history?metric=games&days=1')
            ->assertOk()->assertExactJson(['data' => [['date' => '2026-03-20', 'value' => 0]]]);
    }

    public function test_abandoned_runs_are_counted_by_day_and_round_without_affecting_completed_stats(): void
    {
        Carbon::setTestNow('2026-03-20 07:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];

        $this->insertResult(['date' => '2026-03-19', 'score' => 10]);
        $this->insertResult(['date' => '2026-03-19', 'score' => null, 'answers' => null, 'completed_at' => null, 'rounds_completed' => 0]);
        $this->insertResult(['date' => '2026-03-20', 'score' => null, 'answers' => null, 'completed_at' => null, 'rounds_completed' => 3]);
        $this->insertResult(['date' => '2026-03-20', 'score' => null, 'answers' => null, 'completed_at' => null, 'rounds_completed' => 3]);

        $this->withSession($session)->getJson('/admin/stat-history?metric=abandoned&days=2')
            ->assertOk()->assertExactJson(['data' => [
                ['date' => '2026-03-19', 'value' => 1],
                ['date' => '2026-03-20', 'value' => 2],
            ]]);

        $this->withSession($session)->get('/admin?date=2026-03-20')->assertOk()
            ->assertViewHas('totalAbandoned', 3)
            ->assertViewHas('abandonedToday', 2)
            ->assertViewHas('abandonedByRound', [0, 0, 0, 2, 0, 0, 0, 0, 0, 0])
            ->assertViewHas('totalGames', 1);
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

    public function test_dashboard_and_graphs_use_independent_inclusive_date_ranges(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];
        $this->insertResult(['device_id' => 'old', 'date' => '2026-03-17']);
        $this->insertResult(['device_id' => 'a', 'date' => '2026-03-18', 'score' => 10, 'score_copied' => true]);
        $this->insertResult(['device_id' => 'a', 'date' => '2026-03-19', 'score' => 8, 'duration_ms' => 70000]);
        $this->insertResult(['device_id' => 'b', 'date' => '2026-03-19', 'score' => 6, 'duration_ms' => null]);
        $this->insertResult(['device_id' => 'later', 'date' => '2026-03-20']);
        foreach ([
            ['2026-03-18 05:59:59', 10000],
            ['2026-03-18 06:00:00', 30000],
            ['2026-03-20 05:59:59', 90000],
            ['2026-03-20 06:00:00', 20000],
        ] as [$createdAt, $duration]) {
            DB::table('practice_plays')->insert(['created_at' => $createdAt, 'duration_ms' => $duration]);
        }

        $this->withSession($session)
            ->get('/admin?date=2026-03-17&stats_from=2026-03-18&stats_to=2026-03-19&insights_from=2026-03-19&insights_to=2026-03-19')
            ->assertOk()
            ->assertViewHas('date', '2026-03-17')
            ->assertViewHas('totalGames', 5)
            ->assertViewHas('totalScoresShared', 1)
            ->assertViewHas('allTimeDurations', ['speedy' => 2, 'fastest' => 30000, 'average' => 60000])
            ->assertViewHas('perfectScoreStats', ['noPerfects' => 1, 'totalDays' => 2, 'percentage' => 50.0])
            ->assertViewHas('dailyPlaysPerDay', 1.5)
            ->assertViewHas('allTimeAverageScore', 8.0)
            ->assertViewHas('insights', fn ($insights) => $insights['windowDays'] === 1
                && $insights['players']['uniqueDevices'] === 2
                && $insights['players']['returningRate'] === 50.0);

        $this->withSession($session)->getJson('/admin/stat-history?metric=games&from=2026-03-18&to=2026-03-19')
            ->assertOk()->assertExactJson(['data' => [
                ['date' => '2026-03-18', 'value' => 2],
                ['date' => '2026-03-19', 'value' => 3],
            ]]);
        $this->withSession($session)->getJson('/admin/stat-history?metric=returningDevices&from=2026-03-19&to=2026-03-19')
            ->assertOk()->assertExactJson(['data' => [['date' => '2026-03-19', 'value' => 1]]]);
        $this->withSession($session)->getJson('/admin/stat-history?metric=games&from=2025-03-01&to=2026-03-19')
            ->assertOk()->assertJsonCount(384, 'data');
        $this->insertResult(['device_id' => 'boundary', 'date' => '2026-02-19']);
        $this->insertResult(['device_id' => 'too-old', 'date' => '2026-02-18']);
        $this->withSession($session)->get('/admin')
            ->assertViewHas('statsFrom', '2026-02-19')
            ->assertViewHas('statsTo', '2026-03-20')
            ->assertViewHas('insightsFrom', '2026-02-19')
            ->assertViewHas('insightsTo', '2026-03-20')
            ->assertViewHas('totalGames', 10)
            ->assertViewHas('insights', fn ($insights) => $insights['windowDays'] === 30
                && $insights['players']['uniqueDevices'] === 5);
    }

    public function test_dashboard_and_graphs_reject_invalid_date_ranges(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];
        foreach ([
            'from=2026-03-20&to=2026-03-19',
            'from=2026-03-19&to=2026-03-21',
            'from=2026-02-30&to=2026-03-19',
            'from=2026-03-19',
        ] as $query) {
            $this->withSession($session)->getJson("/admin/stat-history?metric=games&{$query}")->assertUnprocessable();
        }
        $this->withSession($session)->getJson('/admin?stats_from=2026-03-20&stats_to=2026-03-19')
            ->assertUnprocessable();
        $this->withSession($session)->getJson('/admin?insights_from=2026-03-19')
            ->assertUnprocessable();
    }

    public function test_device_stat_history_splits_daily_devices_into_new_and_returning(): void
    {
        Carbon::setTestNow('2026-03-20 07:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];
        $this->insertResult(['device_id' => 'a', 'date' => '2026-03-19']);
        $this->insertResult(['device_id' => 'a', 'date' => '2026-03-20']);
        $this->insertResult(['device_id' => 'b', 'date' => '2026-03-20']);

        $history = fn (string $metric) => collect($this->withSession($session)
            ->getJson("/admin/stat-history?metric={$metric}&days=3")->assertOk()->json('data'))->pluck('value', 'date');

        $this->assertSame(0, $history('activeDevices')['2026-03-18']);
        $this->assertSame(1, $history('activeDevices')['2026-03-19']);
        $this->assertSame(2, $history('activeDevices')['2026-03-20']);
        $this->assertSame(1, $history('newDevices')['2026-03-19']);
        $this->assertSame(1, $history('newDevices')['2026-03-20']);
        $this->assertSame(0, $history('returningDevices')['2026-03-19']);
        $this->assertSame(1, $history('returningDevices')['2026-03-20']);
    }

    public function test_most_accurate_speed_uses_unrounded_average_scores(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[13, 4, 20000], [16, 5, 40000]] as [$count, $perfects, $duration]) {
            for ($i = 0; $i < $count; $i++) {
                $this->insertResult(['score' => $i < $perfects ? 10 : 9, 'duration_ms' => $duration]);
            }
        }

        $this->withSession(['admin' => ['id' => $id, 'password_hash' => $hash]])
            ->get('/admin')->assertOk()
            ->assertSee('<span class="stat-label">Most Accurate Speed</span><strong class="duration-value">33–40 s</strong>', false);
    }

    public function test_stats_and_seeded_runs_pages_render_with_their_own_navigation(): void
    {
        Carbon::setTestNow('2026-03-20 12:00:00 UTC');
        $hash = Hash::make('a-long-password');
        $id = DB::table('admin_accounts')->insertGetId([
            'username' => 'admin', 'password' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $session = ['admin' => ['id' => $id, 'password_hash' => $hash]];

        $this->withSession($session)->get('/admin')->assertOk()
            ->assertSee('href="/admin/seeded-runs"', false)->assertSee('Flagged submissions', false);
        $this->withSession($session)->get('/admin/seeded-runs')->assertOk()
            ->assertSee('href="/admin/seeded-runs"', false)->assertDontSee('Flagged submissions', false);
    }
}
