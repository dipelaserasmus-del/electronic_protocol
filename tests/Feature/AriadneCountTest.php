<?php

namespace Tests\Feature;

use App\Support\Ariadne;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\DetachedYearsFixture;

/**
 * AR05: ΑΡΙΑΔΝΗ's /search/count asked from the server (Ariadne::counts): at most a second, no redirects, a checked
 * answer, only the years detached from ΘΗΣΕΑΣ; any failure gives null (no box) and no call for a minute.
 */
class AriadneCountTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    private const PARAMS = ['q' => 'άδεια', 'years' => '2018,2019'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->detach(2018);
        $this->detach(2019);
        $this->setting('ariadneUrl', 'http://archive.example.test');
        $this->setting('ariadneSearch', '1');
    }

    private static function answer(array $years, array $more = []): array
    {
        return $more + ['format' => 1, 'ready' => true, 'complete' => true, 'years' => $years];
    }

    public function test_a_good_answer_keeps_only_the_detached_years(): void
    {
        Http::fake(['archive.example.test/search/count*' => Http::response(self::answer(['2025' => 7, '2019' => 14, '2018' => 9, '2017' => 0, '2016' => 3]))]);
        // 2025: still in ΘΗΣΕΑΣ (a package written before detaching); 2016: a year ΘΗΣΕΑΣ never detached
        $this->assertSame([2018 => 9, 2019 => 14], Ariadne::counts(self::PARAMS));
        $this->assertSame([2019 => 14], Ariadne::counts(['year' => 2019] + self::PARAMS), 'only the year asked');
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'http://archive.example.test/search/count?')
            && $r['q'] === 'άδεια' && $r['years'] === '2018,2019' && $r->method() === 'GET');
    }

    public function test_an_answer_is_kept_for_five_minutes(): void
    {
        Http::fake(['*' => Http::response(self::answer(['2019' => 4]))]);
        Ariadne::counts(self::PARAMS);
        Ariadne::counts(self::PARAMS);
        Http::assertSentCount(1);
        Ariadne::counts(['q' => 'άλλο'] + self::PARAMS);
        Http::assertSentCount(2);
        $this->travel(6)->minutes();
        Ariadne::counts(self::PARAMS);
        Http::assertSentCount(3);
    }

    public function test_ariadne_down_gives_null_and_is_not_asked_again_for_a_minute(): void
    {
        Log::spy();
        Http::fake(['*' => Http::failedConnection()]);
        $this->assertNull(Ariadne::counts(self::PARAMS));
        $this->assertNull(Ariadne::counts(['q' => 'άλλο'] + self::PARAMS));
        Http::assertSentCount(1);
        $this->assertTrue(Cache::has(Ariadne::DOWN));
        Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context) => $message === 'ARIADNE count unavailable'
            && ! str_contains(json_encode($context, JSON_UNESCAPED_UNICODE), 'άδεια'));
        $this->travel(61)->seconds();
        Ariadne::counts(self::PARAMS);
        Http::assertSentCount(2);
    }

    public function test_every_wrong_answer_gives_null(): void
    {
        $wrong = [
            'status 500' => Http::response(self::answer(['2019' => 4]), 500),
            'a redirect' => Http::response('', 302, ['Location' => 'http://elsewhere.example.test/']),
            'status 404 (an older ΑΡΙΑΔΝΗ)' => Http::response('Not found', 404),
            'not JSON' => Http::response('<html>ΑΡΙΑΔΝΗ</html>', 200),
            'another format' => Http::response(self::answer(['2019' => 4], ['format' => 2])),
            'not ready' => Http::response(self::answer([], ['ready' => false])),
            'not complete' => Http::response(self::answer(['2019' => 4], ['complete' => false])),
            'a negative count' => Http::response(self::answer(['2019' => -1])),
            'a count not a number' => Http::response(self::answer(['2019' => '4'])),
            'a year of two digits' => Http::response(self::answer(['19' => 4])),
            'a list' => Http::response(self::answer([4, 5])),
            'no years' => Http::response(['format' => 1, 'ready' => true, 'complete' => true]),
            'too large' => Http::response(self::answer(['2019' => 4], ['padding' => str_repeat('x', 17000)])),
            'a declared length too large' => Http::response(self::answer(['2019' => 4]), 200, ['Content-Length' => '99999999']),
        ];
        foreach ($wrong as $what => $response) {
            Cache::flush();
            Http::fake(['*' => $response]);
            $this->assertNull(Ariadne::counts(self::PARAMS), $what);
            $this->assertTrue(Cache::has(Ariadne::DOWN), $what);
        }
    }

    /** PR review: an answer sent slowly stops at the time limit too (a streamed body's reads each have their own timeout) */
    public function test_an_answer_sent_slowly_stops_at_the_time_limit(): void
    {
        $slow = new class(\GuzzleHttp\Psr7\Utils::streamFor(json_encode(self::answer(['2019' => 4])))) implements \Psr\Http\Message\StreamInterface
        {
            use \GuzzleHttp\Psr7\StreamDecoratorTrait;

            public function read($length): string
            {
                usleep(50000);   // one byte every 50 ms

                return $this->stream->read(1);
            }
        };
        Http::fake(['*' => \GuzzleHttp\Promise\Create::promiseFor(new \GuzzleHttp\Psr7\Response(200, [], $slow))]);
        Log::spy();
        Ariadne::$timeLimit = 0.2;
        try {
            $start = microtime(true);
            $this->assertNull(Ariadne::counts(self::PARAMS));
            $this->assertLessThan(1.0, microtime(true) - $start, 'it stopped at the limit, not at the end of the answer');
        } finally {
            Ariadne::$timeLimit = 1.0;
        }
        $this->assertTrue(Cache::has(Ariadne::DOWN));
        Log::shouldHaveReceived('info')->with('ARIADNE count unavailable', ['reason' => 'too slow']);
    }

    public function test_the_servers_own_address_is_asked_and_the_button_opens_the_browsers(): void
    {
        config(['services.ariadne.internal_url' => 'http://host.docker.internal:8088/']);
        $options = null;
        Http::fake(function (Request $request, array $o) use (&$options) {
            $options = $o;

            return Http::response(self::answer(['2019' => 4]));
        });
        $this->assertSame([2019 => 4], Ariadne::counts(self::PARAMS));
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'http://host.docker.internal:8088/search/count?')
            && $r->hasHeader('User-Agent', 'thiseas-ariadne-count') && $r->hasHeader('Accept', 'application/json'));
        $this->assertSame([1, 0.5, false, true, 0.5], [$options['timeout'], $options['connect_timeout'], $options['allow_redirects'], $options['stream'], $options['read_timeout']]);
        $this->assertStringStartsWith('http://archive.example.test/search?', Ariadne::searchUrl(self::PARAMS));

        config(['services.ariadne.internal_url' => 'host.docker.internal:8088']);   // not an http(s) address: the setting's
        Cache::flush();
        Ariadne::counts(self::PARAMS);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'http://archive.example.test/search/count?'));
    }

    public function test_no_address_asks_nothing(): void
    {
        Http::fake();
        $this->setting('ariadneUrl', '');
        $this->assertNull(Ariadne::counts(self::PARAMS));
        Http::assertNothingSent();
        $this->assertFalse(Cache::has(Ariadne::DOWN));
    }
}
