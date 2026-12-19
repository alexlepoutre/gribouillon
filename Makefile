DC  = docker compose
PHP = $(DC) exec php
CON = $(PHP) php bin/console

.DEFAULT_GOAL := help
.PHONY: help install up down restart logs sh composer console migrate migration cc

help: ## Liste les commandes
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*?## "}{printf "  \033[36m%-12s\033[0m %s\n",$$1,$$2}'

install: up ## Premier lancement : build, dépendances, base de données
	$(PHP) composer install
	@until $(DC) exec -T mariadb mariadb-admin ping -h localhost --silent 2>/dev/null; do sleep 1; done
	$(CON) doctrine:migrations:migrate --no-interaction
	@echo "\n→ http://localhost:$${HTTP_PORT:-8090}   (mails : http://localhost:8035)"

up: ## Démarre les conteneurs
	$(DC) up -d --build

down: ## Arrête les conteneurs
	$(DC) down

restart: down up ## Redémarre

logs: ## Suit les logs
	$(DC) logs -f

sh: ## Shell dans le conteneur PHP
	$(PHP) bash

composer: ## make composer c="require foo/bar"
	$(PHP) composer $(c)

console: ## make console c="debug:router"
	$(CON) $(c)

migration: ## Génère une migration depuis les entités
	$(CON) doctrine:migrations:diff

migrate: ## Joue les migrations
	$(CON) doctrine:migrations:migrate --no-interaction

cc: ## Vide le cache Symfony
	$(CON) cache:clear
