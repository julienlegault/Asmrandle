<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreResultRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'mode' => 'required|in:daily,practice',
            'date' => 'required|date_format:Y-m-d',
            'hardMode' => 'required|boolean',
            'answers' => 'required|array|size:10',
            'answers.*' => 'required|boolean',
            'submissionId' => 'required|uuid',
            'durationMs' => 'nullable|integer|min:0|max:2147483647',
            'startedAt' => 'required|date_format:Y-m-d\TH:i:s.v\Z',
        ];
    }
}
