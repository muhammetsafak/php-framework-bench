<?php

declare(strict_types=1);

namespace Application\Controller;

use Laminas\Db\TableGateway\TableGatewayInterface;
use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\JsonModel;
use Laminas\View\Model\ViewModel;

class BenchController extends AbstractActionController
{
    public function __construct(private readonly TableGatewayInterface $world)
    {
    }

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
        $response = $this->getResponse();
        $response->getHeaders()->addHeaderLine('Content-Type', 'text/plain; charset=utf-8');
        $response->setContent('Hello, World!');
        return $response;
    }

    public function jsonAction(): JsonModel
    {
        return new JsonModel(['message' => 'Hello, World!']);
    }

    public function dbAction(): JsonModel
    {
        $row = $this->world->select(['id' => random_int(1, 10000)])->current();
        return new JsonModel(['id' => (int) $row['id'], 'randomNumber' => (int) $row['randomNumber']]);
    }

    public function dbListAction(): JsonModel
    {
        $n = max(1, min(100, (int) ($this->params()->fromQuery('n', 20))));
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $row = $this->world->select(['id' => random_int(1, 10000)])->current();
            $out[] = ['id' => (int) $row['id'], 'randomNumber' => (int) $row['randomNumber']];
        }
        return new JsonModel($out);
    }

    public function templateAction(): ViewModel
    {
        $model = new ViewModel(['rows' => self::rows()]);
        $model->setTemplate('application/bench/table');
        $model->setTerminal(true);   // no layout, like every other candidate
        return $model;
    }

    public function pipelineAction(): JsonModel
    {
        return new JsonModel(['ok' => true]);
    }

    public function introspectAction(): JsonModel
    {
        return new JsonModel([
            'framework' => 'laminas',
            'includedFiles' => count(get_included_files()),
            'peakMemoryBytes' => memory_get_peak_usage(false),
            'peakMemoryRealBytes' => memory_get_peak_usage(true),
            'bootMs' => round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, 3),
        ]);
    }

    public function routeAction(): JsonModel
    {
        return new JsonModel(['id' => (int) $this->params()->fromRoute('id', 0)]);
    }

    public function fillerAction()
    {
        $response = $this->getResponse();
        $response->setContent('filler');
        return $response;
    }
}
