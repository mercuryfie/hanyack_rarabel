<?php

use App\Libraries\Auth;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * Screen (HTML) parity, CI4 side: runs the ORIGINAL screen controller method for every case in
 * screen_cases.json (GET query only, fake session user) and writes out_screen_ci4.json.
 * The body is what CodeIgniter::gatherOutput() would send: a returned string / Response body,
 * '' for null (an un-returned fn_Alert is replaced by the empty output, as in CI4).
 * Read-only: only GET screen actions may be listed.
 */
final class Ci4ScreenParityTest extends CIUnitTestCase
{
    public function test_dump(): void
    {
        $cases = json_decode(file_get_contents(__DIR__ . '/screen_cases.json'), true);
        $out = [];
        foreach ($cases['requests'] as $i => $case) {
            [$name, $method] = explode('::', $case['ci4']);

            $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) parity'; // fn_MobileCheck() reads it
            $config = config(\Config\App::class);
            $request = new IncomingRequest($config, new SiteURI($config), null, new UserAgent());
            $request->setMethod('GET');
            $request->setGlobal('get', $case['get'] ?? []);
            $request->setGlobal('post', []);
            Services::injectMock('request', $request);
            Services::injectMock('response', Services::response(null, false));

            if ($case['as'] === null) {
                session()->remove(SESSION_KEY);
            } else {
                session()->set(SESSION_KEY, (new Auth())->Make_Key($cases['users'][$case['as']]));
            }

            $class = "App\\Controllers\\{$name}";
            try {
                if (! method_exists($class, $method)) {
                    $out[$i] = ['__status' => 404];
                    continue;
                }
                $controller = new $class();
                $controller->initController($request, service('response'), service('logger'));
                ob_start();
                $returned = $controller->{$method}();
                $echoed = ob_get_clean();
                if ($returned instanceof RedirectResponse) {
                    $out[$i] = ['__redirect' => parse_url($returned->getHeaderLine('Location'), PHP_URL_PATH)];
                    continue;
                }
                if ($returned instanceof ResponseInterface) {
                    $returned = $returned->getBody();
                }
                $out[$i] = ['html' => $echoed . (is_string($returned) ? $returned : '')];
            } catch (\Throwable $e) {
                if (ob_get_level() > 1) {
                    ob_end_clean();
                }
                $out[$i] = ['__status' => 500];
                fwrite(STDERR, "case {$i} ({$case['url']}): CI4 500 - " . $e->getMessage() . "\n");
            }
        }

        file_put_contents(__DIR__ . '/out_screen_ci4.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->assertCount(count($cases['requests']), $out);
    }
}
