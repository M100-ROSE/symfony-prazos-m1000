<?php

declare(strict_types=1);

namespace App\Servico;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Relógio de produção. "Hoje" é a data civil no fuso configurado em APP_FUSO_HORARIO
 * (padrão America/Sao_Paulo), e não em UTC, para que um prazo não "vire" às 21h no Brasil.
 */
final class RelogioSistema implements RelogioInterface
{
    private readonly DateTimeZone $fuso;

    public function __construct(string $fuso)
    {
        try {
            $this->fuso = new DateTimeZone($fuso);
        } catch (\Exception) {
            throw new InvalidArgumentException(sprintf('Fuso horário inválido em APP_FUSO_HORARIO: "%s".', $fuso));
        }
    }

    public function hoje(): string
    {
        return (new DateTimeImmutable('now', $this->fuso))->format('Y-m-d');
    }
}
