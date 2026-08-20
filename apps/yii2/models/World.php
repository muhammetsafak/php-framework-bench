<?php

namespace app\models;

use yii\db\ActiveRecord;

class World extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'world';
    }
}
