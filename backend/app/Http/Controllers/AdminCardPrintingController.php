<?php

namespace App\Http\Controllers;

use App\Exceptions\CardPrintingNotFound;
use App\Services\CardPrintingService;
use Illuminate\Http\JsonResponse;

class AdminCardPrintingController extends Controller
{
    public function index(string $slug, CardPrintingService $printings): JsonResponse
    {
        return response()->json(['printings' => $printings->printings($slug)]);
    }

    public function show(string $slug, string $set, string $number, CardPrintingService $printings): JsonResponse
    {
        try {
            $printing = $printings->printing($slug, $set, $number);
        } catch (CardPrintingNotFound $exception) {
            return response()->json(['message' => $exception->getMessage()], 404);
        }

        return response()->json(['printing' => $printing]);
    }
}
