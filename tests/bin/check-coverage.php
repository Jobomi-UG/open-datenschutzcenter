<?php

/**
 * Fails when line coverage of the gated directories is below a threshold.
 *
 * Usage: php tests/bin/check-coverage.php <clover.xml> [threshold=80] [-v]
 * Gated: src/Service, src/Security, src/Twig
 */

const GATED = ['src/Service/', 'src/Security/', 'src/Twig/'];

$args = array_values(array_filter($argv, fn($a) => $a !== '-v'));
$verbose = in_array('-v', $argv, true);
$file = $args[1] ?? null;
$threshold = (float) ($args[2] ?? 80);

if (!$file || !is_file($file)) {
    fwrite(STDERR, "clover file not found: " . ($file ?? '(none)') . "\n");
    exit(2);
}

$xml = simplexml_load_file($file);
$total = 0;
$covered = 0;
$rows = [];

foreach ($xml->xpath('//file') as $f) {
    $path = (string) $f['name'];
    $rel = substr($path, (int) strpos($path, 'src/'));
    $gated = false;
    foreach (GATED as $prefix) {
        if (str_starts_with($rel, $prefix)) {
            $gated = true;
        }
    }
    if (!$gated) {
        continue;
    }
    $m = $f->metrics;
    $t = (int) $m['statements'];
    $c = (int) $m['coveredstatements'];
    $total += $t;
    $covered += $c;
    $rows[$rel] = [$c, $t];
}

if ($total === 0) {
    fwrite(STDERR, "no gated statements found in $file\n");
    exit(2);
}

if ($verbose) {
    uasort($rows, fn($a, $b) => ($a[0] / max(1, $a[1])) <=> ($b[0] / max(1, $b[1])));
    foreach ($rows as $rel => [$c, $t]) {
        printf("%6.1f%%  %4d/%-4d  %s\n", $t ? 100 * $c / $t : 100, $c, $t, $rel);
    }
}

$pct = 100 * $covered / $total;
printf("Gated coverage (src/Service, src/Security, src/Twig): %.2f%% (%d/%d), threshold %.1f%%\n", $pct, $covered, $total, $threshold);
exit($pct + 1e-9 >= $threshold ? 0 : 1);
