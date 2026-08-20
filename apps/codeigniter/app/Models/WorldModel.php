<?php

namespace App\Models;

use CodeIgniter\Model;

class WorldModel extends Model
{
    protected $table = 'world';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['id', 'randomNumber'];
}
