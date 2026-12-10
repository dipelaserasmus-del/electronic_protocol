<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/** Z31 (B07): each request's log lines carry its reference code, which the response names in X-Request-Id. */
class RequestIdTest extends FeatureTestCase
{
    public function test_every_response_names_its_request_and_its_log_lines_carry_the_same_code(): void
    {
        Route::get('/_z31-log', function () {
            Log::info('z31 line');

            return 'ok';
        })->middleware('web');
        Log::spy();

        $id = $this->get('/_z31-log')->assertOk()->headers->get('X-Request-Id');
        $this->assertMatchesRegularExpression('/^E-[A-Z0-9]{6}$/', $id);
        Log::shouldHaveReceived('shareContext')->with(['request_id' => $id]);

        $other = $this->get('/login')->assertOk()->headers->get('X-Request-Id');
        $this->assertNotSame($id, $other, 'one code per request');
    }
}
