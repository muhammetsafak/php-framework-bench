<?php

namespace app\filters;

use yii\base\ActionFilter;
use yii\base\Action;

/**
 * One of the five layers on the pipeline action. Yii2 attaches filters as
 * behaviours on a controller and scopes them with `only`, so — like
 * CodeIgniter's route filters — they cost the other actions nothing.
 */
class Layer extends ActionFilter
{
    public int $n = 0;

    public function afterAction($action, $result)
    {
        \Yii::$app->response->headers->set('X-Layer-' . $this->n, (string) $this->n);
        return parent::afterAction($action, $result);
    }
}
