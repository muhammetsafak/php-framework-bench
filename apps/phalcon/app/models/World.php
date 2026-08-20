<?php

declare(strict_types=1);

namespace Bench\models;

use Phalcon\Mvc\Model;

class World extends Model
{
    public int $id;
    public int $randomNumber;

    public function initialize(): void
    {
        $this->setSource('world');
    }
}
