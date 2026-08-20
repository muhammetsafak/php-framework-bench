<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * One of the five layers on /pipeline. CodeIgniter's filters are declared per
 * route, so unlike Symfony's or Laminas's listeners they cost the other
 * scenarios nothing.
 */
class Layer implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $n = $arguments[0] ?? '0';
        return $response->setHeader('X-Layer-' . $n, $n);
    }
}
