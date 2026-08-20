<?php
declare(strict_types=1);

/**
 * The 100 rows the template scenario renders. Identical in all seven apps and
 * built in-process, so /template measures the template engine and nothing else
 * — no database, no network.
 *
 * The message deliberately contains `<`, `>` and `&`: a template engine that
 * skips escaping would be measured doing less work than one that escapes.
 */
function bench_rows(): array
{
    static $rows = null;
    if ($rows === null) {
        $rows = [];
        for ($i = 1; $i <= 100; $i++) {
            $rows[] = ['id' => $i, 'message' => "Fortune <#{$i}> & friends"];
        }
    }
    return $rows;
}
