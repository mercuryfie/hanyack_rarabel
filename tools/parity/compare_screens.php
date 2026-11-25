<?php
/**
 * Compares out_screen_ci4.json and out_screen_laravel.json (rendered HTML) case by case.
 * Normalised before comparing (differences that are not the port's):
 *   - Laravel-only CSRF lines (<meta name="csrf-token">, /assets/laravel/csrf.js)
 *   - cache busters ?rnd=<random>, the #token hidden value (session token)
 *   - scheme+host of absolute URLs (CI4 baseURL vs APP_URL)
 *   - whitespace (collapsed; none between tags)
 * Usage: php tools/parity/compare_screens.php [--dump]   (--dump writes the normalised HTML of DIFF cases)
 */
$dir = __DIR__;
$cases = json_decode(file_get_contents("{$dir}/screen_cases.json"), true);
$ci = json_decode(file_get_contents("{$dir}/out_screen_ci4.json"), true);
$lv = json_decode(file_get_contents("{$dir}/out_screen_laravel.json"), true);
$dump = in_array('--dump', $argv, true);

function normalize(string $html): string
{
    $lines = array_filter(preg_split('/\R/', $html), fn ($l) => ! preg_match('/csrf-token|\/assets\/laravel\/csrf\.js/', $l));
    $html = implode("\n", $lines);
    $html = preg_replace('/<!-- DEBUG-VIEW (START|ENDED) [^>]*-->/', '', $html); // CI4 toolbar (testing env)
    $html = preg_replace('/rnd=[^"\'&>\s]*/', 'rnd=X', $html);
    $html = preg_replace('/(id="token"[^>]*value=")[^"]*"/', '$1X"', $html);
    $html = preg_replace('#https?://[^/"\'\s]+#', '', $html);
    $html = preg_replace('/\s+/', ' ', $html);
    $html = preg_replace('/>\s+</', '><', $html);
    return trim($html);
}

function firstDiff(string $a, string $b): string
{
    $n = min(strlen($a), strlen($b));
    $i = 0;
    while ($i < $n && $a[$i] === $b[$i]) {
        $i++;
    }
    $from = max(0, $i - 60);
    return "@{$i}\n           CI4    : " . substr($a, $from, 160) . "\n           Laravel: " . substr($b, $from, 160);
}

$same = 0;
foreach ($cases['requests'] as $i => $case) {
    $a = $ci[$i];
    $b = $lv[$i];
    $label = sprintf('#%02d %-34s %-6s %s', $i, $case['url'], $case['as'] ?? '-', json_encode($case['get'] ?: [], JSON_UNESCAPED_UNICODE));
    if (isset($a['html'], $b['html'])) {
        $na = normalize($a['html']);
        $nb = normalize($b['html']);
        $ok = $na === $nb;
        $kind = 'html ' . strlen($nb) . 'B';
    } else {
        $ok = $a == $b;
        $kind = json_encode(isset($b['html']) ? ['html' => strlen($b['html']) . 'B'] : $b);
    }
    if (! $ok && isset($case['expect_diff'])) { // intended difference (documented in MIGRATION.md)
        echo '[EXPECTED DIFF] ' . $label . '  => ' . $kind . ' — ' . $case['expect_diff'] . "\n";
        $same++;
        unset($na, $nb);
        continue;
    }
    echo ($ok ? '[SAME] ' : '[DIFF] ') . $label . '  => ' . $kind . "\n";
    if (! $ok) {
        if (isset($na, $nb) && isset($a['html'], $b['html'])) {
            echo '         ' . firstDiff($na, $nb) . "\n";
            if ($dump) {
                file_put_contents("{$dir}/diff_{$i}_ci4.html", str_replace('><', ">\n<", $na));
                file_put_contents("{$dir}/diff_{$i}_laravel.html", str_replace('><', ">\n<", $nb));
            }
        } else {
            echo '         CI4=' . json_encode(isset($a['html']) ? 'html' : $a) . ' Laravel=' . json_encode(isset($b['html']) ? 'html' : $b) . "\n";
        }
    }
    unset($na, $nb);
    $same += $ok ? 1 : 0;
}
echo "\n{$same}/" . count($cases['requests']) . " identical\n";
exit($same === count($cases['requests']) ? 0 : 1);
