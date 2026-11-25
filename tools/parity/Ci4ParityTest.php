<?php

use App\Libraries\Auth;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * Runs the ORIGINAL CI4 controller (cases.json "ci4_controller") for every case and writes
 * out_ci4.json. The only change to the original code: Check_Token(...) is replaced with
 * `true`, so no real member token is needed. Read-only cases only.
 */
final class Ci4ParityTest extends CIUnitTestCase
{
    public function test_dump(): void
    {
        $cases = json_decode(file_get_contents(__DIR__ . '/cases.json'), true);
        $name = $cases['ci4_controller'];
        $patched = "Parity{$name}";

        if (! class_exists("App\\Controllers\\{$patched}", false)) {
            $src = file_get_contents(APPPATH . "Controllers/{$name}.php");
            $src = str_replace('<?php', '', $src);
            $src = preg_replace('/\bclass\s+' . preg_quote($name, '/') . '\b/', "class {$patched}", $src);
            $src = preg_replace('/Check_Token\([^)]*\)/', 'true', $src);
            eval($src);
        }

        $out = [];
        foreach ($cases['requests'] as $i => $case) {
            $this->assertContains($case['ep'], $cases['read_only_endpoints'], 'parity cases must be read-only');

            $config = config(\Config\App::class);
            $request = new IncomingRequest($config, new SiteURI($config), null, new UserAgent());
            $post = $case['raw_post'] ?? ($case['params'] ? ['params' => $case['params']] : []);
            $request->setGlobal('post', $post);
            Services::injectMock('request', $request);

            session()->set(SESSION_KEY, (new Auth())->Make_Key($cases['users'][$case['as']]));

            $class = "App\\Controllers\\{$patched}";
            $controller = new $class();
            $controller->initController($request, Services::response(null, false), service('logger'));
            try {
                $response = $controller->{$case['method'] ?? $case['ep']}();
                // An action that returns nothing (CI4 sends an empty body) -> null, like json_decode('').
                $out[$i] = $response === null ? null : json_decode($response->getBody(), true);
            } catch (\Throwable $e) {
                // CI4 would answer 500 (ErrorException / DB error). Compared with Laravel's status.
                $out[$i] = ['__status' => 500];
                fwrite(STDERR, "case {$i} ({$case['ep']}): CI4 500 - " . $e->getMessage() . "\n");
            }
        }

        file_put_contents(__DIR__ . '/out_ci4.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->assertCount(count($cases['requests']), $out);
    }
}
