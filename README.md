# ComptaPro

Plateforme SaaS de comptabilité pour cabinets d'expertise comptable (Tunisie) — Laravel + React.
Architecture : [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) · Mise en production : [docs/DEPLOIEMENT.md](docs/DEPLOIEMENT.md)
· Valeurs à faire valider par un expert-comptable : [docs/SEEDS_A_VERIFIER.md](docs/SEEDS_A_VERIFIER.md).

## Démarrage local (sans Docker)

Prérequis : PHP 8.4 + Composer (Herd Lite), Node 22+.

```bash
# Backend (SQLite en local)
cd backend
php artisan migrate:fresh --seed
php artisan serve            # http://localhost:8000

# Frontend
cd frontend
npm install
npm run dev                  # http://localhost:5173 (proxy /api et /sanctum vers :8000)
```

## Démarrage avec Docker (MySQL, Redis, MinIO, Mailpit)

```bash
cd frontend && npm run build && cd ..
docker compose up -d
docker compose exec php composer install
docker compose exec php php artisan migrate --seed
# Application : http://localhost:8080 · Mailpit : http://localhost:8025 · MinIO : http://localhost:9001
```

## Comptes de démonstration (local uniquement)

Définis dans `backend/database/seeders/DemoSeeder.php`.

| Email | Rôle | Dossiers visibles |
|---|---|---|
| admin@comptapro.test | admin_cabinet | les 10 |
| collaborateur@comptapro.test | collaborateur | 4 affectés |
| paie@comptapro.test | assistant_paie | 2 affectés |
| client@comptapro.test | client (portail de dépôt des pièces) | 1 affecté |

## Qualité

```bash
cd backend  && vendor/bin/pest && vendor/bin/phpstan analyse && vendor/bin/pint --test
cd frontend && npm test && npm run typecheck && npm run lint
```
