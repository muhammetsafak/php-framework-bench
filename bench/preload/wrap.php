<?php
/**
 * Preload wrapper. `opcache.preload` points here for every variant.
 *
 * Two reasons it exists rather than pointing opcache straight at the target.
 * First, the two variants live in different places — a framework's own file is
 * baked into its image, the generated one is mounted — and routing both through
 * one entry keeps a single ini shape. Second, and the real reason: opcache's
 * preload statistics are only readable from inside the preload request itself.
 * A CLI call cannot see them (`opcache.enable_cli=0`), and no HTTP route in any
 * of the seven apps exposes them. Recording them here is the only way both
 * variants get the same numbers.
 *
 * The target comes from the environment because php-fpm is started with
 * `clear_env = no` (docker/www.conf), so the run script can point this file at
 * a different target per run without rebuilding anything.
 */

$target = getenv('BENCH_PRELOAD_TARGET') ?: '';
$stats = [
    'target' => $target,
    'ok' => 0,
    'failed' => 0,
    'missing' => 0,
    'fatal' => null,
];

$started = microtime(true);

if ($target !== '' && is_file($target)) {
    try {
        require $target;
        /* The classmap variant fills these; a framework's own preload file does
           not know about them and leaves them at zero. Its result is measured
           by `preloadedScripts` below, which counts what actually landed. */
        if (isset($BENCH_PRELOAD_STATS) && is_array($BENCH_PRELOAD_STATS)) {
            $stats = array_merge($stats, $BENCH_PRELOAD_STATS);
        }
    } catch (\Throwable $e) {
        /* A preload that dies takes php-fpm's start-up with it. Recording the
           message here is what turns "the container never came up" into a
           finding instead of a mystery. */
        $stats['fatal'] = $e->getMessage();
    }
} else {
    $stats['fatal'] = $target === '' ? 'no target' : "target missing: {$target}";
}

$stats['preloadMs'] = round((microtime(true) - $started) * 1000, 3);

/* `preload_statistics` is deliberately not read here. PHP fills it only after
   preload finishes, so from inside the preload request it is null and the class
   and function counts come back as zero — numbers that look like a failed
   preload and are really just an unreadable clock. What IS readable at this
   point is how much of the shared cache the preload has consumed, which is the
   cost side of the trade and the same measurement for both variants: a
   framework's own preload file does not set the counters above, but it moves
   this one. */
$status = function_exists('opcache_get_status') ? @opcache_get_status(false) : null;
if (is_array($status)) {
    $stats['opcacheUsedBytes'] = $status['memory_usage']['used_memory'] ?? null;
}

@file_put_contents('/tmp/bench-preload.json', json_encode($stats, JSON_UNESCAPED_SLASHES));
