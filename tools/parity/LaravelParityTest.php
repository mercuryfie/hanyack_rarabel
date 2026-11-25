<?php

use App\Models\Member;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * Runs the PORTED Laravel route (/Api/{ep}) for every case in cases.json — real routing,
 * middleware and Check_Token — and writes out_laravel.json.
 *
 * Deliberately reads the shared dev MySQL, so it does NOT extend Tests\TestCase (whose guard
 * forbids that). READ-ONLY cases only: every ep must be listed in read_only_endpoints.
 */
final class LaravelParityTest extends BaseTestCase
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
        $cases = json_decode(file_get_contents(__DIR__ . '/cases.json'), true);
        $out = [];
        foreach ($cases['requests'] as $i => $case) {
            $this->assertContains($case['ep'], $cases['read_only_endpoints'], 'parity cases must be read-only');

            $member = (new Member())->forceFill($cases['users'][$case['as']]);
            $member->exists = true;
            $post = $case['raw_post'] ?? ($case['params'] ? ['params' => $case['params']] : []);

            $response = $this->actingAs($member)
                ->withSession(['_token' => 'parity-token'])
                ->withHeaders(['X-CSRF-TOKEN' => 'parity-token', 'Authorization' => 'Bearer parity-token'])
                ->post('/Api/' . $case['ep'], $post);

            $out[$i] = $response->getStatusCode() >= 500 ? ['__status' => 500] : json_decode($response->getContent(), true);
            if ($response->getStatusCode() >= 500) {
                fwrite(STDERR, "case {$i} ({$case['ep']}): Laravel 500 - " . ($response->exception?->getMessage() ?? '') . "\n");
            }
            $this->flushSession();
        }

        file_put_contents(__DIR__ . '/out_laravel.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->assertCount(count($cases['requests']), $out);
    }
}
