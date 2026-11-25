<?php

/**
 * Converts CI4 views to Blade.
 *
 *   php tools/convert_ci_views.php <ci4 app/Views dir> <laravel resources/views dir> [--force]
 *
 * Only the CI4 layout API is rewritten; all other PHP in the views is left untouched
 * (Blade passes raw PHP through):
 *
 *   $this->extend('/web/x')         -> @extends('web.x')
 *   $this->section('content')       -> @section('content')
 *   $this->endSection()             -> @endsection
 *   $this->renderSection('content') -> @yield('content')
 *   $this->include('/web/x', $data) -> @include('web.x')   (Blade shares parent vars, like CI4)
 *
 * Skipped: errors/, pager/ (CI Pager API), welcome_message.php, non-.php files.
 * Existing destination files are not overwritten unless --force is given, so views that
 * were hand-edited after conversion are safe.
 */

[$script, $src, $dst] = array_pad($argv, 3, null);
$force = in_array('--force', $argv, true);

if (! $src || ! $dst || ! is_dir($src)) {
    fwrite(STDERR, "usage: php {$script} <ci4 Views dir> <resources/views dir> [--force]\n");
    exit(1);
}

$src = rtrim(realpath($src), '\\/');
$skipDirs = ['errors', 'pager'];
$skipFiles = ['welcome_message.php'];

$toViewName = fn (string $path) => str_replace('/', '.', trim(str_replace('\\', '/', $path), '/'));

$php = '<\?(?:php|=)?\s*(?:echo\s+)?';   // opening tag variants: <?= <?php <? <?php echo
$end = '\s*;?\s*\?>';

$rules = [
    "/{$php}\\\$this->extend\(\s*['\"]([^'\"]+)['\"]\s*\){$end}/" => fn ($m) => "@extends('{$toViewName($m[1])}')",
    "/{$php}\\\$this->section\(\s*['\"]([^'\"]+)['\"]\s*\){$end}/" => fn ($m) => "@section('{$m[1]}')",
    "/{$php}\\\$this->endSection\(\s*\){$end}/" => fn ($m) => '@endsection',
    "/{$php}\\\$this->renderSection\(\s*['\"]([^'\"]+)['\"]\s*\){$end}/" => fn ($m) => "@yield('{$m[1]}')",
    "/{$php}\\\$this->include\(\s*['\"]([^'\"]+)['\"]\s*(?:,[^)]*)?\){$end}/" => fn ($m) => "@include('{$toViewName($m[1])}')",
];

$stats = ['converted' => 0, 'skipped_existing' => 0];
$warnings = [];

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));
    $top = explode('/', $rel)[0];

    if ($file->getExtension() !== 'php' || in_array($top, $skipDirs, true) || in_array($rel, $skipFiles, true)) {
        continue;
    }

    $target = rtrim($dst, '\\/') . '/' . substr($rel, 0, -4) . '.blade.php';
    if (is_file($target) && ! $force) {
        $stats['skipped_existing']++;
        continue;
    }

    $code = file_get_contents($file->getPathname());
    foreach ($rules as $pattern => $replace) {
        $code = preg_replace_callback($pattern, $replace, $code);
    }

    // Anything CI-specific we did not rewrite (ignore lines where it is commented out).
    foreach (explode("\n", $code) as $i => $line) {
        if (preg_match('/\$this->(extend|section|endSection|renderSection|include)\b/', $line)
            && ! preg_match('#(//|<!--).*\$this->#', $line)) {
            $warnings[] = "{$rel}:" . ($i + 1) . ' unconverted: ' . trim($line);
        }
    }

    // CI4 drops output outside sections in an extending view; Blade prints it before the layout.
    if (str_contains($code, '@extends(')) {
        $outside = preg_replace('/@section\(.*?@endsection/s', '', $code);
        $outside = preg_replace('/@extends\([^)]*\)|<!--.*?-->|<\?php\s*\/\/.*?\?>/s', '', $outside);
        if (trim($outside) !== '') {
            $warnings[] = "{$rel}: content outside @section (Blade will print it before the layout)";
        }
    }

    if (! is_dir(dirname($target))) {
        mkdir(dirname($target), 0777, true);
    }
    file_put_contents($target, $code);
    $stats['converted']++;
}

echo "converted: {$stats['converted']}, kept existing: {$stats['skipped_existing']}\n";
foreach ($warnings as $w) {
    echo "WARN {$w}\n";
}
