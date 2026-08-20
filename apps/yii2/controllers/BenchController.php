<?php

namespace app\controllers;

use app\filters\Layer;
use app\models\World;
use yii\web\Controller;
use yii\web\Response;

class BenchController extends Controller
{
    public $enableCsrfValidation = false;
    public $layout = false;

    public function behaviors(): array
    {
        $layers = [];
        for ($i = 1; $i <= 5; $i++) {
            $layers['layer' . $i] = ['class' => Layer::class, 'n' => $i, 'only' => ['pipeline']];
        }
        return $layers;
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

    public function actionPlaintext(): string
    {
        \Yii::$app->response->format = Response::FORMAT_RAW;
        \Yii::$app->response->headers->set('Content-Type', 'text/plain; charset=utf-8');
        return 'Hello, World!';
    }

    public function actionJson(): array
    {
        \Yii::$app->response->format = Response::FORMAT_JSON;
        return ['message' => 'Hello, World!'];
    }

    public function actionDb(): array
    {
        \Yii::$app->response->format = Response::FORMAT_JSON;
        $row = World::findOne(random_int(1, 10000));
        return ['id' => (int) $row->id, 'randomNumber' => (int) $row->randomNumber];
    }

    public function actionDbList(int $n = 20): array
    {
        \Yii::$app->response->format = Response::FORMAT_JSON;
        $n = max(1, min(100, $n));
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $row = World::findOne(random_int(1, 10000));
            $out[] = ['id' => (int) $row->id, 'randomNumber' => (int) $row->randomNumber];
        }
        return $out;
    }

    public function actionTemplate(): string
    {
        return $this->render('table', ['rows' => self::rows()]);
    }

    public function actionPipeline(): array
    {
        \Yii::$app->response->format = Response::FORMAT_JSON;
        return ['ok' => true];
    }

    public function actionIntrospect(): array
    {
        \Yii::$app->response->format = Response::FORMAT_JSON;
        return [
            'framework' => 'yii2',
            'includedFiles' => count(get_included_files()),
            'peakMemoryBytes' => memory_get_peak_usage(false),
            'peakMemoryRealBytes' => memory_get_peak_usage(true),
            'bootMs' => round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, 3),
        ];
    }

    public function actionRoute(string $id = '0'): array
    {
        \Yii::$app->response->format = Response::FORMAT_JSON;
        return ['id' => (int) $id];
    }

    public function actionFiller(): string
    {
        \Yii::$app->response->format = Response::FORMAT_RAW;
        return 'filler';
    }
}
