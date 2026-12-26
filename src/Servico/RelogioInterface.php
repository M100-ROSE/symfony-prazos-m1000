<?php

declare(strict_types=1);

namespace App\Servico;

/**
 * Relógio injetável: devolve "hoje" como data civil Y-m-d.
 * Em produção é o RelogioSistema; em testes, o RelogioFixo (config/services_test.yaml).
 */
interface RelogioInterface
{
    /** @return string data de hoje no formato Y-m-d */
    public function hoje(): string;
}
