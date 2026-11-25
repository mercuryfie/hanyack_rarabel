<?php

use App\Models\Member;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * Screen (HTML) parity, Laravel side: GETs every screen URL in screen_cases.json through the real
 * router + middleware as the fake user and writes out_screen_laravel.json.
 * Reads the shared dev MySQL, so it does NOT extend Tests\TestCase. GET screens only.
 */
final class LaravelScreenParityTest extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $env = Dotenv::parse(file_get_contents(base_path('.env')));
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => $env['DB_HOST'],
            'database.connections.mysql.username' => $env['DB_USERNAME'],
            'database.connections.mysql.password' => $env['DB_PASSWORD'],
            'database.connections.mysql.database' => $env['DB_DATABASE'],
        ]);
    }

    public function test_dump(): void
    {
        $cases = json_decode(file_get_contents(__DIR__ . '/screen_cases.json'), true);
        $out = [];
        foreach ($cases['requests'] as $i => $case) {
            $test = $this;
            if ($case['as'] !== null) {
                $member = (new Member())->forceFill($cases['users'][$case['as']]);
                $member->exists = true;
                $test = $this->actingAs($member);
            }
            $query = $case['get'] ? '?' . http_build_query($case['get']) : '';
            $response = $test->withSession(['_token' => 'parity-token'])
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) parity'])->get('/' . $case['url'] . $query);
            $status = $response->getStatusCode();

            if ($status >= 300 && $status < 400) {
                $out[$i] = ['__redirect' => parse_url($response->headers->get('Location'), PHP_URL_PATH)];
            } elseif ($status >= 400) {
                $out[$i] = ['__status' => $status >= 500 ? 500 : $status];
                if ($status >= 500) {
                    fwrite(STDERR, "case {$i} ({$case['url']}): Laravel 500 - " . ($response->exception?->getMessage() ?? '') . "\n");
                }
            } else {
                $out[$i] = ['html' => $response->getContent()];
            }
            $this->flushSession();
            app('auth')->forgetGuards();
        }

        file_put_contents(__DIR__ . '/out_screen_laravel.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->assertCount(count($cases['requests']), $out);
    }
}
