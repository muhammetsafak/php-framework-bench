<?php

declare(strict_types=1);

namespace Application;

use Application\Listener\Layer;
use Laminas\Mvc\MvcEvent;

class Module
{
    public function getConfig(): array
    {
        return include __DIR__ . '/../config/module.config.php';
    }

    public function onBootstrap(MvcEvent $event): void
    {
        $events = $event->getApplication()->getEventManager();
        for ($i = 1; $i <= 5; $i++) {
            $events->attach(MvcEvent::EVENT_FINISH, new Layer($i), 1000);
        }
    }
}
