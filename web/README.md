# Acme Pedidos Web

Interface React + TypeScript para o fluxo de pedidos, clientes e produtos.

## Desenvolvimento

```bash
make web-install
make web-dev
```

O Vite inicia em `http://localhost:5173`.

## Estado desta etapa

O cadastro de clientes está conectado à API do `ms-orders`: lista, criação,
edição, arquivamento e reativação usam `/api/clients`. A API deve estar acessível
em `http://localhost:8990`; o proxy do Vite encaminha `/api` para esse serviço.

Pedidos e produtos continuam como prévia local, em memória da sessão, e ainda
não são enviados às APIs. A timeline mostra as etapas como aguardando e só deve
avançar quando a integração de eventos confirmar o processamento.

Rotas disponíveis: `/visao-geral`, `/pedidos`, `/pedidos/novo`, `/clientes`,
`/produtos`, `/expedicao` e `/notificacoes`.

## Verificações

```bash
npm run lint
npm run typecheck
npm test
npm run build
```
