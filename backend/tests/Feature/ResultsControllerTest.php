<?php

namespace Tests\Feature;

use App\Http\Controllers\ResultsController;
use App\Http\Requests\StoreResultRequest;
use App\Services\DeviceService;
use App\Services\GameService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ResultsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_submissions_can_be_recorded_and_retried_without_routing(): void
    {
        Carbon::setTestNow('2026-03-15 12:00:00 UTC');
        try {
            DB::table('daily_challenges')->insert([
                'date' => '2026-03-15',
                'cards' => '[]',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $data = [
                'mode' => 'daily',
                'date' => '2026-03-15',
                'hardMode' => false,
                'answers' => array_fill(0, 10, true),
                'submissionId' => (string) Str::uuid(),
                'startedAt' => '2026-03-15T11:59:30.000Z',
            ];
            $controller = new ResultsController;
            $submit = function (array $input) use ($controller) {
                $request = StoreResultRequest::create('/api/results', 'POST', $input);
                $request->setValidator(Validator::make($input, $request->rules()));

                return $controller->store($request, app(GameService::class), app(DeviceService::class));
            };

            $this->assertSame(['firstTen' => true], $submit($data));
            $this->assertSame(['firstTen' => true], $submit($data));
            $other = array_replace($data, ['submissionId' => (string) Str::uuid()]);
            $this->assertSame(['firstTen' => false], $submit($other));

            $data['answers'][0] = false;
            try {
                $submit($data);
                $this->fail('Reusing a submission ID for a different result must fail.');
            } catch (HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
            }
            $this->assertSame(2, DB::table('game_results')->count());
            $this->assertSame(2, DB::table('game_results')->where('score', 10)->count());
        } finally {
            Carbon::setTestNow();
        }
    }
}
