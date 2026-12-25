.PHONY: up down build logs api mobile lint fix test sync prod-build prod-up prod-down prod-logs prod-migrate cypress-test cypress-open cypress-reset

COMPOSE = docker compose

up:
	$(COMPOSE) up -d --build

down:
	$(COMPOSE) down

build:
	$(COMPOSE) build --no-cache

logs:
	$(COMPOSE) logs -f

api:
	$(COMPOSE) exec api sh

mobile:
	$(COMPOSE) exec mobile sh

lint:
	$(COMPOSE) exec mobile npm run lint

fix:
	$(COMPOSE) exec mobile npm run fix

test:
	$(COMPOSE) exec mobile npm run test
	$(COMPOSE) exec -e APP_ENV=test api php bin/console doctrine:migrations:migrate --no-interaction
	$(COMPOSE) exec -e APP_ENV=test api php bin/phpunit

sync:
	$(COMPOSE) exec mobile npx cap sync

prod-build:
	$(COMPOSE) -f docker-compose.prod.yml build

prod-up:
	$(COMPOSE) -f docker-compose.prod.yml up -d --build

prod-down:
	$(COMPOSE) -f docker-compose.prod.yml down

prod-logs:
	$(COMPOSE) -f docker-compose.prod.yml logs -f

prod-migrate:
	$(COMPOSE) -f docker-compose.prod.yml exec api php bin/console doctrine:migrations:migrate --no-interaction

# ---------------------------------------------------------------------------
# Cypress end-to-end suite
#
# Fully isolated from the development stack: own compose project, own containers,
# own network, own MySQL volume and database (petanque_cypress), own JWT keys,
# own ports (8081 API / 5174 frontend). Never reads or writes development data.
# See docs/cypress-e2e.md.
# ---------------------------------------------------------------------------

cypress-test:
	./scripts/cypress-e2e.sh run

cypress-open:
	./scripts/cypress-e2e.sh open

cypress-reset:
	./scripts/cypress-e2e.sh reset