<?php

namespace App\Http\Controllers;

use App\Services\SeededRunService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminSeededRunController extends Controller
{
    public function save(Request $request, SeededRunService $runs, ?string $originalDate = null): RedirectResponse
    {
        $input = $runs->normalizeInput($request->all());
        if (is_array($request->input('printings'))) {
            $request->merge(['printings' => $input['printings']]);
        }
        $runs->save($input, $originalDate);

        return redirect()->away(route('admin.seeded-runs', absolute: false))->with('status', 'Seeded run saved.');
    }

    public function delete(string $date, SeededRunService $runs): RedirectResponse
    {
        $runs->delete($date);

        return redirect()->away(route('admin.seeded-runs', absolute: false))->with('status', 'Seeded run deleted.');
    }
}
