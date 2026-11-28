# ACME Event Contracts

Biblioteca de contratos compartilhados entre microserviços da ACME.

## Objetivo

Definir estrutura imutável e padronizada de eventos para comunicação assíncrona via RabbitMQ.

## Estrutura Padrão de Evento

Todo evento contém:

- event_id
- event_type
- correlation_id
- source
- target
- occurred_at
- payload

## Regras

- Não depende de Laravel
- Não contém infraestrutura
- Não contém lógica de negócio
- Apenas contratos

## Versionamento

Seguir versionamento semântico (SemVer).
