<?php

namespace App\Controllers;

use App\Models\WorldModel;
use CodeIgniter\Controller;

class Bench extends Controller
{
    /** The 100 rows /template renders; built in-process, no database. */
    public static function rows(): array
    {
        $out = [];
        for ($i = 1; $i <= 100; $i++) {
            $out[] = ['id' => $i, 'message' => "Fortune <#{$i}> & friends"];
        }
        return $out;
    }

    public function plaintext()
    {
        return $this->response->setContentType('text/plain; charset=utf-8')->setBody('Hello, World!');
    }

    public function json()
    {
        return $this->response->setJSON(['message' => 'Hello, World!']);
    }

    public function db()
    {
        $row = (new WorldModel())->find(random_int(1, 10000));
        return $this->response->setJSON(['id' => (int) $row['id'], 'randomNumber' => (int) $row['randomNumber']]);
    }

    public function dbList()
    {
        $n = max(1, min(100, (int) ($this->request->getGet('n') ?? 20)));
        $model = new WorldModel();
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $row = $model->find(random_int(1, 10000));
            $out[] = ['id' => (int) $row['id'], 'randomNumber' => (int) $row['randomNumber']];
        }
        return $this->response->setJSON($out);
    }

    public function template()
    {
        return view('table', ['rows' => self::rows()]);
    }

    public function pipeline()
    {
        return $this->response->setJSON(['ok' => true]);
    }

    public function introspect()
    {
        return $this->response->setJSON([
            'framework' => 'codeigniter',
            'includedFiles' => count(get_included_files()),
            'peakMemoryBytes' => memory_get_peak_usage(false),
            'peakMemoryRealBytes' => memory_get_peak_usage(true),
            'bootMs' => round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, 3),
        ]);
    }

    public function route($id = '0')
    {
        return $this->response->setJSON(['id' => (int) $id]);
    }

    public function filler()
    {
        return 'filler';
    }
}
