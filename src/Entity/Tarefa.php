<?php

declare(strict_types=1);

namespace App\Entity;

class Tarefa
{
    private int $id;
    private string $titulo;
    private string $descricao;
    private string $dataIntimacao;
    private int $prazoDias;
    private string $tipo; // 'uteis' or 'corridos'
    private string $prazoFinal;
    private string $situacao;
    private ?string $cumpridoEm;

    public function __construct(
        int $id,
        string $titulo,
        string $descricao,
        string $dataIntimacao,
        int $prazoDias,
        string $tipo,
        string $prazoFinal,
        string $situacao,
        ?string $cumpridoEm
    ) {
        $this->id = $id;
        $this->titulo = $titulo;
        $this->descricao = $descricao;
        $this->dataIntimacao = $dataIntimacao;
        $this->prazoDias = $prazoDias;
        $this->tipo = $tipo;
        $this->prazoFinal = $prazoFinal;
        $this->situacao = $situacao;
        $this->cumpridoEm = $cumpridoEm;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getTitulo(): string
    {
        return $this->titulo;
    }

    public function getDescricao(): string
    {
        return $this->descricao;
    }

    public function getDataIntimacao(): string
    {
        return $this->dataIntimacao;
    }

    public function getPrazoDias(): int
    {
        return $this->prazoDias;
    }

    public function getTipo(): string
    {
        return $this->tipo;
    }

    public function getPrazoFinal(): string
    {
        return $this->prazoFinal;
    }

    public function getSituacao(): string
    {
        return $this->situacao;
    }

    public function getCumpridoEm(): ?string
    {
        return $this->cumpridoEm;
    }

    public function setTitulo(string $titulo): void
    {
        $this->titulo = $titulo;
    }

    public function setDescricao(string $descricao): void
    {
        $this->descricao = $descricao;
    }

    public function setDataIntimacao(string $dataIntimacao): void
    {
        $this->dataIntimacao = $dataIntimacao;
    }

    public function setPrazoDias(int $prazoDias): void
    {
        $this->prazoDias = $prazoDias;
    }

    public function setTipo(string $tipo): void
    {
        $this->tipo = $tipo;
    }

    public function setPrazoFinal(string $prazoFinal): void
    {
        $this->prazoFinal = $prazoFinal;
    }

    public function setSituacao(string $situacao): void
    {
        $this->situacao = $situacao;
    }

    public function setCumpridoEm(?string $cumpridoEm): void
    {
        $this->cumpridoEm = $cumpridoEm;
    }
}
