<?php

namespace App\Http\Controllers;

use App\Services\GameService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AdminController extends Controller
{
    private const LOGOS = ['standard' => 'Standard', 'pride' => 'Pride'];

    private const COMPLETED_GAMES_OFFSET = 17966;

    public function loginForm(): Response
    {
        return response()->view('admin.login')->header('Cache-Control', 'no-store, private');
    }

    public function login(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string|max:64',
            'password' => 'required|string|max:72',
        ]);
        if ($validator->fails()) {
            return redirect()->away(route('admin.login', absolute: false))
                ->withErrors($validator)->onlyInput('username');
        }

        $credentials = $validator->validated();
        $admin = DB::table('admin_accounts')->where('username', $credentials['username'])->first();

        if (strlen($credentials['password']) > 72 || ! $admin || ! Hash::check($credentials['password'], $admin->password)) {
            return redirect()->away(route('admin.login', absolute: false))
                ->withErrors(['username' => 'Invalid username or password.'])->onlyInput('username');
        }

        $request->session()->regenerate();
        $request->session()->put('admin', ['id' => $admin->id, 'password_hash' => $admin->password]);

        return redirect()->away(route('admin.dashboard', absolute: false));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away(route('admin.login', absolute: false));
    }

    public function dashboard(Request $request, GameService $games): Response
    {
        $gameDate = $games->gameDate();

        // Allow viewing historical dates via query parameter
        $viewDate = $request->query('date');
        if ($viewDate) {
            try {
                $viewDate = Carbon::createFromFormat('Y-m-d', $viewDate, 'UTC')->toDateString();
                // Ensure viewing historical dates only (not future dates)
                if ($viewDate > $gameDate) {
                    $viewDate = null;
                }
            } catch (\Exception) {
                $viewDate = null;
            }
        }
        $date = $viewDate ?? $gameDate;

        $start = Carbon::parse($date, 'UTC')->addHours(6);
        $end = $start->copy()->addDay();
        $results = DB::table('game_results')->where('date', $date)->get();

        $practiceToday = DB::table('practice_plays')->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)->count();

        $totalGames = DB::table('game_results')->count() + DB::table('practice_plays')->count() + self::COMPLETED_GAMES_OFFSET;
        $totalScoresShared = DB::table('game_results')->where('score_copied', true)->count();
        $allTimeDurations = $this->getDurationStats(DB::table('game_results'), DB::table('practice_plays'));
        $dailyDurations = $this->getDurationStats(
            DB::table('game_results')->where('date', $date),
            DB::table('practice_plays')->where('created_at', '>=', $start)->where('created_at', '<', $end),
        );
        $challenge = DB::table('daily_challenges')->where('date', $date)->first();
        $cards = $challenge ? json_decode($challenge->cards, true, flags: JSON_THROW_ON_ERROR) : [];
        $counts = [array_fill(0, 11, 0), array_fill(0, 11, 0)];
        $correct = [array_fill(0, 10, 0), array_fill(0, 10, 0)];
        $modeTotals = [0, 0];
        $runsOrder = $request->query('runs_order') === 'asc' ? 'asc' : 'desc';
        $seededRuns = DB::table('daily_challenges')->where('seeded', true)
            ->orderBy('date', $runsOrder)->paginate(10, ['*'], 'runs_page')
            ->withPath(route('admin.dashboard', absolute: false))->withQueryString()->fragment('manage-runs');
        $source = null;
        $editing = false;
        if ($request->filled('edit') || $request->filled('copy')) {
            $editing = $request->filled('edit');
            $source = DB::table('daily_challenges')->where('seeded', true)
                ->where('date', $request->query($editing ? 'edit' : 'copy'))->first();
            abort_unless($source, 404);
            if ($editing && ($source->started_at !== null || $source->date < $gameDate)) {
                abort(409, 'This run has already started or its date has passed.');
            }
        }
        $sourceCards = $source ? json_decode($source->cards, true, flags: JSON_THROW_ON_ERROR) : [];
        $sourceEmojis = $source && $source->perfect_score_emojis
            ? json_decode($source->perfect_score_emojis, true, flags: JSON_THROW_ON_ERROR) : '';
        $eligibleCards = DB::table('cards')->where('legal', true)->whereNotNull('inclusion')
            ->where('potential_decks', '>', 0)->orderBy('name')
            ->get(['slug', 'name', 'image_url', 'inclusion', 'potential_decks']);
        $logos = self::LOGOS;

        $allCardsMap = DB::table('cards')->get()->keyBy('slug');

        foreach ($results as $result) {
            $mode = (int) $result->hard_mode;
            $modeTotals[$mode]++;
            $counts[$mode][$result->score]++;
            foreach (json_decode($result->answers, true, flags: JSON_THROW_ON_ERROR) as $index => $answer) {
                $correct[$mode][$index] += (int) $answer;
            }
        }

        // Calculate statistics for the top section
        $scoresShared = $results->where('score_copied', true)->count();
        $firstTenCopied = $results->where('first_ten', true)->where('score_copied', true)->isNotEmpty();

        $perfectScoreStats = $this->getPerfectScoreStats($gameDate);
        $dailyPlaysPerDay = $this->getDailyPlaysPerDayAverage($gameDate);
        $allTimeAverageScore = $this->getAllTimeAverageScore();

        return response()->view('admin.dashboard', compact(
            'date', 'gameDate', 'totalGames', 'practiceToday', 'results', 'cards', 'counts', 'correct', 'modeTotals',
            'seededRuns', 'runsOrder', 'source', 'sourceCards', 'sourceEmojis', 'editing', 'eligibleCards', 'logos',
            'firstTenCopied', 'scoresShared', 'totalScoresShared', 'allTimeDurations', 'dailyDurations',
            'perfectScoreStats', 'dailyPlaysPerDay', 'allTimeAverageScore', 'allCardsMap',
        ));
    }

    public function cardPrintings(string $slug): JsonResponse
    {
        $card = DB::table('cards')->where('slug', $slug)->first(['scryfall_id']);
        abort_unless($card, 404);

        // Development and browser-test seeds use placeholder IDs that Scryfall cannot look up.
        if (! Str::isUuid($card->scryfall_id)) {
            return response()->json(['printings' => []]);
        }

        $printings = Cache::remember('scryfall-printings:'.$card->scryfall_id, now()->addDay(), fn () => $this->fetchPrintings($card->scryfall_id));

        return response()->json(['printings' => $printings]);
    }

    public function cardPrinting(string $slug, string $set, string $number): JsonResponse
    {
        $card = DB::table('cards')->where('slug', $slug)->first(['scryfall_id']);
        abort_unless($card, 404);

        $response = Http::withHeaders(['User-Agent' => 'Asmrandle/1.0 (https://asmrandle.com)', 'Accept' => 'application/json'])
            ->timeout(30)->get('https://api.scryfall.com/cards/'.strtolower($set).'/'.rawurlencode($number));
        if ($response->status() === 404) {
            return response()->json(['message' => 'Printing not found.'], 404);
        }
        $response->throw();
        $print = $response->json();
        $image = $print['image_uris']['normal'] ?? $print['card_faces'][0]['image_uris']['normal'] ?? null;
        $art = $print['image_uris']['art_crop'] ?? $print['card_faces'][0]['image_uris']['art_crop'] ?? $image;
        if ((($print['oracle_id'] ?? null) !== $card->scryfall_id && ($print['id'] ?? null) !== $card->scryfall_id) || ! $image) {
            return response()->json(['message' => 'Printing not found for this card.'], 404);
        }

        return response()->json(['printing' => [
            'scryfall_id' => $print['id'], 'img' => $image, 'artImg' => $art,
        ]]);
    }

    private function fetchPrintings(string $oracleId): array
    {
        $headers = ['User-Agent' => 'Asmrandle/1.0 (https://asmrandle.com)', 'Accept' => 'application/json'];
        $url = 'https://api.scryfall.com/cards/search';
        $query = ['q' => "oracle_id:{$oracleId}", 'unique' => 'prints', 'order' => 'released'];
        $printings = [];
        for ($page = 0; $page < 10; $page++) {
            $response = Http::withHeaders($headers)->timeout(30)->get($url, $query);
            if ($response->status() === 404) {
                break;
            }
            $response->throw();
            foreach ($response->json('data') ?? [] as $print) {
                $image = $print['image_uris']['normal'] ?? $print['card_faces'][0]['image_uris']['normal'] ?? null;
                $art = $print['image_uris']['art_crop'] ?? $print['card_faces'][0]['image_uris']['art_crop'] ?? $image;
                if (! $image) {
                    continue;
                }
                $printings[] = [
                    'scryfall_id' => $print['id'],
                    'set_name' => $print['set_name'],
                    'collector_number' => $print['collector_number'],
                    'img' => $image,
                    'artImg' => $art,
                ];
            }
            if (! $response->json('has_more')) {
                break;
            }
            $url = $response->json('next_page');
            $query = [];
        }

        return $printings;
    }

    public function saveSeededRun(Request $request, GameService $games, ?string $originalDate = null): RedirectResponse
    {
        // The picker submits every slot, leaving blank IDs for default printings.
        $rawPrintings = $request->input('printings');
        if (is_array($rawPrintings)) {
            $request->merge(['printings' => array_map(
                fn ($printing) => is_array($printing) && ($printing['scryfall_id'] ?? '') !== '' ? $printing : null,
                $rawPrintings
            )]);
        }
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$games->gameDate()],
            'cards' => ['required', 'array', 'size:20'],
            'cards.*' => ['required', 'string', 'distinct', Rule::exists('cards', 'slug')->where(
                fn ($query) => $query->where('legal', true)->whereNotNull('inclusion')->where('potential_decks', '>', 0)
            )],
            'printings' => ['nullable', 'array', 'size:20'],
            'printings.*' => ['nullable', function ($attribute, $value, $fail) {
                if ($value === null) {
                    return;
                }
                $printing = validator($value, [
                    'scryfall_id' => ['required', 'uuid'],
                    'img' => ['required', 'url:https', 'starts_with:https://cards.scryfall.io/'],
                    'artImg' => ['required', 'url:https', 'starts_with:https://cards.scryfall.io/'],
                ]);
                if ($printing->fails()) {
                    $fail('Each custom printing needs a Scryfall ID and image URLs from cards.scryfall.io.');
                }
            }],
            'logo' => ['nullable', Rule::in(array_keys(self::LOGOS))],
            'welcome_text' => ['nullable', 'string', 'max:40'],
            'perfect_score_emojis' => ['nullable', 'string', 'max:512', function ($attribute, $value, $fail) {
                $base = '(?![\p{Regional_Indicator}\x{1F3FB}-\x{1F3FF}])[\p{Extended_Pictographic}\p{Emoji_Presentation}]\x{FE0F}?[\x{1F3FB}-\x{1F3FF}]?';
                $emoji = '(?:\p{Regional_Indicator}{2}|[0-9#*]\x{FE0F}?\x{20E3}|'.$base.'(?:\x{200D}'.$base.')*(?:[\x{E0020}-\x{E007E}]+\x{E007F})?)';
                if (! preg_match('/^(?:'.$emoji.'){10}$/u', $value)) {
                    $fail('Enter exactly 10 emojis without spaces, or leave this blank.');
                }
            }],
        ]);
        if (array_keys($data['cards']) !== range(0, 19)) {
            throw ValidationException::withMessages(['cards' => 'Select exactly 20 cards in order.']);
        }
        // validated() can return keys out of order when a null entry precedes a custom one, so sort them first.
        $printings = $data['printings'] ?? [];
        ksort($printings);
        if ($printings !== [] && array_keys($printings) !== range(0, 19)) {
            throw ValidationException::withMessages(['printings' => 'Provide exactly 20 printings in card order.']);
        }

        DB::transaction(function () use ($data, $originalDate, $games, $printings) {
            $original = null;
            if ($originalDate !== null) {
                $original = DB::table('daily_challenges')->where('date', $originalDate)->lockForUpdate()->first();
                abort_unless($original && $original->seeded, 404);
                if ($original->started_at !== null || $originalDate < $games->gameDate()) {
                    throw ValidationException::withMessages(['date' => 'This run has already started or its date has passed.']);
                }
            }

            $cardsBySlug = DB::table('cards')->whereIn('slug', $data['cards'])->where('legal', true)
                ->whereNotNull('inclusion')->where('potential_decks', '>', 0)->lockForUpdate()->get()->keyBy('slug');
            if ($cardsBySlug->count() !== 20) {
                throw ValidationException::withMessages(['cards' => 'One or more selected cards are no longer playable.']);
            }
            $snapshot = $games->snapshot(collect($data['cards'])->map(fn ($slug) => $cardsBySlug[$slug]), $printings);
            $values = [
                'cards' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'logo' => $data['logo'] ?? null,
                'welcome_text' => $data['welcome_text'] ?? null,
                'perfect_score_emojis' => isset($data['perfect_score_emojis']) ? json_encode($data['perfect_score_emojis'], JSON_THROW_ON_ERROR) : null,
                'updated_at' => now(),
            ];
            if ($original && $originalDate === $data['date']) {
                DB::table('daily_challenges')->where('date', $originalDate)->update($values);
            } else {
                $inserted = DB::table('daily_challenges')->insertOrIgnore($values + [
                    'date' => $data['date'], 'seeded' => true, 'created_at' => now(),
                ]);
                if (! $inserted) {
                    throw ValidationException::withMessages(['date' => 'A daily run already exists for this date.']);
                }
                if ($original) {
                    DB::table('daily_challenges')->where('date', $originalDate)->delete();
                }
            }
        }, attempts: 3);

        return redirect()->away(route('admin.dashboard', absolute: false))->with('status', 'Seeded run saved.');
    }

    public function deleteSeededRun(string $date, GameService $games): RedirectResponse
    {
        DB::transaction(function () use ($date, $games) {
            $run = DB::table('daily_challenges')->where('date', $date)->lockForUpdate()->first();
            abort_unless($run && $run->seeded, 404);
            if ($run->started_at !== null || $date < $games->gameDate()) {
                throw ValidationException::withMessages(['date' => 'This run has already started or its date has passed.']);
            }
            DB::table('daily_challenges')->where('date', $date)->delete();
        }, attempts: 3);

        return redirect()->away(route('admin.dashboard', absolute: false))->with('status', 'Seeded run deleted.');
    }

    private function getDurationStats(Builder ...$queries): array
    {
        $count = 0;
        $total = 0;
        $fastest = null;
        $speedy = 0;

        foreach ($queries as $query) {
            $stats = $query->whereNotNull('duration_ms')
                ->selectRaw('COUNT(*) as run_count, SUM(duration_ms) as total_duration, MIN(duration_ms) as fastest_duration')
                ->selectRaw('SUM(CASE WHEN duration_ms < 60000 THEN 1 ELSE 0 END) as speedy_count')
                ->first();
            $count += (int) $stats->run_count;
            $total += (int) $stats->total_duration;
            $speedy += (int) $stats->speedy_count;
            if ($stats->fastest_duration !== null) {
                $duration = (int) $stats->fastest_duration;
                $fastest = $fastest === null ? $duration : min($fastest, $duration);
            }
        }

        return [
            'speedy' => $speedy,
            'fastest' => $fastest,
            'average' => $count ? $total / $count : null,
        ];
    }

    private function getPerfectScoreStats(string $date): array
    {
        $stats = DB::table('game_results')
            ->where('date', '<', $date)
            ->selectRaw('COUNT(DISTINCT date) as total_days')
            ->selectRaw('COUNT(DISTINCT CASE WHEN score = 10 THEN date END) as days_with_perfects')
            ->first();

        $totalDays = (int) $stats->total_days;

        if ($totalDays === 0) {
            return ['noPerfects' => 0, 'totalDays' => 0, 'percentage' => 0];
        }

        $daysWithPerfects = (int) $stats->days_with_perfects;
        $daysWithNoPerfects = $totalDays - $daysWithPerfects;
        $percentage = ($daysWithNoPerfects / $totalDays) * 100;

        return [
            'noPerfects' => $daysWithNoPerfects,
            'totalDays' => $totalDays,
            'percentage' => $percentage,
        ];
    }

    private function getDailyPlaysPerDayAverage(string $date): float
    {
        $stats = DB::table('game_results')
            ->where('date', '<', $date)
            ->selectRaw('COUNT(*) as total_plays')
            ->selectRaw('COUNT(DISTINCT date) as total_days')
            ->first();

        $totalDays = (int) $stats->total_days;
        $totalPlays = (int) $stats->total_plays;

        if ($totalDays === 0) {
            return 0;
        }

        return $totalPlays / $totalDays;
    }

    private function getAllTimeAverageScore(): float
    {
        $result = DB::table('game_results')->selectRaw('AVG(score) as average')->first();

        return $result->average ?? 0;
    }

    public function getStatHistory(Request $request): JsonResponse
    {
        $metric = $request->query('metric');
        $days = (int) $request->query('days', 30);

        $validMetrics = ['games', 'shares', 'speedy', 'fastest', 'avgDuration', 'perfects', 'dailyPlays', 'avgScore'];
        if (! in_array($metric, $validMetrics, true) || $days < 1 || $days > 365) {
            return response()->json(['error' => 'Invalid parameters'], 400);
        }

        $endDate = Carbon::parse(app(GameService::class)->gameDate(), 'UTC');
        $data = [];

        for ($offset = $days - 1; $offset >= 0; $offset--) {
            $date = $endDate->copy()->subDays($offset)->toDateString();
            $start = Carbon::parse($date, 'UTC')->addHours(6);
            $end = $start->copy()->addDay();
            $results = fn () => DB::table('game_results')->where('date', $date);
            $practice = fn () => DB::table('practice_plays')->where('created_at', '>=', $start)->where('created_at', '<', $end);

            $durations = fn () => $this->getDurationStats($results(), $practice());
            $durationTotals = in_array($metric, ['speedy', 'fastest', 'avgDuration'], true) ? $durations() : null;

            $value = match ($metric) {
                'games' => $results()->count() + $practice()->count(),
                'dailyPlays' => $results()->count(),
                'shares' => $results()->where('score_copied', true)->count(),
                'perfects' => $results()->where('score', 10)->count(),
                'speedy' => $durationTotals['speedy'],
                'fastest' => $durationTotals['fastest'],
                'avgDuration' => $durationTotals['average'],
                'avgScore' => ($avg = $results()->avg('score')) === null ? null : (float) $avg,
            };

            $point = ['date' => $date, 'value' => $value];
            if ($metric === 'shares') {
                $point['firstTenCopied'] = $results()->where('first_ten', true)->where('score_copied', true)->exists();
            }
            $data[] = $point;
        }

        return response()->json(['data' => $data]);
    }
}
