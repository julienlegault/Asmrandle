<?php

namespace App\Http\Controllers;

use App\Services\GameService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    public function store(Request $request, GameService $games)
    {
        $data = $request->validate(['mode' => 'required|in:daily,practice']);
        $date = $games->gameDate();
        $startedAt = now()->format('Y-m-d\TH:i:s.v\Z');
        if ($data['mode'] === 'daily') {
            $games->daily($date);

            $emojis = DB::table('daily_challenges')->where('date', $date)->value('perfect_score_emojis');

            return ['id' => $date, 'date' => $date, 'logo' => $games->logoForDate($date), 'perfectScoreEmojis' => $emojis ? json_decode($emojis, true, flags: JSON_THROW_ON_ERROR) : null, 'startedAt' => $startedAt];
        }

        return ['id' => $games->practice(), 'date' => $date, 'logo' => $games->logoForDate($date), 'startedAt' => $startedAt];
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
