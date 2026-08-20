<?php

namespace App\Controller;

use App\Entity\World;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class BenchController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    /** The 100 rows /template renders; built in-process, no database. */
    public static function rows(): array
    {
        $out = [];
        for ($i = 1; $i <= 100; $i++) {
            $out[] = ['id' => $i, 'message' => "Fortune <#{$i}> & friends"];
        }
        return $out;
    }

    public function plaintext(): Response
    {
        return new Response('Hello, World!', 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function jsonScenario(): JsonResponse
    {
        return new JsonResponse(['message' => 'Hello, World!']);
    }

    public function db(): JsonResponse
    {
        $row = $this->em->find(World::class, random_int(1, 10000));
        return new JsonResponse(['id' => $row->id, 'randomNumber' => $row->randomNumber]);
    }

    public function dbList(Request $request): JsonResponse
    {
        $n = max(1, min(100, $request->query->getInt('n', 20)));
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $row = $this->em->find(World::class, random_int(1, 10000));
            $out[] = ['id' => $row->id, 'randomNumber' => $row->randomNumber];
        }
        return new JsonResponse($out);
    }

    public function template(): Response
    {
        return $this->render('table.html.twig', ['rows' => self::rows()]);
    }

    public function pipeline(): JsonResponse
    {
        return new JsonResponse(['ok' => true]);
    }

    public function introspect(): JsonResponse
    {
        return new JsonResponse([
            'framework' => 'symfony',
            'includedFiles' => count(get_included_files()),
            'peakMemoryBytes' => memory_get_peak_usage(false),
            'peakMemoryRealBytes' => memory_get_peak_usage(true),
            'bootMs' => round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, 3),
        ]);
    }

    public function route(string $id): JsonResponse
    {
        return new JsonResponse(['id' => (int) $id]);
    }

    public function filler(): Response
    {
        return new Response('filler');
    }
}
