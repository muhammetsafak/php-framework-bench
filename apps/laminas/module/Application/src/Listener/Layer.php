<?php

declare(strict_types=1);

namespace Application\Listener;

use Laminas\Mvc\MvcEvent;

/**
 * laminas-mvc has no per-route middleware pipeline; the documented equivalent
 * is an MvcEvent listener, and — as in Symfony — a listener is global. All five
 * are attached on every request and return immediately unless the matched route
 * is `pipeline`.
 */
final class Layer
{
    public function __construct(private readonly int $n)
    {
    }

    public function __invoke(MvcEvent $event): void
    {
        $match = $event->getRouteMatch();
        if ($match === null || $match->getMatchedRouteName() !== 'pipeline') {
            return;
        }
        $event->getResponse()->getHeaders()->addHeaderLine('X-Layer-' . $this->n, (string) $this->n);
    }
}
