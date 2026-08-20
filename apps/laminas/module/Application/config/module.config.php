<?php

declare(strict_types=1);

namespace Application;

use Laminas\Db\Adapter\AdapterInterface;
use Laminas\Db\ResultSet\ResultSet;
use Laminas\Db\TableGateway\TableGateway;
use Laminas\Router\Http\Literal;
use Laminas\Router\Http\Segment;
use Psr\Container\ContainerInterface;

/**
 * The 50-route table, in the shared order: seven scenario routes, 39 fillers,
 * the parameterised route at position 47, three more fillers.
 */
$routes = [];
$scenario = static fn (string $path, string $action): array => [
    'type'    => Literal::class,
    'options' => [
        'route'    => $path,
        'defaults' => ['controller' => Controller\BenchController::class, 'action' => $action],
    ],
];

$routes['plaintext']  = $scenario('/plaintext', 'plaintext');
$routes['json']       = $scenario('/json', 'json');
$routes['db']         = $scenario('/db', 'db');
$routes['dblist']     = $scenario('/db/list', 'dbList');
$routes['template']   = $scenario('/template', 'template');
$routes['pipeline']   = $scenario('/pipeline', 'pipeline');
$routes['introspect'] = $scenario('/introspect', 'introspect');

for ($i = 1; $i <= 39; $i++) {
    $routes['f' . $i] = $scenario('/f' . $i, 'filler');
}

$routes['route'] = [
    'type'    => Segment::class,
    'options' => [
        'route'       => '/route/:id',
        'constraints' => ['id' => '[0-9]+'],
        'defaults'    => ['controller' => Controller\BenchController::class, 'action' => 'route'],
    ],
];

for ($i = 40; $i <= 42; $i++) {
    $routes['f' . $i] = $scenario('/f' . $i, 'filler');
}

return [
    'router' => ['routes' => $routes],
    'controllers' => [
        'factories' => [
            Controller\BenchController::class => static function (ContainerInterface $container) {
                $adapter = $container->get(AdapterInterface::class);
                return new Controller\BenchController(
                    new TableGateway('world', $adapter, null, new ResultSet(ResultSet::TYPE_ARRAY)),
                );
            },
        ],
    ],
    'view_manager' => [
        'display_not_found_reason' => false,
        'display_exceptions'       => false,
        'doctype'                  => 'HTML5',
        'not_found_template'       => 'error/404',
        'exception_template'       => 'error/index',
        'template_map' => [
            'layout/layout'             => __DIR__ . '/../view/layout/layout.phtml',
            'application/bench/table'   => __DIR__ . '/../view/application/bench/table.phtml',
            'error/404'                 => __DIR__ . '/../view/error/404.phtml',
            'error/index'               => __DIR__ . '/../view/error/index.phtml',
        ],
        'template_path_stack' => [__DIR__ . '/../view'],
        'strategies' => ['ViewJsonStrategy'],
    ],
];
