# Acme Pedidos Web

Interface React + TypeScript para o fluxo de pedidos, clientes e produtos.

## Desenvolvimento

```bash
make web-install
make web-dev
```

O Vite inicia em `http://localhost:5173`.

## Estado desta etapa

Os cadastros de clientes e produtos estão conectados às APIs: clientes usam
`/api/clients` no `ms-orders` (`http://localhost:8990`), e produtos usam
`/api/products` no `ms-inventory` (`http://localhost:8989`). O proxy do Vite
encaminha cada rota ao serviço correspondente.

A central de notificações usa `GET /api/notifications` e
`PATCH /api/notifications/{id}/read` no `ms-notification`
(`http://localhost:8993`). O proxy do Vite encaminha essas rotas; em outros
ambientes, configure `VITE_NOTIFICATION_API_BASE_URL` para a base da API de
notificações.

Expedições usam `GET /api/shipments` e `POST /api/orders/{id}/dispatch` no
`ms-shipping` (`http://localhost:8994`). O proxy do Vite encaminha essas rotas;
em outros ambientes, configure `VITE_SHIPPING_API_BASE_URL` para a base da API
de expedição.

Clientes e produtos são persistidos pelas APIs. Pedidos continuam como prévia
local, em memória da sessão, e ainda não são enviados à API. A timeline mostra
as etapas como aguardando e só deve avançar quando a integração de eventos
confirmar o processamento.

Rotas disponíveis: `/visao-geral`, `/pedidos`, `/pedidos/novo`, `/clientes`,
`/produtos`, `/expedicao` e `/notificacoes`.

## Verificações

```bash
npm run lint
npm run typecheck
npm test
npm run build
```
