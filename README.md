# Gribouillon

Notes collaboratives (texte et tableau blanc) et checklists partagées par lien — https://gribouillon.fr

**Stack** : PHP 8.3 · Symfony 7.2 · Doctrine ORM 3 · MariaDB 10.11 · nginx · Docker Compose (Traefik en prod)

## Structure

```
.
├── app/                  # Application Symfony
│   ├── src/              # Controller, Entity, Repository, Service, Form, EventListener
│   ├── templates/        # Twig (dashboard, note, checklist, security, admin, emails)
│   ├── migrations/       # Migrations Doctrine
│   └── .env              # Valeurs par défaut (dev) — versionné, sans secret
├── docker/               # Dockerfile PHP-FPM + conf nginx
├── compose.yaml          # Services communs (php, nginx, mariadb)
├── compose.override.yaml # Dev : ports locaux + Mailpit (chargé automatiquement)
├── compose.prod.yaml     # Prod : labels Traefik / HTTPS
└── Makefile
```

## Développement local

Prérequis : Docker Desktop et `make`.

```bash
git clone git@github.com:alexlepoutre/gribouillon.git && cd gribouillon
make install
```

- App : http://localhost:8090
- Mails capturés (Mailpit) : http://localhost:8035
- MariaDB : `localhost:3317` (tableaublanc / tableaublanc)

Ports modifiables via un `.env` racine (voir `.env.example`).

Commandes utiles (`make help`) :

| Commande | Rôle |
|---|---|
| `make up` / `make down` | Démarrer / arrêter |
| `make sh` | Shell dans le conteneur PHP |
| `make console c="debug:router"` | Console Symfony |
| `make composer c="require foo/bar"` | Composer |
| `make migration` | Générer une migration après modification d'une entité |
| `make migrate` | Jouer les migrations |
| `make logs` | Logs des conteneurs |

> Le schéma de base est géré **uniquement par migrations** : après toute modification d'entité, `make migration`, relire le fichier généré, puis `make migrate`.

## Configuration

| Fichier | Versionné | Contenu |
|---|---|---|
| `app/.env` | oui | Défauts de dev, aucun secret |
| `app/.env.local` | **non** | Surcharges locales / **secrets de prod** (modèle : `app/.env.local.example`) |
| `.env` (racine) | **non** | Variables Docker Compose (modèle : `.env.example`) |

Variables : `APP_SECRET`, `DATABASE_URL`, `DEFAULT_URI`, `MAILER_DSN` (`null://null` = pas d'envoi, le lien d'invitation reste copiable), `MAILER_FROM`, `MAILER_FROM_NAME`.

## Production

Serveur : `/home/ubuntu/tableaublanc`, derrière le Traefik partagé du VPS (réseau `traefik-network`).

Le `.env` racine du serveur contient `COMPOSE_FILE=compose.yaml:compose.prod.yaml` (le fichier override de dev n'est donc jamais chargé) et les mots de passe MariaDB ; `app/.env.local` contient les secrets Symfony.

Déploiement :

```bash
ssh vpsperso 'cd ~/tableaublanc && ./deploy.sh'
```

`deploy.sh` fait : `git pull`, rebuild des conteneurs, `composer install --no-dev`, migrations,
cache, puis vérifie que `/login` répond 200. Une sauvegarde de la base avant une migration
risquée : `docker exec tableaublanc_db sh -c 'mariadb-dump -uroot -p"$MYSQL_ROOT_PASSWORD" tableaublanc' | gzip > ~/backups/…sql.gz`.

## Apps mobiles

Les apps iOS et Android (Capacitor) sont dans [`mobile/`](mobile/README.md).
