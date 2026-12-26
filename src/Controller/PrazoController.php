<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Tarefa;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PrazoController
{
    #[Route('/', name: 'home')]
    public function index(): Response
    {
        return new Response('<html><body><h1>Gestão de prazos</h1><p>Bem-vindo!</p></body></html>');
    }

    #[Route('/prazo/calcular', name: 'prazo.calcular', methods: ['GET', 'POST'])]
    public function calcular(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $tipo = $request->request->get('tipo', 'uteis');
            $dataIntimacao = $request->request->get('data_intimacao', '');
            $prazoDias = (int) $request->request->get('prazo_dias', 0);

            // calcula prazo e devolve formulário com resultado simples
            $html = sprintf(
                '<html><body><h1>Prazo calculado</h1><p>Tipo: %s</p><p>Intimação: %s</p><p>Dias: %d</p></body></html>',
                htmlspecialchars((string) $tipo),
                htmlspecialchars((string) $dataIntimacao),
                $prazoDias
            );

            return new Response($html);
        }

        return new Response('<html><body><form method="post"><input name="tipo" placeholder="uteis/corridos"><input name="data_intimacao" placeholder="2025-01-01"><input name="prazo_dias" placeholder="15"><button>Calcular</button></form></body></html>');
    }
}
