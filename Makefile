SHELL := /bin/bash

DOCKER_COMPOSE := $(shell if docker compose version >/dev/null 2>&1; then echo "docker compose"; else echo "docker-compose"; fi)

# Nome dos serviços no docker-compose.yml
ORDERS_SERVICE := app
INVENTORY_SERVICE := app
SHIPPING_SERVICE := app
INVOICING_SERVICE := app
NOTIFICATION_SERVICE := app

ORDERS_PATH := ms-orders
INVENTORY_PATH := ms-inventory
SHIPPING_PATH := ms-shipping
INVOICING_PATH := ms-invoicing
NOTIFICATION_PATH := ms-notification

# ---------------------------------
# Infraestrutura
# ---------------------------------

start-services:
	cd acme_infra && $(DOCKER_COMPOSE) up -d
	cd ms-inventory && $(DOCKER_COMPOSE) up -d
	cd ms-orders && $(DOCKER_COMPOSE) up -d
	cd ms-shipping && $(DOCKER_COMPOSE) up -d
	cd ms-invoicing && $(DOCKER_COMPOSE) up -d
	cd ms-notification && $(DOCKER_COMPOSE) up -d

stop-services:
	cd acme_infra && $(DOCKER_COMPOSE) down
	cd ms-inventory && $(DOCKER_COMPOSE) down
	cd ms-orders && $(DOCKER_COMPOSE) down
	cd ms-shipping && $(DOCKER_COMPOSE) down
	cd ms-invoicing && $(DOCKER_COMPOSE) down
	cd ms-notification && $(DOCKER_COMPOSE) down

# ---------------------------------
# Ping manual
# ---------------------------------

ping-consume-orders-to-inventory:
	cd ms-orders && $(DOCKER_COMPOSE) exec $(ORDERS_SERVICE) php artisan health:consume-inventory

ping-consume-inventory-to-orders:
	cd ms-inventory && $(DOCKER_COMPOSE) exec $(INVENTORY_SERVICE) php artisan health:consume-orders

# ---------------------------------
# Healthcheck
# ---------------------------------

health-orders:
	cd ms-orders && $(DOCKER_COMPOSE) exec $(ORDERS_SERVICE) php artisan health:inventory

health-inventory:
	cd ms-inventory && $(DOCKER_COMPOSE) exec $(INVENTORY_SERVICE) php artisan health:orders

# ---------------------------------
# Logs rápidos
# ---------------------------------

logs-orders:
	cd ms-orders && $(DOCKER_COMPOSE) logs -f

logs-inventory:
	cd ms-inventory && $(DOCKER_COMPOSE) logs -f

# ---------------------------------
# Shell interativo no container (BASH)
# ---------------------------------

# Uso:
# make shell SERVICE=orders
# make shell SERVICE=inventory
# make shell SERVICE=infra
# make shell SERVICE=orders CONTAINER=app

SERVICE ?= orders
CONTAINER ?= app

shell:
	@case "$(SERVICE)" in \
		orders) \
			cd ms-orders && $(DOCKER_COMPOSE) exec -it $(CONTAINER) bash ;; \
		inventory) \
			cd ms-inventory && $(DOCKER_COMPOSE) exec -it $(CONTAINER) bash ;; \
		infra) \
			cd acme_infra && $(DOCKER_COMPOSE) exec -it rabbitmq bash ;; \
		*) \
			echo "Serviço inválido."; \
			echo "Use: SERVICE=orders | inventory | infra | shipping | invoicing | notification"; \
			exit 1 ;; \
	esac

# ---------------------------------
# Diagnóstico de Rede
# ---------------------------------

NETWORK ?= acme_network

networks:
	@echo "📡 Listando redes Docker..."
	@docker network ls

network-inspect:
	@echo "🔎 Inspecionando rede $(NETWORK)..."
	@docker network inspect $(NETWORK)

# ---------------------------------
# Smoke Test Simplificado
# ---------------------------------
smoke-test:
	@echo "🚀 Iniciando smoke test do laboratório..."
	@echo "🔄 Iniciando consumer Inventory (background)..."
	@cd $(INVENTORY_PATH) && $(DOCKER_COMPOSE) exec -d $(INVENTORY_SERVICE) php artisan health:consume-orders
	@echo "🔄 Iniciando consumer Shipping (background)..."
	@cd $(SHIPPING_PATH) && $(DOCKER_COMPOSE) exec -d $(SHIPPING_SERVICE) php artisan health:consume-orders
	@echo "🔄 Iniciando consumer Invoicing (background)..."
	@cd $(INVOICING_PATH) && $(DOCKER_COMPOSE) exec -d $(INVOICING_SERVICE) php artisan health:consume-orders
	@echo "🔄 Iniciando consumer Notification (background)..."
	@cd $(NOTIFICATION_PATH) && $(DOCKER_COMPOSE) exec -d $(NOTIFICATION_SERVICE) php artisan health:consume-orders
	@sleep 5
	@echo "🔍 Testando health Orders -> Inventory..."
	@cd $(ORDERS_PATH) && $(DOCKER_COMPOSE) exec $(ORDERS_SERVICE) php artisan health:inventory
	@echo "🔍 Testando health Orders -> Shipping..."
	@cd $(ORDERS_PATH) && $(DOCKER_COMPOSE) exec $(ORDERS_SERVICE) php artisan health:shipping
	@echo "🔍 Testando health Orders -> Invoicing..."
	@cd $(ORDERS_PATH) && $(DOCKER_COMPOSE) exec $(ORDERS_SERVICE) php artisan health:invoicing
	@echo "🔍 Testando health Orders -> Notification..."
	@cd $(ORDERS_PATH) && $(DOCKER_COMPOSE) exec $(ORDERS_SERVICE) php artisan health:notification
	@echo "---------------------------------------------------"
	@echo "🔄 Iniciando consumer Orders (background)..."
	@cd $(ORDERS_PATH) && $(DOCKER_COMPOSE) exec -d $(ORDERS_SERVICE) php artisan health:consume-inventory
	@sleep 5
	@echo "🔍 Testando health Inventory -> Orders..."
	@cd $(INVENTORY_PATH) && $(DOCKER_COMPOSE) exec $(INVENTORY_SERVICE) php artisan health:orders
	@echo "✅ Smoke test finalizado com sucesso!"
