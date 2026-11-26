# Déploiement de ComptaPro

Ce guide s'adresse à la personne qui installe ComptaPro sur un serveur de production : il décrit les
composants, la configuration, la mise en ligne, les tâches de fond et les points de sécurité.
Pour un poste de développement, voir le [README](../README.md).

## 1. Architecture d'exécution

| Composant | Rôle | En production |
|---|---|---|
| Interface (React, Vite) | fichiers statiques de `frontend/dist` | servis par Nginx |
| API (Laravel 13, PHP 8.4) | `backend/public/index.php` | PHP-FPM derrière Nginx, même domaine que l'interface |
| Base de données | MySQL 8.4 (ou PostgreSQL 16) | sauvegardée chaque jour |
| Redis | cache, files d'attente, sessions | non exposé sur Internet |
| Travailleur de file d'attente | imports, lecture OCR | `php artisan queue:work` (supervisé) |
| Planificateur | rappels quotidiens des tâches | `php artisan schedule:run` chaque minute (cron) |
| Stockage des fichiers | documents comptables, imports | disque privé `storage/app/private` ou S3 / MinIO |
| Messagerie | e-mails de notification | serveur SMTP du cabinet ou service transactionnel |
| OCR | lecture des pièces | `pdftotext` (poppler-utils) et `tesseract` installés sur le serveur |

L'interface et l'API doivent être servies **sous le même domaine** : l'authentification Sanctum passe
par un cookie de session (pas de jeton dans le navigateur).

## 2. Prérequis du serveur

- PHP **8.4.1 ou plus** (exigé par les versions corrigées de Symfony) avec les extensions `pdo_mysql` (ou `pdo_pgsql`), `bcmath`, `intl`, `mbstring`, `zip`, `gd`,
  `fileinfo`, `opcache`, `pcntl`, `redis`.
