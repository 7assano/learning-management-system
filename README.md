# Learning Management System (LMS)

A scalable Learning Management System built with Laravel and React.

## Technology Stack

### Backend

- PHP
- Laravel
- Laravel Sanctum

### Frontend

- React
- TypeScript
- Vite

### Database

- MariaDB 11.4

### Infrastructure & Tools

- Docker
- Redis
- Git & GitHub

### Architecture

- Service Pattern
- Repository Pattern
- RESTful API

### Testing

- PHPUnit / Pest

## Project Structure

```text
learning-management-system/
├── backend/
├── frontend/
├── docker/
├── .gitignore
└── README.md
```

## Running Locally

Requires Docker with Docker Compose.

1. Copy `.env.example` to `.env`, and `backend/.env.example` to `backend/.env`.
2. Set `DB_PASSWORD` to the same value in both files, and set `DB_ROOT_PASSWORD` in `.env`.
3. Start the containers and prepare Laravel:

```bash
docker compose up -d --build
docker compose exec php composer install
docker compose exec php php artisan key:generate
docker compose exec php php artisan migrate
```

The application is at <http://localhost:8080>. Database tools can connect to `127.0.0.1:3307`.

Run the tests:

```bash
docker compose exec php php artisan test
```

Stop the containers with `docker compose down`. Do not add `-v`: it deletes the database volume.
