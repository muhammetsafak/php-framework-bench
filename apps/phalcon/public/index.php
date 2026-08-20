<?php

declare(strict_types=1);

/**
 * Phalcon — the only candidate whose framework code is not PHP.
 *
 * There is no skeleton to install: `composer install` pulls nothing, because
 * the framework is a compiled extension already resident in the PHP binary.
 * The trade is written into the harness: Phalcon needs ext-psr, ext-psr breaks
 * Symfony on PHP 8.4, so this candidate runs on its own image (see
 * docker/phalcon.Dockerfile). Everything else — PHP version, opcache, nginx,
 * php-fpm pool, cpuset — is identical to the other six.
 */

use Bench\controllers\BenchController;
use Phalcon\Autoload\Loader;
use Phalcon\Db\Adapter\Pdo\Mysql;
use Phalcon\Di\FactoryDefault;
use Phalcon\Events\Manager as EventsManager;
use Phalcon\Mvc\Application;
use Phalcon\Mvc\Dispatcher;
use Phalcon\Mvc\Router;
use Phalcon\Mvc\View;
use Phalcon\Mvc\View\Engine\Volt;

require __DIR__ . '/../vendor/autoload.php';

$loader = new Loader();
$loader->setDirectories([__DIR__ . '/../app/controllers/', __DIR__ . '/../app/models/']);
$loader->register();

$di = new FactoryDefault();

$di->setShared('db', fn () => new Mysql([
    'host'     => getenv('DB_HOST') ?: 'db',
    'dbname'   => getenv('DB_NAME') ?: 'bench',
    'username' => getenv('DB_USER') ?: 'root',
    'password' => getenv('DB_PASS') ?: 'bench',
    'charset'  => 'utf8mb4',
    // php-fpm would otherwise open a new MySQL connection per request; see
    // the note in apps/slim/public/index.php.
    'options'  => [PDO::ATTR_PERSISTENT => true],
]));

$di->setShared('view', function () {
    $view = new View();
    $view->setViewsDir(__DIR__ . '/../app/views/');
    $view->disableLevel([View::LEVEL_LAYOUT => true, View::LEVEL_MAIN_LAYOUT => true]);
    $view->registerEngines([
        '.volt' => function ($view) {
            $volt = new Volt($view);
            $volt->setOptions(['path' => __DIR__ . '/../var/volt/', 'always' => false]);
            return $volt;
        },
    ]);
    return $view;
});

/**
 * The five layers on /pipeline. Phalcon's documented stand-in for middleware in
 * a full MVC application is a dispatcher event listener; like Symfony's and
 * Laminas's it is global, so each one checks the action and returns.
 */
$di->setShared('dispatcher', function () {
    $events = new EventsManager();
    for ($i = 1; $i <= 5; $i++) {
        $events->attach('dispatch:afterDispatch', static function ($event, $dispatcher) use ($i) {
            if ($dispatcher->getActionName() !== 'pipeline') {
                return;
            }
            $dispatcher->getDI()->getShared('response')->setHeader('X-Layer-' . $i, (string) $i);
        });
    }
    $dispatcher = new Dispatcher();
    $dispatcher->setDefaultNamespace('Bench\\controllers');
    $dispatcher->setEventsManager($events);
    return $dispatcher;
});

/**
 * The 50-route table, in the shared order: seven scenario routes, 39 fillers,
 * the parameterised route at position 47, three more fillers.
 */
$di->setShared('router', function () {
    $router = new Router(false);
    $router->removeExtraSlashes(true);

    $add = static function (string $path, string $action) use ($router): void {
        $router->add($path, ['controller' => 'bench', 'action' => $action])->via(['GET']);
    };

    $add('/plaintext', 'plaintext');
    $add('/json', 'json');
    $add('/db', 'db');
    $add('/db/list', 'dbList');
    $add('/template', 'template');
    $add('/pipeline', 'pipeline');
    $add('/introspect', 'introspect');

    for ($i = 1; $i <= 39; $i++) {
        $add('/f' . $i, 'filler');
    }

    $router->add('/route/{id:[0-9]+}', ['controller' => 'bench', 'action' => 'route'])->via(['GET']);

    for ($i = 40; $i <= 42; $i++) {
        $add('/f' . $i, 'filler');
    }

    return $router;
});

$application = new Application($di);
$response = $application->handle($_SERVER['REQUEST_URI']);
$response->send();
