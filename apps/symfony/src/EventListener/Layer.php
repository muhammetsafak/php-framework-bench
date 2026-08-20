<?php

namespace App\EventListener;

use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Symfony has no per-route middleware: the documented equivalent is a kernel
 * event listener, and a listener is global by construction. All five are
 * therefore consulted on every request in this app and return immediately
 * unless the route is `pipeline`. That is Symfony's architecture, not a
 * handicap invented here — and the cost it adds to the other scenarios is part
 * of what the numbers say.
 */
final readonly class Layer
{
    public function __construct(private int $n) {}

    public function __invoke(ResponseEvent $event): void
    {
        if ($event->getRequest()->attributes->get('_route') !== 'pipeline') {
            return;
        }
        $event->getResponse()->headers->set('X-Layer-' . $this->n, (string) $this->n);
    }
}
