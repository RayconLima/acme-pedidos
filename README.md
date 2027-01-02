# Acme Pedidos - Laboratório de Microserviços (Event-Driven Architecture)

Este repositório contém um laboratório prático de uma arquitetura de microserviços orientada a eventos, simulando um sistema de e-commerce.

## 🏗 Arquitetura

O sistema é composto por 5 microserviços e uma camada de infraestrutura compartilhada, comunicando-se de forma assíncrona via RabbitMQ.

### Serviços

| Serviço | Responsabilidade | Porta (Web) | Porta (DB) |
| :--- | :--- | :--- | :--- |
| **ms-orders** | Gerenciamento de Pedidos (Producer) | 8990 | 5435 |
| **ms-inventory** | Controle de Estoque | 8989 | 5434 |
| **ms-shipping** | Logística e Expedição | 8994 | 5436 |
| **ms-invoicing** | Emissão de Nota Fiscal | 8992 | 5437 |
| **ms-notification** | Envio de E-mails/SMS | 8993 | 5438 |

### Infraestrutura (`acme_infra`)
-   **RabbitMQ**: Message Broker para troca de mensagens entre serviços.
-   **PostgreSQL**: Cada microserviço possui seu próprio banco de dados isolado.
-   **Redis**: Utilizado para cache e sessões (opcional por serviço).

---

## 🔄 Fluxo do Sistema

### 1. Criação de Pedido (Outbox Pattern)
O fluxo principal inicia no `ms-orders`:

1.  O cliente cria um pedido pela API `POST /api/orders` do `ms-orders` (porta 8990).
2.  O pedido é salvo no banco de dados (`orders` table).
3.  Atomicamente, o evento `pedido.criado.v1` é salvo na tabela `outbox_events` (Pattern **Transactional Outbox**).
4.  O comando `php artisan app:publish-outbox-events` lê a Outbox e publica no exchange do RabbitMQ, marcando os eventos como publicados somente após a confirmação do broker.

Também estão disponíveis `GET /api/orders` (listagem paginada, com busca opcional por referência, cliente ou produto), `GET /api/orders/{id}` (detalhe), `POST /api/orders/{id}/cancel` (solicitação de cancelamento) e `GET /api/orders/{id}/tracking` (leitura dos estados dos serviços). Cada pedido recebe uma referência pública `AC-...`; os UUIDs permanecem internos.

O status agregado é uma projeção dos eventos `pedido.servico.status.atualizado.v1` recebidos pelo comando `app:consume-order-service-status-updates` no `ms-orders`. Cada serviço grava esses eventos na própria outbox junto com a alteração de negócio; o tracking não altera `orders.status`. A indisponibilidade de um endpoint é apresentada apenas no estado daquele serviço e não é persistida como sucesso ou falha do pedido.

#### Estados e transições do pedido

| Status do pedido | Regra |
| :--- | :--- |
| `CREATED` | Nenhuma etapa obrigatória informou progresso. |
| `PROCESSING` | Ao menos uma etapa obrigatória informou progresso, mas ainda há etapas pendentes. |
| `COMPLETED` | Estoque reservado (`reserved`), fatura emitida (`issued`) e envio criado (`awaiting_dispatch`) ou despachado. `COMPLETED` significa pronto para despacho; não significa entrega física. |
| `FAILED` | Uma etapa obrigatória falhou, como estoque rejeitado. Não é provocado por indisponibilidade de rede. |
| `CANCELLING` | Cancelamento aceito; as compensações estão em processamento. |
| `CANCELLED` | As compensações de estoque, faturamento e shipping foram confirmadas. |
| `CANCELLATION_FAILED` | Uma compensação falhou ou o shipping rejeitou o cancelamento após o despacho; exige reconciliação manual. |

Inventory, invoicing e shipping bloqueiam a conclusão. Notification é um efeito posterior: `queued` não bloqueia `COMPLETED`. O cancelamento é aceito até o envio ser despachado; o shipping transita de `awaiting_dispatch` para `shipped` em `POST /api/orders/{id}/dispatch`. A compensação libera o estoque reservado, cancela a fatura e o envio ainda não despachado e cancela a notificação pendente. Se o cancelamento concorrer com o despacho, a resposta do shipping prevalece e uma compensação incompleta fica explícita em `CANCELLATION_FAILED`.

`CREATED` e `PROCESSING` podem avançar para `COMPLETED` ou `FAILED`; antes do despacho, qualquer estado não cancelado pode avançar para `CANCELLING`. `CANCELLING` termina em `CANCELLED` somente após as três compensações obrigatórias, ou em `CANCELLATION_FAILED` se uma delas não puder ser concluída. Eventos duplicados são processados uma vez e eventos mais antigos não substituem um estado mais recente. A interface consulta o pedido selecionado e os quatro pedidos recentes a cada 15 segundos.

Exemplo de criação:

```json
{
  "client_id": "c0a80101-0000-4000-8000-000000000001",
  "items": [
    {
      "product_id": "c0a80101-0000-4000-8000-000000000002",
      "product_name": "Teclado mecânico",
      "quantity": 2,
      "unit_price": "50.00"
    }
  ]
}
```

O comando pode ser executado no container com:

```bash
docker compose exec app php artisan app:publish-outbox-events
```

### 2. Processamento de Eventos
O RabbitMQ distribui a mensagem para as filas apropriadas baseadas nos *Routing Keys* e *Bindings*.

