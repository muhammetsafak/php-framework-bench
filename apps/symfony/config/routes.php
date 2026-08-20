<?php

/**
 * The 50-route table, in the order every candidate registers it: seven scenario
 * routes, 39 fillers, the parameterised route at position 47, three more
 * fillers.
 */

use App\Controller\BenchController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('plaintext', '/plaintext')->controller([BenchController::class, 'plaintext'])->methods(['GET']);
    $routes->add('json', '/json')->controller([BenchController::class, 'jsonScenario'])->methods(['GET']);
    $routes->add('db', '/db')->controller([BenchController::class, 'db'])->methods(['GET']);
    $routes->add('dblist', '/db/list')->controller([BenchController::class, 'dbList'])->methods(['GET']);
    $routes->add('template', '/template')->controller([BenchController::class, 'template'])->methods(['GET']);
    $routes->add('pipeline', '/pipeline')->controller([BenchController::class, 'pipeline'])->methods(['GET']);
    $routes->add('introspect', '/introspect')->controller([BenchController::class, 'introspect'])->methods(['GET']);

    for ($i = 1; $i <= 39; $i++) {
        $routes->add('f' . $i, '/f' . $i)->controller([BenchController::class, 'filler'])->methods(['GET']);
    }

    $routes->add('route', '/route/{id}')->controller([BenchController::class, 'route'])->methods(['GET']);

    for ($i = 40; $i <= 42; $i++) {
        $routes->add('f' . $i, '/f' . $i)->controller([BenchController::class, 'filler'])->methods(['GET']);
    }
};
