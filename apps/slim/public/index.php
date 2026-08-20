<?php
declare(strict_types=1);

/**
 * Slim 4 — the thinnest candidate in the field.
 *
 * Two things are worth knowing before reading the numbers: Slim ships no data
 * layer, so /db and /db/list run on raw PDO, and it ships no template engine
 * of its own, so /template runs on slim/php-view. Both are the maintainers'
 * documented answer, but both mean Slim is doing less framework work here than
 * the others — that is the finding, not a flaw in the measurement.
 */

$BENCH_BOOT_START = microtime(true);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/fixture.php';

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Slim\Factory\AppFactory;
use Slim\Views\PhpRenderer;

function bench_pdo(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST') ?: 'db', getenv('DB_NAME') ?: 'bench'),
            getenv('DB_USER') ?: 'root',
            getenv('DB_PASS') ?: 'bench',
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                // Without this, php-fpm opens a fresh TCP connection to MySQL on
                // every request and runs the container out of ephemeral ports at
                // a few thousand requests a second. Persistent connections are
                // the documented answer for php-fpm; all seven candidates use
                // them, so /db measures the data layer and not port churn.
                PDO::ATTR_PERSISTENT => true,
            ],
        );
    }
    return $pdo;
}

function bench_layer(int $n): MiddlewareInterface
{
    return new class ($n) implements MiddlewareInterface {
        public function __construct(private int $n) {}
        public function process(Request $request, Handler $handler): Response
        {
            return $handler->handle($request)->withHeader('X-Layer-' . $this->n, (string) $this->n);
        }
    };
}

$app = AppFactory::create();
$app->getRouteCollector()->setCacheFile(__DIR__ . '/../var/route-cache.php');

$app->get('/plaintext', function (Request $r, Response $res): Response {
    $res->getBody()->write('Hello, World!');
    return $res->withHeader('Content-Type', 'text/plain; charset=utf-8');
});

$app->get('/json', function (Request $r, Response $res): Response {
    $res->getBody()->write(json_encode(['message' => 'Hello, World!'], JSON_THROW_ON_ERROR));
    return $res->withHeader('Content-Type', 'application/json');
});

$app->get('/db', function (Request $r, Response $res): Response {
    $stmt = bench_pdo()->prepare('SELECT id, randomNumber FROM world WHERE id = ?');
    $stmt->execute([random_int(1, 10000)]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $res->getBody()->write(json_encode([
        'id' => (int) $row['id'],
        'randomNumber' => (int) $row['randomNumber'],
    ], JSON_THROW_ON_ERROR));
    return $res->withHeader('Content-Type', 'application/json');
});

$app->get('/db/list', function (Request $r, Response $res): Response {
    $n = max(1, min(100, (int) ($r->getQueryParams()['n'] ?? 20)));
    $out = [];
    $stmt = bench_pdo()->prepare('SELECT id, randomNumber FROM world WHERE id = ?');
    for ($i = 0; $i < $n; $i++) {
        $stmt->execute([random_int(1, 10000)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $out[] = ['id' => (int) $row['id'], 'randomNumber' => (int) $row['randomNumber']];
    }
    $res->getBody()->write(json_encode($out, JSON_THROW_ON_ERROR));
    return $res->withHeader('Content-Type', 'application/json');
});

$app->get('/template', function (Request $r, Response $res): Response {
    return (new PhpRenderer(__DIR__ . '/../templates'))->render($res, 'table.php', ['rows' => bench_rows()]);
});

$app->get('/pipeline', function (Request $r, Response $res): Response {
    $res->getBody()->write(json_encode(['ok' => true], JSON_THROW_ON_ERROR));
    return $res->withHeader('Content-Type', 'application/json');
})->add(bench_layer(1))->add(bench_layer(2))->add(bench_layer(3))->add(bench_layer(4))->add(bench_layer(5));

$app->get('/introspect', function (Request $r, Response $res) use ($BENCH_BOOT_START): Response {
    $res->getBody()->write(json_encode([
        'framework' => 'slim',
        'includedFiles' => count(get_included_files()),
        'peakMemoryBytes' => memory_get_peak_usage(false),
        'peakMemoryRealBytes' => memory_get_peak_usage(true),
        'bootMs' => round((microtime(true) - $BENCH_BOOT_START) * 1000, 3),
    ], JSON_THROW_ON_ERROR));
    return $res->withHeader('Content-Type', 'application/json');
});

/**
 * Routing table padding.
 *
 * Every candidate registers exactly 50 routes and the parameterised one always
 * sits at position 47, so /route/{id} measures a lookup in a realistic table
 * rather than in a one-entry one. Positions 1-7 are the scenario routes above.
 */
$filler = function (Request $r, Response $res): Response {
    $res->getBody()->write('filler');
    return $res;
};
for ($i = 1; $i <= 39; $i++) {
    $app->get('/f' . $i, $filler);            // positions 8-46
}
$app->get('/route/{id}', function (Request $r, Response $res, array $args): Response {
    $res->getBody()->write(json_encode(['id' => (int) $args['id']], JSON_THROW_ON_ERROR));
    return $res->withHeader('Content-Type', 'application/json');
});                                            // position 47
for ($i = 40; $i <= 42; $i++) {
    $app->get('/f' . $i, $filler);            // positions 48-50
}

$app->run();
