<?php

namespace App\Http\Controllers;

use App\Services\DeviceService;
use App\Services\GameService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GameController extends Controller
{
    public function config(GameService $games)
    {
        $date = $games->gameDate();

        return response()->json([
            'fastModeAvailable' => app()->environment('local'),
            'logo' => $games->logoForDate($date),
            'welcomeText' => DB::table('daily_challenges')->where('date', $date)->where('seeded', true)->value('welcome_text'),
        ])->header('Cache-Control', 'no-store');
    }

    public function previewWelcome(Request $request)
    {
        abort_unless(app()->environment('local'), 404);
        $data = $request->validate(['date' => 'required|date_format:Y-m-d']);

        return response()->json([
            'welcomeText' => DB::table('daily_challenges')->where('date', $data['date'])
                ->where('seeded', true)->value('welcome_text'),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, GameService $games, DeviceService $deviceService)
    {
        $data = $request->validate([
            'mode' => 'required|in:daily,practice',
            'hardMode' => 'nullable|boolean',
        ]);
        $date = $games->gameDate();
        $startedAt = now()->format('Y-m-d\TH:i:s.v\Z');
        if ($data['mode'] === 'daily') {
            $games->daily($date);

            $emojis = DB::table('daily_challenges')->where('date', $date)->value('perfect_score_emojis');
            $run = $this->startDailyRun($deviceService->getDeviceId($request), $date, (bool) ($data['hardMode'] ?? false), $startedAt);

            return ['id' => $date, 'date' => $date, 'logo' => $games->logoForDate($date), 'perfectScoreEmojis' => $emojis ? json_decode($emojis, true, flags: JSON_THROW_ON_ERROR) : null, 'startedAt' => $run['startedAt'] ?? $startedAt, 'submissionId' => $run['submissionId'] ?? null, 'hardMode' => $run['hardMode'] ?? null, 'answers' => $run['answers'] ?? []];
        }

        return ['id' => $games->practice(), 'date' => $date, 'logo' => $games->logoForDate($date), 'startedAt' => $startedAt];
    }

    /**
     * Records an in-progress daily run so abandoned runs are tracked. Returns null when the device has already
     * completed today's challenge or has no device ID. Starting again resumes the device's unfinished run for
     * today: it keeps the original start time, hard mode setting, and the picks saved so far.
     *
     * @return array{submissionId: string, hardMode: bool, answers: array<int, bool>, startedAt: string}|null
     */
    private function startDailyRun(?string $deviceId, string $date, bool $hardMode, string $startedAt): ?array
    {
        if ($deviceId === null) {
            return null;
        }

        return DB::transaction(function () use ($deviceId, $date, $hardMode, $startedAt) {
            $runs = DB::table('game_results')
                ->where('device_id', $deviceId)
                ->where('date', $date)
                ->lockForUpdate()
                ->get();

            if ($runs->contains(fn ($run) => $run->completed_at !== null)) {
                return null;
            }

            $now = now();
            $run = $runs->first();
            if ($run) {
                DB::table('game_results')->where('id', $run->id)->update([
                    'last_activity_at' => $now,
                    'updated_at' => $now,
                ]);

                return [
                    'submissionId' => $run->submission_id,
                    'hardMode' => (bool) $run->hard_mode,
                    'answers' => $run->answers ? json_decode($run->answers, true, flags: JSON_THROW_ON_ERROR) : [],
                    'startedAt' => Carbon::parse($run->started_at, 'UTC')->format('Y-m-d\TH:i:s.v\Z'),
                ];
            }

            $submissionId = (string) Str::uuid();
            DB::table('game_results')->insert([
                'submission_id' => $submissionId,
                'device_id' => $deviceId,
                'date' => $date,
                'hard_mode' => $hardMode,
                'started_at' => Carbon::parse($startedAt),
                'last_activity_at' => $now,
                'rounds_completed' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['submissionId' => $submissionId, 'hardMode' => $hardMode, 'answers' => [], 'startedAt' => $startedAt];
        }, 3);
    }

    public function preview(Request $request, GameService $games)
    {
        abort_unless(app()->environment('local'), 404);
        $data = $request->validate(['date' => 'required|date_format:Y-m-d']);
        $challenge = DB::table('daily_challenges')->where('date', $data['date'])->first();
        abort_unless($challenge, 404, 'No daily run exists for this date.');

        return [
            'id' => $games->storePracticeSnapshot(json_decode($challenge->cards, true, flags: JSON_THROW_ON_ERROR)),
            'date' => $data['date'],
            'logo' => $challenge->logo ?? 'standard',
        ];
    }

    public function round(string $id, int $round, GameService $games)
    {
        abort_unless($round >= 0 && $round < 10, 404);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $id)) {
            abort_unless($id === $games->gameDate(), 404);
            $cards = $games->daily($id);
        } else {
            $game = DB::table('practice_games')->where('id', $id)->first();
            abort_unless($game, 404);
            $cards = json_decode($game->cards, true, flags: JSON_THROW_ON_ERROR);
        }

        return ['cards' => array_slice($cards, $round * 2, 2)];
    }
}