-   **ms-inventory**: Consome o evento para reservar/baixar o estoque.
-   **ms-shipping**: Consome o evento para iniciar o processo de expedição.
-   **ms-invoicing**: Consome o evento e registra uma fatura local.
-   **ms-notification**: Consome o evento e registra uma notificação pendente.

Os consumidores de negócio usam filas próprias, separadas das filas de health-check RPC:

```bash
docker compose -f ms-inventory/docker-compose.yml exec app php artisan app:consume-order-created
docker compose -f ms-shipping/docker-compose.yml exec app php artisan app:consume-order-created
docker compose -f ms-invoicing/docker-compose.yml exec app php artisan app:consume-order-created
docker compose -f ms-notification/docker-compose.yml exec app php artisan app:consume-order-created
```

Execute também o consumidor de cancelamentos de cada serviço:

```bash
docker compose -f ms-inventory/docker-compose.yml exec app php artisan app:consume-order-cancelled
docker compose -f ms-shipping/docker-compose.yml exec app php artisan app:consume-order-cancelled
docker compose -f ms-invoicing/docker-compose.yml exec app php artisan app:consume-order-cancelled
docker compose -f ms-notification/docker-compose.yml exec app php artisan app:consume-order-cancelled
```

No `ms-orders`, mantenha ativo o projetor de status:

```bash
docker compose -f ms-orders/docker-compose.yml exec app php artisan app:consume-order-service-status-updates
```

Os consumidores publicam automaticamente os eventos pendentes da outbox de status após processar mensagens. Se o RabbitMQ estiver indisponível, eles permanecem na outbox e podem ser reenviados com `php artisan app:publish-order-status-events` no serviço correspondente.

#### Retry, dead-letter e replay

Falhas transitórias de consumo são tentadas novamente após 1, 5 e 15 segundos.
Payloads inválidos e erros permanentes vão para a fila `<fila>.dead`; os erros
de consumo e tentativas também são registrados em `dead_letter_events`, sem
incluir o payload nos logs. Os tipos `no_route`, `broker_nack`,
`broker_connection`, `permanent_handler` e `transient_handler` diferenciam as
falhas no log. Publicações da outbox que não chegam a uma fila permanecem
pendentes até a rota ser corrigida.

Execute os comandos no serviço que possui a fila ou outbox do evento:

```bash
docker compose -f ms-shipping/docker-compose.yml exec app php artisan app:events:inspect UUID_DO_EVENTO
docker compose -f ms-shipping/docker-compose.yml exec app php artisan app:events:replay UUID_DO_EVENTO
```

`inspect` exibe apenas metadados. `replay` publica a mensagem com confirmação
do broker antes de registrar o replay; os consumidores mantêm idempotência para
evitar repetir efeitos de negócio.

O inventory reserva os itens do pedido. O invoicing registra uma fatura local. O notification grava uma notificação pendente; o contrato atual contém `cliente_id`, mas não endereço de e-mail, então o envio externo ainda não é realizado. A central web consulta `GET /api/notifications` e marca avisos como lidos por `PATCH /api/notifications/{id}/read` no `ms-notification`. Cada serviço disponibiliza `GET /api/orders/{id}/status`; o tracking agrega essas leituras para exibição, enquanto o status persistido do pedido vem exclusivamente dos eventos projetados pelo `ms-orders`.

### 3. Health Check (RPC Pattern)
Para garantir que a comunicação está funcionando, existe um mecanismo de Health Check via RPC (Request-Reply):

-   **ms-orders** envia uma mensagem de "ping" para os outros serviços via RabbitMQ.
-   Cada serviço (`inventory`, `shipping`, etc.) consome a mensagem e responde "pong" (com status e timestamp).
-   **ms-orders** recebe a resposta e confirma a saúde da rede.

---

## 🚀 Como Executar

O projeto utiliza **make** para orquestrar os comandos do Docker Compose.

### Pré-requisitos
-   Docker e Docker Compose
-   Make (Opcional, mas recomendado)
-   PHP 8.1+ (para rodar scripts locais se necessário)

### Comandos Principais

1.  **Subir todo o ambiente**:
    ```bash
    make start-services
    ```
    *Isso iniciará a infraestrutura (RabbitMQ) e todos os 5 microserviços.*

2.  **Executar Smoke Test (Validação)**:
    ```bash
    make smoke-test
    ```
    *Este comando executa um teste ponta-a-ponta de conectividade:*
    -   Verifica se os containers estão rodando.
    -   Envia pings RPC do `ms-orders` para todos os outros serviços.
    -   Envia pings RPC de todos os serviços de volta para o `ms-orders`.

3.  **Parar o ambiente**:
    ```bash
    make stop-services
    ```

4.  **Ver Logs**:
    ```bash
    make logs-orders
    make logs-inventory
    # ... (veja o Makefile para mais opções)
    ```

## 📂 Estrutura de Diretórios

```
acme_pedidos/
├── acme_infra/         # Docker Compose do RabbitMQ e Rede
├── ms-orders/          # Serviço de Pedidos (Laravel)
├── ms-inventory/       # Serviço de Estoque (Laravel)
├── ms-shipping/        # Serviço de Expedição (Laravel)
├── ms-invoicing/       # Serviço de Fiscal (Laravel)
├── ms-notification/    # Serviço de Notificação (Laravel)
├── ms_event_contracts/ # Contratos/Schemas de eventos (Shared Lib)
└── Makefile            # Orquestrador de comandos
```
