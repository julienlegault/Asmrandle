<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SeededRunService
{
    public const LOGOS = ['standard' => 'Standard', 'pride' => 'Pride'];

    public function __construct(private GameService $games) {}

    public function normalizeInput(array $input): array
    {
        // The picker submits every slot, leaving blank IDs for default printings.
        $rawPrintings = $input['printings'] ?? null;
        if (is_array($rawPrintings)) {
            $input['printings'] = array_map(
                fn ($printing) => is_array($printing) && ($printing['scryfall_id'] ?? '') !== '' ? $printing : null,
                $rawPrintings
            );
        }

        return $input;
    }

    public function save(array $input, ?string $originalDate = null): void
    {
        $data = Validator::make($input, [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->games->gameDate()],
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
        ])->validate();
        if (array_keys($data['cards']) !== range(0, 19)) {
            throw ValidationException::withMessages(['cards' => 'Select exactly 20 cards in order.']);
        }
        // validated() can return keys out of order when a null entry precedes a custom one, so sort them first.
        $printings = $data['printings'] ?? [];
        ksort($printings);
        if ($printings !== [] && array_keys($printings) !== range(0, 19)) {
            throw ValidationException::withMessages(['printings' => 'Provide exactly 20 printings in card order.']);
        }

        DB::transaction(function () use ($data, $originalDate, $printings) {
            $original = null;
            if ($originalDate !== null) {
                $original = DB::table('daily_challenges')->where('date', $originalDate)->lockForUpdate()->first();
                abort_unless($original && $original->seeded, 404);
                if ($original->started_at !== null || $originalDate < $this->games->gameDate()) {
                    throw ValidationException::withMessages(['date' => 'This run has already started or its date has passed.']);
                }
            }

            $cardsBySlug = DB::table('cards')->whereIn('slug', $data['cards'])->where('legal', true)
                ->whereNotNull('inclusion')->where('potential_decks', '>', 0)->lockForUpdate()->get()->keyBy('slug');
            if ($cardsBySlug->count() !== 20) {
                throw ValidationException::withMessages(['cards' => 'One or more selected cards are no longer playable.']);
            }
            $snapshot = $this->games->snapshot(collect($data['cards'])->map(fn ($slug) => $cardsBySlug[$slug]), $printings);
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

    }

    public function delete(string $date): void
    {
        DB::transaction(function () use ($date) {
            $run = DB::table('daily_challenges')->where('date', $date)->lockForUpdate()->first();
            abort_unless($run && $run->seeded, 404);
            if ($run->started_at !== null || $date < $this->games->gameDate()) {
                throw ValidationException::withMessages(['date' => 'This run has already started or its date has passed.']);
            }
            DB::table('daily_challenges')->where('date', $date)->delete();
        }, attempts: 3);

    }
}
