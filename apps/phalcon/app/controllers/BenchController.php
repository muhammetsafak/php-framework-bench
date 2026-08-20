<?php

declare(strict_types=1);

namespace Bench\controllers;

use Bench\models\World;
use Phalcon\Mvc\Controller;

class BenchController extends Controller
{
    /** The 100 rows the template action renders; built in-process, no database. */
    public static function rows(): array
    {
        $out = [];
        for ($i = 1; $i <= 100; $i++) {
            $out[] = ['id' => $i, 'message' => "Fortune <#{$i}> & friends"];
        }
        return $out;
    }

    public function plaintextAction()
    {
        $this->view->disable();
        return $this->response
            ->setContentType('text/plain', 'UTF-8')
            ->setContent('Hello, World!');
    }

    public function jsonAction()
    {
        $this->view->disable();
        return $this->response->setJsonContent(['message' => 'Hello, World!']);
    }

    public function dbAction()
    {
        $this->view->disable();
        $row = World::findFirst(random_int(1, 10000));
        return $this->response->setJsonContent([
            'id' => (int) $row->id,
            'randomNumber' => (int) $row->randomNumber,
        ]);
    }

    public function dbListAction()
    {
        $this->view->disable();
        $n = max(1, min(100, (int) ($this->request->getQuery('n', 'int', 20))));
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $row = World::findFirst(random_int(1, 10000));
            $out[] = ['id' => (int) $row->id, 'randomNumber' => (int) $row->randomNumber];
        }
        return $this->response->setJsonContent($out);
    }

    public function templateAction(): void
    {
        $this->view->setVar('rows', self::rows());
    }

    public function pipelineAction()
    {
        $this->view->disable();
        return $this->response->setJsonContent(['ok' => true]);
    }

    public function introspectAction()
    {
        $this->view->disable();
        return $this->response->setJsonContent([
            'framework' => 'phalcon',
            'includedFiles' => count(get_included_files()),
            'peakMemoryBytes' => memory_get_peak_usage(false),
            'peakMemoryRealBytes' => memory_get_peak_usage(true),
            'bootMs' => round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, 3),
        ]);
    }

    public function routeAction()
    {
        $this->view->disable();
        return $this->response->setJsonContent(['id' => (int) $this->dispatcher->getParam('id')]);
    }

    public function fillerAction()
    {
        $this->view->disable();
        return $this->response->setContent('filler');
    }
}
