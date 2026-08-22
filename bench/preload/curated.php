<?php
/**
 * A preload built from part of Composer's classmap rather than all of it.
 *
 * The opcache measurement left Laravel in an awkward place: no official preload
 * file, 76.31 ms on the cold request, and a blanket classmap preload that got it
 * to 13.98 ms while adding 2.3 seconds to php-fpm's start-up. Symfony's own
 * curated file reaches 2.50 ms for nothing. The obvious question is what a
 * curated Laravel preload would cost and buy — and "curated" has to mean
 * something reproducible, not a hand-picked list nobody else can regenerate.
 *
 * So the curation is a path filter over the classmap, given as a regular
 * expression in `BENCH_PRELOAD_FILTER`. Each variant is one filter, and the
 * sweep across them is the measurement: how much of the tree has to be preloaded
 * before the cold request stops improving, and what each slice costs at start-up.
 *
 * Failures are counted rather than hidden, for the same reason as in the blanket
 * version: a class whose parent has not been linked yet is skipped by PHP with a
 * warning, and a run that swallowed those would report a full preload while
 * measuring a partial one.
 */

$BENCH_PRELOAD_STATS = ['ok' => 0, 'failed' => 0, 'missing' => 0, 'skipped' => 0];

$classmap = '/app/vendor/composer/autoload_classmap.php';
if (!is_file($classmap)) {
    $BENCH_PRELOAD_STATS['missing'] = -1;
    return;
}

$filter = getenv('BENCH_PRELOAD_FILTER') ?: '';
$files = array_unique(array_values(require $classmap));

foreach ($files as $file) {
    if (!is_string($file) || !is_file($file)) {
        $BENCH_PRELOAD_STATS['missing']++;
        continue;
    }
    /* An empty filter means the whole classmap, so this file can stand in for
       the blanket variant too and the two paths cannot drift apart. */
    if ($filter !== '' && !preg_match($filter, $file)) {
        $BENCH_PRELOAD_STATS['skipped']++;
        continue;
    }
    try {
        if (@opcache_compile_file($file)) {
            $BENCH_PRELOAD_STATS['ok']++;
        } else {
            $BENCH_PRELOAD_STATS['failed']++;
        }
    } catch (\Throwable $e) {
        $BENCH_PRELOAD_STATS['failed']++;
    }
}
