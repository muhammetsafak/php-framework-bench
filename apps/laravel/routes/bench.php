<?php

/**
 * Laravel — the benchmark routes.
 *
 * These are registered with NO middleware group, which is what makes them
 * comparable with the other six candidates: a fresh Slim, Symfony, CodeIgniter,
 * Yii2, Phalcon or Laminas route runs no session and no CSRF check either.
 * Laravel's own default for a browser route is the `web` group, and that group
 * is not free — the last route in this file measures exactly what it costs.
 */

use App\Models\World;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

$rows = static function (): array {
    $out = [];
    for ($i = 1; $i <= 100; $i++) {
        $out[] = ['id' => $i, 'message' => "Fortune <#{$i}> & friends"];
    }
    return $out;
};

Route::get('/plaintext', fn () => response('Hello, World!', 200, ['Content-Type' => 'text/plain; charset=utf-8']));
Route::get('/json', fn () => response()->json(['message' => 'Hello, World!']));
Route::get('/db', fn () => response()->json(
    World::find(random_int(1, 10000))->only(['id', 'randomNumber'])
));
Route::get('/db/list', function () {
    $n = max(1, min(100, (int) request()->query('n', 20)));
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $out[] = World::find(random_int(1, 10000))->only(['id', 'randomNumber']);
    }
    return response()->json($out);
});
Route::get('/template', fn () => view('table', ['rows' => $rows()]));
Route::get('/pipeline', fn () => response()->json(['ok' => true]))
    ->middleware(['layer:1', 'layer:2', 'layer:3', 'layer:4', 'layer:5']);
Route::get('/introspect', fn () => response()->json([
    'framework' => 'laravel',
    'includedFiles' => count(get_included_files()),
    'peakMemoryBytes' => memory_get_peak_usage(false),
        'peakMemoryRealBytes' => memory_get_peak_usage(true),
    'bootMs' => round((microtime(true) - LARAVEL_START) * 1000, 3),
]));

// positions 8-46
for ($i = 1; $i <= 39; $i++) {
    Route::get('/f' . $i, fn () => 'filler');
}
// position 47
Route::get('/route/{id}', fn (string $id) => response()->json(['id' => (int) $id]));
// positions 48-50
for ($i = 40; $i <= 42; $i++) {
    Route::get('/f' . $i, fn () => 'filler');
}

// Side measurement, not part of the seven-way table: the same JSON response
// behind Laravel's default `web` group (session start, cookie encryption, CSRF).
Route::middleware('web')->get('/web/json', fn () => response()->json(['message' => 'Hello, World!']));
