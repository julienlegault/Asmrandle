<?php

namespace App\Services;

use App\Exceptions\CardPrintingNotFound;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class CardPrintingService
{
    public function printings(string $slug): array
    {
        $card = DB::table('cards')->where('slug', $slug)->first(['scryfall_id']);
        abort_unless($card, 404);

        // Development and browser-test seeds use placeholder IDs that Scryfall cannot look up.
        if (! Str::isUuid($card->scryfall_id)) {
            return [];
        }

        $printings = Cache::remember('scryfall-printings:'.$card->scryfall_id, now()->addDay(), fn () => $this->fetchPrintings($card->scryfall_id));

        return $printings;
    }

    public function printing(string $slug, string $set, string $number): array
    {
        $card = DB::table('cards')->where('slug', $slug)->first(['scryfall_id']);
        abort_unless($card, 404);

        $response = Http::withHeaders(['User-Agent' => 'Asmrandle/1.0 (https://asmrandle.com)', 'Accept' => 'application/json'])
            ->timeout(30)->get('https://api.scryfall.com/cards/'.strtolower($set).'/'.rawurlencode($number));
        if ($response->status() === 404) {
            throw new CardPrintingNotFound('Printing not found.');
        }
        $response->throw();
        $print = $response->json();
        $image = $print['image_uris']['normal'] ?? $print['card_faces'][0]['image_uris']['normal'] ?? null;
        $art = $print['image_uris']['art_crop'] ?? $print['card_faces'][0]['image_uris']['art_crop'] ?? $image;
        if ((($print['oracle_id'] ?? null) !== $card->scryfall_id && ($print['id'] ?? null) !== $card->scryfall_id) || ! $image) {
            throw new CardPrintingNotFound('Printing not found for this card.');
        }

        return [
            'scryfall_id' => $print['id'], 'img' => $image, 'artImg' => $art,
        ];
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
}
