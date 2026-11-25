<?php
/**
 * Compares out_ci4.json and out_laravel.json case by case — strict (values AND types).
 * Usage: php tools/parity/compare.php
 */
$dir = __DIR__;
$cases = json_decode(file_get_contents("{$dir}/cases.json"), true);
$sortKeys = $cases['shuffled_lists'] ?? []; // e.g. {"Load_Herb_ListByMain": ["info.hot", ...]}
$ci = json_decode(file_get_contents("{$dir}/out_ci4.json"), true);
$lv = json_decode(file_get_contents("{$dir}/out_laravel.json"), true);

function diff($a, $b, string $path = ''): array
{
    if (is_array($a) && is_array($b)) {
        $out = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
            if (! array_key_exists($k, $a)) { $out[] = "{$path}.{$k}: only in Laravel"; continue; }
            if (! array_key_exists($k, $b)) { $out[] = "{$path}.{$k}: only in CI4"; continue; }
            $out = array_merge($out, diff($a[$k], $b[$k], "{$path}.{$k}"));
        }
        return $out;
    }
    if ($a === $b) return [];
    $t = gettype($a) !== gettype($b) ? ' [' . gettype($a) . ' vs ' . gettype($b) . ']' : '';
    return ["{$path}: CI4=" . json_encode($a, JSON_UNESCAPED_UNICODE) . ' Laravel=' . json_encode($b, JSON_UNESCAPED_UNICODE) . $t];
}

/** Lists the code shuffles (random order) are sorted before comparing. */
function unshuffle(?array $data, array $paths): ?array
{
    foreach ($paths as $path) {
        $ref = &$data;
        foreach (explode('.', $path) as $p) {
            if (! isset($ref[$p])) { unset($ref); continue 2; }
            $ref = &$ref[$p];
        }
        usort($ref, fn ($x, $y) => json_encode($x) <=> json_encode($y));
        unset($ref);
    }
    return $data;
}

$same = 0;
foreach ($cases['requests'] as $i => $case) {
    $paths = $sortKeys[$case['ep']] ?? [];
    $d = diff(unshuffle($ci[$i], $paths), unshuffle($lv[$i], $paths));
    $info = $lv[$i]['info'] ?? [];
    $sz = [];
    foreach (['tcnt', 'totalRs', 'matchedCnt', 'matchingCnt'] as $k) {
        if (is_array($info) && isset($info[$k])) $sz[] = "{$k}={$info[$k]}";
    }
    $label = sprintf('#%02d %-28s %-6s %s', $i, $case['ep'], $case['as'], json_encode($case['params'] ?? $case['raw_post'] ?? [], JSON_UNESCAPED_UNICODE));
    echo ($d ? '[DIFF] ' : '[SAME] ') . $label . '  => ' . ($lv[$i]['result'] ?? '?') . ' ' . implode(' ', $sz) . "\n";
    foreach (array_slice($d, 0, 6) as $line) echo "         {$line}\n";
    if (count($d) > 6) echo '         ... ' . (count($d) - 6) . " more\n";
    $same += $d ? 0 : 1;
}
echo "\n{$same}/" . count($cases['requests']) . " identical\n";
exit($same === count($cases['requests']) ? 0 : 1);
