# Gestão de prazos processuais — Symfony

Projeto de portfólio: API web em **Symfony 7** (PHP 8.2+) para cálculo de prazos processuais, com:

- `CalculadoraPrazo` — contagem de dias úteis e corridos, feriados, suspensões e prorrogações;
- `RelogioInterface` / `RelogioSistema` — relógio injetável para "hoje" (facilita testes);
- `Tarefa` — entidade de tarefa com prazo;
- `PrazoController` — controller com rota `/` e `/prazo/calcular` (GET/POST).

## Como rodar

```bash
composer install
php bin/console server:run
```

## Testes

```bash
composer test   # roda o phpunit
```
