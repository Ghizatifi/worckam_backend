# Worckam API — Backend Laravel

API REST pour l'application Flutter Worckam.

## Stack

- Laravel 12
- PHP 8.2+
- Sanctum (API tokens)
- SQLite / MySQL

## Installation

```bash
cd worckam_backend
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed --class=WorckamDemoSeeder
php artisan serve
```

API : `http://localhost:8000/api`

## Endpoints

### Public

| Method | Path | Description |
|--------|------|-------------|
| POST | `/api/auth/send-otp` | Envoyer OTP (`phone`) |
| POST | `/api/auth/verify` | Vérifier OTP + créer session (`phone`, `code`, `password`, `name?`, `role?`) |
| GET | `/api/professions` | Liste des métiers |
| POST | `/api/workers/search` | Recherche workers (`profession_id`, `latitude?`, `longitude?`) |
| GET | `/api/workers/{id}` | Détail worker |

### Protégé (header: `Authorization: Bearer {token}`)

| Method | Path | Description |
|--------|------|-------------|
| POST | `/api/auth/logout` | Déconnexion |
| GET | `/api/profile` | Profil utilisateur |
| PUT | `/api/profile` | Mettre à jour profil |
| POST | `/api/requests` | Créer une demande |
| GET | `/api/requests` | Mes demandes |
| GET | `/api/requests/{id}` | Détail demande |
| POST | `/api/requests/{id}/cancel` | Annuler (client) |
| POST | `/api/requests/{id}/accept` | Accepter (worker) |
| POST | `/api/requests/{id}/reject` | Refuser (worker) |
| POST | `/api/requests/{id}/complete` | Terminer (worker) |
| POST | `/api/worker/update-location` | Mettre à jour position |
| POST | `/api/worker/visibility` | Activer/désactiver visibilité |

## Comptes démo

| Téléphone | Mot de passe | Rôle |
|-----------|--------------|------|
| 966501234501 | password | customer |
| 966501234510 | password | worker |

En local, le code OTP est toujours `1234`.
