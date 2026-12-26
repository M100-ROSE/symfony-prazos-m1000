<?php

declare(strict_types=1);

namespace App\Servico;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Calculadora de prazos processuais em datas civis (Y-m-d), sem hora.
 *
 * Decisões de projeto:
 *  - Toda data é tratada como data civil pura no formato Y-m-d e convertida para
 *    DateTimeImmutable à meia-noite em UTC (createFromFormat com "!"), então não há
 *    influência de fuso horário, horário de verão nem do relógio do sistema.
 *  - "hoje" é sempre parâmetro. Nenhum método lê o relógio.
 *  - Nenhum método acessa banco ou HTTP: as regras são puras e testáveis isoladamente.
 */
final class CalculadoraPrazo
{
    public const TIPO_UTEIS = 'uteis';
    public const TIPO_CORRIDOS = 'corridos';
    /** @var string[] */
    public const TIPOS = [self::TIPO_UTEIS, self::TIPO_CORRIDOS];

    public const SITUACAO_CUMPRIDO = 'cumprido';
    public const SITUACAO_VENCIDO = 'vencido';
    public const SITUACAO_VENCE_HOJE = 'vence hoje';
    public const SITUACAO_URGENTE = 'urgente';
    public const SITUACAO_NO_PRAZO = 'no prazo';
    /** @var string[] */
    public const SITUACOES = [
        self::SITUACAO_CUMPRIDO,
        self::SITUACAO_VENCIDO,
        self::SITUACAO_VENCE_HOJE,
        self::SITUACAO_URGENTE,
        self::SITUACAO_NO_PRAZO,
    ];

    public const LIMITE_URGENTE_DIAS_UTEIS = 3;
    public const PRAZO_MINIMO_DIAS = 1;
    public const PRAZO_MAXIMO_DIAS = 365;

    private const FUSO_CIVIL = 'UTC';

