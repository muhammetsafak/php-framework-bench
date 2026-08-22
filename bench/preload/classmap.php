<?php
/**
 * The uniform preload: every class Composer knows about, compiled into opcache.
 *
 * Five of the seven candidates ship no preload file of their own, so without
 * this there is nothing to measure for them and the comparison covers Symfony
 * and CodeIgniter alone. This file is not what anyone deploys — it is the
 * ceiling: what preloading could give a framework whose maintainers have not
 * written one for you.
 *
 * `--classmap-authoritative` is already in the build flags, so the classmap is
 * the complete set of classes the app can autoload. Compiling every one of them
 * is deliberately indiscriminate; the point is an upper bound, not a tuned
 * configuration.
 *
 * Failures are counted, never hidden. Preloading a class whose parent has not
 * been linked yet leaves it out of the cache, and PHP reports that as a warning
 * rather than an error — a run that swallowed those would report a full preload
 * and measure a partial one.
 */

$BENCH_PRELOAD_STATS = ['ok' => 0, 'failed' => 0, 'missing' => 0];

$classmap = '/app/vendor/composer/autoload_classmap.php';
if (!is_file($classmap)) {
    $BENCH_PRELOAD_STATS['missing'] = -1;
    return;
}

/* Several classes share a file (one file, many classes) and the values repeat;
   compiling the same path twice would double-count the successes. */
$files = array_unique(array_values(require $classmap));

foreach ($files as $file) {
    if (!is_string($file) || !is_file($file)) {
        $BENCH_PRELOAD_STATS['missing']++;
        continue;
    }
    try {
        /* Warnings are suppressed but the return value is not ignored: an
           unlinked class returns false and lands in `failed`, which is the
           number that says how much of the ceiling is actually reachable. */
        if (@opcache_compile_file($file)) {
            $BENCH_PRELOAD_STATS['ok']++;
        } else {
            $BENCH_PRELOAD_STATS['failed']++;
        }
    } catch (\Throwable $e) {
        $BENCH_PRELOAD_STATS['failed']++;
    }
}
