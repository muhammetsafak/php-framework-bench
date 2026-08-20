<?php

/**
 * The 50-route table: seven scenario routes, 39 fillers, the parameterised
 * route at position 47, three more fillers.
 */

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('plaintext', 'Bench::plaintext');
$routes->get('json', 'Bench::json');
$routes->get('db', 'Bench::db');
$routes->get('db/list', 'Bench::dbList');
$routes->get('template', 'Bench::template');
$routes->get('pipeline', 'Bench::pipeline', [
    'filter' => ['layer:1', 'layer:2', 'layer:3', 'layer:4', 'layer:5'],
]);
$routes->get('introspect', 'Bench::introspect');

for ($i = 1; $i <= 39; $i++) {
    $routes->get('f' . $i, 'Bench::filler');
}

$routes->get('route/(:num)', 'Bench::route/$1');

for ($i = 40; $i <= 42; $i++) {
    $routes->get('f' . $i, 'Bench::filler');
}
