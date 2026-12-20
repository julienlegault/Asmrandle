<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreResultRequest;
use App\Services\DeviceService;
use App\Services\GameService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ResultsController extends Controller
{
    public function community(GameService $games)
    {
        $results = DB::table('game_results')->where('date', $games->gameDate())->whereNotNull('completed_at')->get();
        $counts = array_fill(0, 11, 0);
        $hardCounts = array_fill(0, 11, 0);
        $questions = [array_fill(0, 10, 0), array_fill(0, 10, 0)];
        foreach ($results as $result) {
            if ($result->hard_mode) {
                $hardCounts[$result->score]++;
            } else {
                $counts[$result->score]++;
            }
            foreach (json_decode($result->answers, true, flags: JSON_THROW_ON_ERROR) as $index => $correct) {
                $questions[(int) $result->hard_mode][$index] += (int) $correct;
            }
        }

        return ['counts' => $counts, 'hardModeCounts' => $hardCounts, 'questions' => $questions];
    }

    public function store(StoreResultRequest $request, GameService $games, DeviceService $deviceService)
    {
        $data = $request->validated();
        if ($data['mode'] === 'practice') {
            DB::table('practice_plays')->insert([
                'created_at' => now(),
                'duration_ms' => $data['durationMs'] ?? null,
            ]);

            return ['firstTen' => false];
        }
        abort_unless($data['date'] === $games->gameDate(), 409, 'The daily challenge has changed.');

        $deviceId = $deviceService->getDeviceId($request);

        return DB::transaction(function () use ($data, $deviceId) {
            $challenge = DB::table('daily_challenges')->where('date', $data['date'])->lockForUpdate()->first();
            abort_unless($challenge, 409, 'The daily challenge has not been started.');

            $existing = DB::table('game_results')
                ->where('submission_id', $data['submissionId'])
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->completed_at !== null) {
                abort_unless(
                    $existing->date === $data['date']
                    && (bool) $existing->hard_mode === (bool) $data['hardMode']
                    && json_decode($existing->answers, true, flags: JSON_THROW_ON_ERROR) === array_map(boolval(...), $data['answers']),
                    409,
                    'This submission ID belongs to a different result.'
                );

                return ['firstTen' => (bool) $existing->first_ten];
            }

            if ($existing) {
                // An in-progress run started by the play button is being completed.
                abort_unless(
                    $existing->date === $data['date'] && $existing->device_id === $deviceId,
                    409,
                    'This submission ID belongs to a different result.'
                );
            }

            $score = count(array_filter($data['answers']));

            // Lock game_results to prevent race condition on first 10 check
            $perfectExists = DB::table('game_results')
                ->where('date', $data['date'])
                ->whereNotNull('completed_at')
                ->where('score', 10)
                ->lockForUpdate()
                ->exists();

            $firstTen = $score === 10 && ! $perfectExists;

            $values = [
                'hard_mode' => $data['hardMode'],
                'score' => $score,
                'first_ten' => $firstTen,
                'answers' => json_encode($data['answers'], JSON_THROW_ON_ERROR),
                'duration_ms' => $data['durationMs'] ?? null,
                'started_at' => Carbon::parse($data['startedAt']),
                'completed_at' => now(),
                'last_activity_at' => now(),
                'rounds_completed' => 10,
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('game_results')->where('id', $existing->id)->update($values);
            } else {
                DB::table('game_results')->insert($values + [
                    'submission_id' => $data['submissionId'],
                    'device_id' => $deviceId,
                    'date' => $data['date'],
                    'created_at' => now(),
                ]);
            }

            return ['firstTen' => $firstTen];
        }, 3);
    }

    public function markCopied(string $submissionId)
    {
        $result = DB::table('game_results')
            ->where('submission_id', $submissionId)
            ->whereNotNull('completed_at')
            ->first();

        abort_unless($result, 404);

        DB::table('game_results')
            ->where('submission_id', $submissionId)
            ->update(['score_copied' => true]);

        return ['success' => true];
    }

    public function progress(Request $request, string $submissionId, DeviceService $deviceService)
    {
        $deviceId = $deviceService->getDeviceId($request);
        abort_unless($deviceId, 404, 'No device ID provided.');
        $data = $request->validate([
            'answers' => 'required|array|min:1|max:9',
            'answers.*' => 'required|boolean',
        ]);
        $answers = array_values(array_map(boolval(...), $data['answers']));
        $completedRounds = count($answers);

        $updated = DB::table('game_results')
            ->where('submission_id', $submissionId)
            ->where('device_id', $deviceId)
            ->whereNull('completed_at')
            ->where('rounds_completed', '<', $completedRounds)
            ->update([
                'answers' => json_encode($answers, JSON_THROW_ON_ERROR),
                'rounds_completed' => $completedRounds,
                'last_activity_at' => now(),
                'updated_at' => now(),
            ]);

        return ['success' => $updated > 0];
    }

    public function history(Request $request, GameService $games, DeviceService $deviceService)
    {
        $deviceId = $deviceService->getDeviceId($request);
        abort_unless($deviceId, 404, 'No device ID provided.');

        $endDate = $games->gameDate();
        $startDate = Carbon::parse($endDate, 'UTC')->subDays(29)->toDateString();
        $results = DB::table('game_results')
            ->where('device_id', $deviceId)
            ->whereNotNull('completed_at')
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['date', 'score', 'hard_mode', 'first_ten', 'duration_ms'])
            ->map(fn ($result) => [
                'date' => $result->date,
                'score' => (int) $result->score,
                'hardMode' => (bool) $result->hard_mode,
                'firstTen' => (bool) $result->first_ten,
                'speedy' => $result->duration_ms === null ? null : $result->duration_ms < 60000,
            ]);

        return response()->json(['startDate' => $startDate, 'endDate' => $endDate, 'results' => $results])
            ->header('Cache-Control', 'no-store');
    }

    public function today(Request $request, GameService $games, DeviceService $deviceService)
    {
        $deviceId = $deviceService->getDeviceId($request);
        abort_unless($deviceId, 404, 'No device ID provided.');

        $result = DB::table('game_results')
            ->where('date', $games->gameDate())
            ->where('device_id', $deviceId)
            ->whereNotNull('completed_at')
            ->first();

        abort_unless($result, 404, 'No result found for today on this device.');

        $cards = DB::table('daily_challenges')->where('date', $result->date)->value('cards');
        abort_if($cards === null, 500, 'The completed daily challenge is unavailable.');

        $elapsedSeconds = $this->elapsedSeconds($result);

        return [
            'score' => (int) $result->score,
            'hardMode' => (bool) $result->hard_mode,
            'firstTen' => (bool) $result->first_ten,
            'scoreCopied' => (bool) $result->score_copied,
            'answers' => json_decode($result->answers, true),
            'submissionId' => $result->submission_id,
            'date' => $result->date,
            'elapsedSeconds' => $elapsedSeconds,
            'cards' => json_decode($cards, true, flags: JSON_THROW_ON_ERROR),
        ];
    }

    public function lookup(Request $request)
    {
        $data = $request->validate([
            'submissionId' => 'required|uuid',
        ]);

        $result = DB::table('game_results')
            ->where('submission_id', $data['submissionId'])
            ->whereNotNull('completed_at')
            ->first();

        abort_unless($result, 404, 'Result not found.');

        return [
            'score' => (int) $result->score,
            'hardMode' => (bool) $result->hard_mode,
            'firstTen' => (bool) $result->first_ten,
            'scoreCopied' => (bool) $result->score_copied,
            'answers' => json_decode($result->answers, true),
            'date' => $result->date,
            'elapsedSeconds' => $this->elapsedSeconds($result),
        ];
    }

    private function elapsedSeconds(object $result): ?float
    {
        if (! $result->started_at || ! $result->completed_at) {
            return null;
        }

        $start = Carbon::parse($result->started_at);
        $end = Carbon::parse($result->completed_at);

        return round(abs($end->diffInMilliseconds($start)) / 1000, 1);
    }
}