- Composer 2, Node 22 (uniquement pour construire l'interface).
- `poppler-utils` (`pdftotext`) ; `tesseract-ocr` avec les langues `fra` et `ara` pour les images scannées.
- Nginx, MySQL 8.4, Redis 7.

L'image `docker/php/Dockerfile` contient tout ce qui précède et sert de référence.

## 3. Configuration (`backend/.env`)

Partir de `backend/.env.example`. Valeurs à fixer en production :

| Variable | Valeur | Pourquoi |
|---|---|---|
| `APP_ENV` | `production` | désactive les outils de développement |
| `APP_DEBUG` | `false` | **obligatoire** : sinon les erreurs exposent la configuration |
| `APP_KEY` | `php artisan key:generate` | chiffrement des sessions et cookies |
| `APP_URL` | `https://compta.mon-cabinet.tn` | adresse publique |
| `FRONTEND_URL` | même valeur que `APP_URL` | liens des e-mails de notification |
| `SANCTUM_STATEFUL_DOMAINS` | `compta.mon-cabinet.tn` | domaines autorisés pour le cookie de session |
| `SESSION_DOMAIN` | `compta.mon-cabinet.tn` | |
| `SESSION_SECURE_COOKIE` | `true` | cookie transmis uniquement en HTTPS |
| `SESSION_DRIVER` | `redis` | |
| `DB_*` | base dédiée, utilisateur sans droits d'administration | |
| `QUEUE_CONNECTION`, `CACHE_STORE` | `redis` | |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | serveur SMTP | notifications par e-mail |
| `DOCUMENTS_DISQUE` | `local` (ou `s3`) | stockage des pièces ; jamais un disque public |
| `DOCUMENTS_PDFTOTEXT` | `/usr/bin/pdftotext` | lecture des PDF numériques |
| `DOCUMENTS_TESSERACT` | `/usr/bin/tesseract` | lecture des images ; vide = désactivée |
| `DOCUMENTS_TESSERACT_LANGUES` | `fra+ara` | |
| `DOCUMENTS_TAILLE_MAX_KO` | `20480` | à aligner avec `client_max_body_size` (Nginx) et `upload_max_filesize` (PHP) |

Ne jamais déposer le fichier `.env` dans un dépôt de code ni dans une sauvegarde non chiffrée.

## 4. Mise en ligne

```bash
# 1. Code et dépendances
cd backend
composer install --no-dev --optimize-autoloader
php artisan key:generate          # première installation uniquement

# 2. Base de données
php artisan migrate --force
php artisan db:seed --class=RolesSeeder --force   # rôles et permissions ; NE PAS lancer les seeders de démonstration

# 3. Caches de production
php artisan config:cache
php artisan route:cache
php artisan event:cache

# 4. Interface
cd ../frontend
npm ci
npm run build                     # produit frontend/dist, servi par Nginx

# 5. Redémarrer les travailleurs après chaque mise à jour
php artisan queue:restart
```

Les seeders `Demo*` créent des comptes au mot de passe connu (`password`) : **ils ne doivent jamais être
exécutés en production**. Le premier administrateur se crée avec `php artisan tinker` ou un seeder dédié
au cabinet, avec un mot de passe fort.

Exemple Nginx (même domaine pour l'interface et l'API) : voir `docker/nginx/default.conf`. Ajouter en
production le HTTPS (certificat Let's Encrypt), `client_max_body_size 25m;` et les en-têtes
`Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`,
`Referrer-Policy: strict-origin-when-cross-origin`.

## 5. Tâches de fond

### Travailleur de file d'attente

Supervisor (ou systemd), un ou deux processus :

```ini
[program:comptapro-queue]
command=php /var/www/backend/artisan queue:work redis --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
numprocs=2
process_name=%(program_name)s_%(process_num)02d
```

### Planificateur

Une seule ligne de cron pour l'utilisateur du serveur web :

```cron
* * * * * cd /var/www/backend && php artisan schedule:run >> /dev/null 2>&1
```

Tâches planifiées : `taches:rappels` (chaque jour à 8 h, rappel des tâches à échéance ou en retard).
En Docker, le service `scheduler` exécute `php artisan schedule:work`.

## 6. Sauvegardes

- Base de données : sauvegarde quotidienne (`mysqldump --single-transaction`), conservée 30 jours,
  copiée hors du serveur et chiffrée.
- Pièces comptables : `backend/storage/app/private/documents` (ou le compartiment S3), même rythme.
- Tester une restauration complète au moins une fois par trimestre.

Les données comptables sont soumises aux délais de conservation légaux (10 ans en Tunisie) : la
politique de purge des sauvegardes doit en tenir compte.

## 7. Sécurité : points vérifiés et réglages à faire

Vérifié dans le code (revue de la phase 12b) :

- **Cloisonnement** : chaque requête est limitée au cabinet de l'utilisateur et aux dossiers qui lui
  sont affectés ; un compte client n'accède qu'au portail (toute autre route renvoie 403).
- **Écritures validées** immuables ; correction par contrepassation uniquement.
- **Connexion** limitée en nombre de tentatives ; API d'intégration limitée à 60 requêtes par minute.
- **Clés d'API** : seule l'empreinte SHA-256 est conservée ; une clé révoquée est refusée.
- **Fichiers déposés** : types et taille contrôlés, stockés hors de la racine web, servis uniquement
  par l'API après contrôle d'accès ; doublons détectés par empreinte.
- **Requêtes SQL** : paramètres liés ; les fragments SQL bruts n'utilisent que des valeurs internes.
- **Interface** : aucun HTML injecté (`dangerouslySetInnerHTML` absent).
- **Dépendances** : `npm audit` sans vulnérabilité connue. `composer audit` signale 8 avis sur les
  composants Symfony 8.0 (`http-foundation` — dont une ReDoS de gravité élevée —, `http-kernel`, `mime`,
  `routing`). Ils sont corrigés en Symfony 8.1, qui exige **PHP 8.4.1 ou plus** (le poste de
  développement est en 8.4.0). **Avant la mise en production** : installer PHP ≥ 8.4.1, puis
  `composer update "symfony/*" --with-all-dependencies`, relancer `composer audit` et la suite de tests.
  À relancer à chaque mise à jour.
- **OCR** : 100 % local, aucun document n'est envoyé à un service externe.

À faire à l'installation :

- HTTPS obligatoire, `SESSION_SECURE_COOKIE=true`, `APP_DEBUG=false`.
- Pare-feu : seuls les ports 80 / 443 ouverts ; MySQL et Redis accessibles uniquement en local.
- Mots de passe forts pour MySQL, Redis (`requirepass`) et le compte SMTP.
- Mises à jour du système et de PHP appliquées régulièrement.
- Surveillance du journal `storage/logs/laravel.log` et de l'écran « Suivi des erreurs ».

## 8. Points en attente (hors de ce guide)

- Formats officiels de dépôt : télédéclaration DM, fichier « graver » de la déclaration employeur,
  e-liasse XML, télédéclaration CNSS. Il faut les cahiers des charges officiels pour les produire.
- Valeurs de départ à faire valider par un expert-comptable : [SEEDS_A_VERIFIER.md](SEEDS_A_VERIFIER.md).