    public static function dataValida(string $data): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $data, new DateTimeZone(self::FUSO_CIVIL));

        return $d !== false && $d->format('Y-m-d') === $data;
    }

    /**
     * O dia da intimação NÃO conta. Conta dias úteis (seg–sex) a partir do dia
     * seguinte, pulando feriados e dias abrangidos por suspensões.
     *
     * @param string[]                             $feriados   datas Y-m-d
     * @param list<array{inicio:string,fim:string}> $suspensoes períodos inclusivos (inicio e fim)
     *
     * @return string prazo final em Y-m-d
     */
    public function prazoEmDiasUteis(string $inicio, int $dias, array $feriados = [], array $suspensoes = []): string
    {
        if ($dias < 1) {
            throw new InvalidArgumentException('A quantidade de dias deve ser pelo menos 1.');
        }

        $mapa = $this->mapaNaoUteis($feriados, $suspensoes);
        $cursor = $this->dia($inicio);
        $contados = 0;

        while ($contados < $dias) {
            $cursor = $cursor->modify('+1 day');
            if ($this->ehUtilNoMapa($cursor, $mapa)) {
                ++$contados;
            }
        }

        return $cursor->format('Y-m-d');
    }

    /**
     * Soma dias de calendário. Não pula nada (nem fim de semana, feriado ou suspensão).
     */
    public function prazoEmDiasCorridos(string $inicio, int $dias): string
    {
        if ($dias < 1) {
            throw new InvalidArgumentException('A quantidade de dias deve ser pelo menos 1.');
        }

        return $this->dia($inicio)->modify(sprintf('+%d days', $dias))->format('Y-m-d');
    }

    /**
     * Prorrogação (vista, recurso etc.): estende mais N dias úteis a partir do prazo
     * atual. O dia do prazo atual não conta; se o prazo atual cair em dia não útil
     * (caso de dias corridos), a contagem simplesmente começa a partir dele.
     *
     * @param string[]                               $feriados
     * @param list<array{inicio:string,fim:string}> $suspensoes
     */
    public function prorrogar(string $prazoFinal, int $diasUteis, array $feriados = [], array $suspensoes = []): string
    {
        if ($diasUteis < 1) {
            throw new InvalidArgumentException('A prorrogação deve ser de pelo menos 1 dia útil.');
        }

        return $this->prazoEmDiasUteis($prazoFinal, $diasUteis, $feriados, $suspensoes);
    }

    /**
     * Dias úteis entre hoje e o prazo final.
     *  - prazoFinal > hoje: conta dias úteis em (hoje, prazoFinal]  → positivo
     *  - prazoFinal = hoje: 0
     *  - prazoFinal < hoje: conta dias úteis em (prazoFinal, hoje]  → negativo (atraso em dias úteis)
     *
     * @param string[]                               $feriados
     * @param list<array{inicio:string,fim:string}> $suspensoes
     */
    public function diasRestantes(string $prazoFinal, string $hoje, array $feriados = [], array $suspensoes = []): int
    {
        $fim = $this->dia($prazoFinal);
        $referencia = $this->dia($hoje);

        if ($fim->format('Y-m-d') === $referencia->format('Y-m-d')) {
            return 0;
        }

        $mapa = $this->mapaNaoUteis($feriados, $suspensoes);
        $contarParaFrente = $fim > $referencia;
        $cursor = $contarParaFrente ? $referencia : $fim;
        $limite = $contarParaFrente ? $fim : $referencia;
        $contados = 0;

        while ($cursor < $limite) {
            $cursor = $cursor->modify('+1 day');
            if ($this->ehUtilNoMapa($cursor, $mapa)) {
                ++$contados;
            }
        }

        return $contarParaFrente ? $contados : -$contados;
    }

    /**
     * Situação do prazo:
     *  - "cumprido"    quando cumpridoEm é informado;
     *  - "vencido"     quando prazoFinal < hoje;
     *  - "vence hoje"  quando prazoFinal = hoje;
     *  - "urgente"     quando restam 1..3 dias úteis (inclusive se o prazo cai em dia não útil logo após hoje);
     *  - "no prazo"    quando restam mais de 3 dias úteis.
     *
     * @param string[]                               $feriados
     * @param list<array{inicio:string,fim:string}> $suspensoes
     */
    public function situacao(string $prazoFinal, string $hoje, ?string $cumpridoEm = null, array $feriados = [], array $suspensoes = []): string
    {
        $this->dia($prazoFinal);
        $this->dia($hoje);

        if ($cumpridoEm !== null) {
            $this->dia($cumpridoEm);

            return self::SITUACAO_CUMPRIDO;
        }

        if ($prazoFinal < $hoje) {
            return self::SITUACAO_VENCIDO;
        }

        if ($prazoFinal === $hoje) {
            return self::SITUACAO_VENCE_HOJE;
        }

        return $this->diasRestantes($prazoFinal, $hoje, $feriados, $suspensoes) <= self::LIMITE_URGENTE_DIAS_UTEIS
            ? self::SITUACAO_URGENTE
            : self::SITUACAO_NO_PRAZO;
    }

    /**
     * Motivo pelo qual a data não é útil, ou null se for um dia útil.
     * Precedência: feriado > suspensão (em dia de semana) > fim de semana.
     *
     * @param string[]                               $feriados
     * @param list<array{inicio:string,fim:string}> $suspensoes
     *
     * @return string|null 'feriado'|'suspensão'|'fim de semana'|null
     */
    public function motivoNaoUtil(string $data, array $feriados = [], array $suspensoes = []): ?string
    {
        $mapa = $this->mapaNaoUteis($feriados, $suspensoes);

        return $this->motivoNoMapa($this->dia($data), $mapa);
    }

    /**
     * @param string[]                               $feriados
     * @param list<array{inicio:string,fim:string}> $suspensoes
     */
    public function ehDiaUtil(string $data, array $feriados = [], array $suspensoes = []): bool
    {
        return $this->motivoNaoUtil($data, $feriados, $suspensoes) === null;
    }

    /**
     * Cálculo completo com memória de contagem (dias pulados, dias contados, avisos).
     * Para "uteis", o prazo final é sempre dia útil. Para "corridos", o prazo final pode
     * cair em dia não útil: nesse caso caiuEmNaoUtil=true e aviso explica que NÃO há
     * prorrogação automática (o prazo final é mantido).
     *
     * @param string[]                               $feriados
     * @param list<array{inicio:string,fim:string}> $suspensoes
     *
     * @return array{
     *     tipo:string, dataIntimacao:string, prazoDias:int, prorrogacoes:int, prazoBase:string,
     *     prazoFinal:string, diasUteisContados:int, diasPulados:list<array{data:string,motivo:string}>,
     *     diasProrrogados:list<string>, caiuEmNaoUtil:bool, motivoNaoUtil:?string, aviso:?string
     * }
     */
    public function calcular(
        string $tipo,
        string $dataIntimacao,
        int $prazoDias,
        array $feriados = [],
        array $suspensoes = [],
        int $prorrogacoes = 0,
    ): array {
        if (!in_array($tipo, self::TIPOS, true)) {
            throw new InvalidArgumentException("Tipo de prazo inválido: use 'uteis' ou 'corridos'.");
        }
        if ($prazoDias < self::PRAZO_MINIMO_DIAS || $prazoDias > self::PRAZO_MAXIMO_DIAS) {
            throw new InvalidArgumentException(sprintf('prazoDias deve estar entre %d e %d.', self::PRAZO_MINIMO_DIAS, self::PRAZO_MAXIMO_DIAS));
        }
        if ($prorrogacoes < 0) {
            throw new InvalidArgumentException('prorrogacoes não pode ser negativo.');
        }

        $mapa = $this->mapaNaoUteis($feriados, $suspensoes);
        $inicio = $this->dia($dataIntimacao);
        $diasPulados = [];
        $diasProrrogados = [];
        $diasUteisContados = 0;

        if ($tipo === self::TIPO_UTEIS) {
            $cursor = $inicio;
            while ($diasUteisContados < $prazoDias) {
                $cursor = $cursor->modify('+1 day');
                $motivo = $this->motivoNoMapa($cursor, $mapa);
                if ($motivo === null) {
                    ++$diasUteisContados;
                } else {
                    $diasPulados[] = ['data' => $cursor->format('Y-m-d'), 'motivo' => $motivo];
                }
            }
            $prazoBase = $cursor->format('Y-m-d');
        } else {
            $prazoBase = $inicio->modify(sprintf('+%d days', $prazoDias))->format('Y-m-d');
        }

        $prazoFinal = $prazoBase;
        if ($prorrogacoes > 0) {
            $cursor = $this->dia($prazoBase);
            $contados = 0;
            while ($contados < $prorrogacoes) {
                $cursor = $cursor->modify('+1 day');
                $motivo = $this->motivoNoMapa($cursor, $mapa);
                if ($motivo === null) {
                    ++$contados;
                    $diasProrrogados[] = $cursor->format('Y-m-d');
                } else {
                    $diasPulados[] = ['data' => $cursor->format('Y-m-d'), 'motivo' => $motivo];
                }
            }
            $prazoFinal = $cursor->format('Y-m-d');
        }

        $motivoFinal = $this->motivoNoMapa($this->dia($prazoFinal), $mapa);

        return [
            'tipo' => $tipo,
            'dataIntimacao' => $inicio->format('Y-m-d'),
            'prazoDias' => $prazoDias,
            'prorrogacoes' => $prorrogacoes,
            'prazoBase' => $prazoBase,
            'prazoFinal' => $prazoFinal,
            'diasUteisContados' => $diasUteisContados,
            'diasPulados' => $diasPulados,
            'diasProrrogados' => $diasProrrogados,
            'caiuEmNaoUtil' => $motivoFinal !== null,
            'motivoNaoUtil' => $motivoFinal,
            'aviso' => $motivoFinal !== null
                ? $this->avisoDiaNaoUtil($tipo, $prazoFinal, $motivoFinal, $prorrogacoes)
                : null,
        ];
    }

    /**
     * Aviso para um prazo final já gravado, segundo o calendário atual.
     * Retorna null quando o prazo final é dia útil.
     *
     * @param string[]                               $feriados
     * @param list<array{inicio:string,fim:string}> $suspensoes
     */
    public function avisoParaPrazoFinal(string $tipo, string $prazoFinal, int $prorrogacoes, array $feriados = [], array $suspensoes = []): ?string
    {
        $motivo = $this->motivoNaoUtil($prazoFinal, $feriados, $suspensoes);

        return $motivo === null ? null : $this->avisoDiaNaoUtil($tipo, $prazoFinal, $motivo, $prorrogacoes);
    }

    private function avisoDiaNaoUtil(string $tipo, string $prazoFinal, string $motivo, int $prorrogacoes): string
    {
        if ($tipo === self::TIPO_CORRIDOS && $prorrogacoes === 0) {
            return sprintf(
                'O prazo em dias corridos terminou em %s (%s), que não é dia útil. Dias corridos não prorrogam automaticamente para o próximo dia útil; confira a regra aplicável.',
                $prazoFinal,
                $motivo,
            );
        }

        return sprintf(
            'O prazo final gravado (%s) caiu em dia não útil (%s) segundo o calendário atual. Recalcule ou prorrogue o prazo.',
            $prazoFinal,
            $motivo,
        );
    }

    private function dia(string $data): DateTimeImmutable
    {
        if (!self::dataValida($data)) {
            throw new InvalidArgumentException(sprintf('Data inválida: "%s". Use o formato Y-m-d com uma data real.', $data));
        }

        return DateTimeImmutable::createFromFormat('!Y-m-d', $data, new DateTimeZone(self::FUSO_CIVIL));
    }

    /**
     * Mapa "Y-m-d" => motivo para os dias não úteis que não são fim de semana.
     * Feriados têm precedência sobre suspensões; sábados e domingos dentro de uma
     * suspensão continuam sendo reportados como "fim de semana".
     *
     * @param string[]                               $feriados
     * @param list<array{inicio:string,fim:string}> $suspensoes
     *
     * @return array<string, string>
     */
    private function mapaNaoUteis(array $feriados, array $suspensoes): array
    {
        $mapa = [];

        foreach ($feriados as $feriado) {
            if (!is_string($feriado)) {
                throw new InvalidArgumentException('Feriado deve ser uma data Y-m-d em texto.');
            }
            $mapa[$this->dia($feriado)->format('Y-m-d')] = 'feriado';
        }

        foreach ($suspensoes as $suspensao) {
            if (!isset($suspensao['inicio'], $suspensao['fim']) || !is_string($suspensao['inicio']) || !is_string($suspensao['fim'])) {
                throw new InvalidArgumentException('Suspensão deve ter inicio e fim em Y-m-d.');
            }
            $inicio = $this->dia($suspensao['inicio']);
            $fim = $this->dia($suspensao['fim']);
            if ($fim < $inicio) {
                throw new InvalidArgumentException(sprintf('Suspensão com fim (%s) anterior ao início (%s).', $suspensao['fim'], $suspensao['inicio']));
            }
            $cursor = $inicio;
            while ($cursor <= $fim) {
                if ((int) $cursor->format('N') <= 5) {
                    $mapa[$cursor->format('Y-m-d')] ??= 'suspensão';
                }
                $cursor = $cursor->modify('+1 day');
            }
        }

        return $mapa;
    }

    /** @param array<string, string> $mapa */
    private function motivoNoMapa(DateTimeImmutable $dia, array $mapa): ?string
    {
        $chave = $dia->format('Y-m-d');

        if (isset($mapa[$chave])) {
            return $mapa[$chave];
        }

        return (int) $dia->format('N') >= 6 ? 'fim de semana' : null;
    }

    /** @param array<string, string> $mapa */
    private function ehUtilNoMapa(DateTimeImmutable $dia, array $mapa): bool
    {
        return $this->motivoNoMapa($dia, $mapa) === null;
    }
}
