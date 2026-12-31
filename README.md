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
- Tailwind CSS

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
- Vitest and Testing Library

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

Requirements:

- Docker with Docker Compose v2. On Windows and macOS, Docker Desktop includes both.
- Free ports 8080 (application) and 3307 (database). Both are open to this computer only.

1. Copy `.env.example` to `.env`, and `backend/.env.example` to `backend/.env`.
2. Set `DB_PASSWORD` to the same value in both files, and set `DB_ROOT_PASSWORD` in `.env`.
3. Start the containers and prepare Laravel:

```bash
docker compose up -d --build
docker compose exec php composer install
docker compose exec php php artisan key:generate
docker compose exec php php artisan migrate
docker compose exec php php artisan db:seed --class=RoleSeeder
```

`RoleSeeder` adds the `admin`, `instructor` and `student` roles. Registration fails without them. It is safe to run again, so run it on every deployment.

The application is at <http://localhost:8080>. Database tools can connect to `127.0.0.1:3307`.

### PHP Packages

The containers keep PHP packages in a Docker volume (`lms_vendor`), not in `backend/vendor`. Reading thousands of small files from a Windows folder made each request take more than a second. Your own code stays in `backend/`, and changes appear within a few seconds without a restart.

Run Composer in the container, and install again whenever `composer.lock` changes, for example after pulling:

```bash
docker compose exec php composer install
```

Editors read `backend/vendor` for code completion. The containers do not use that copy. To create or refresh it:

```bash
docker compose cp php:/var/www/html/vendor backend
```

### Create the First Admin

People who register in the application always become students. Creating an admin is a separate step for whoever runs the server, done once per installation:

```bash
docker compose exec php php artisan app:create-admin
```

The command asks for an email, a name and a password of at least 12 characters. It needs an interactive terminal and does not accept the password as an option, so do not add it to setup or deployment scripts.

If the email already has an account, the command shows it and asks before making it an admin. Emails are not verified, so first make sure the account belongs to the right person.

After that, admins give roles to others through the API. If no admin can log in any more, add one with:

```bash
docker compose exec php php artisan app:create-admin --force
```

`--force` only allows adding an admin when one exists. It still asks for confirmation, and existing admins keep their role.

### Run the Tests


```bash
docker compose exec php php artisan test
```

This uses an in-memory SQLite database and skips the tests that need real row locks. GitHub Actions runs every test on MariaDB 11.4 for each pull request.

### Run the Frontend

The frontend runs on your computer, not in Docker. It needs Node.js 22.22.2 or later in the 22 series; `frontend/.nvmrc` has the version that GitHub Actions uses. Start the containers first, then:

```bash
cd frontend
npm ci
npm run dev
```

Open <http://localhost:5173>. Use this exact address: login does not work from `127.0.0.1:5173` or another port, so the server stops with an error if port 5173 is in use.

The development server passes `/api` and `/sanctum` to Laravel at `http://localhost:8080`. To use another Laravel server, set the `API_PROXY_TARGET` environment variable before `npm run dev`.

GitHub Actions runs these checks for each pull request:

```bash
npm run lint
npm run format:check
npm run typecheck
npm test
npm run build
```

`npm run format` fixes the formatting.

### Frontend Structure

```text
frontend/src/
├── api/          requests, CSRF and errors
├── app/          routes, layout and query settings
├── components/   shared by several pages
├── features/     one folder per part of the application, such as auth
├── locales/      texts and error messages
├── pages/        pages that belong to no feature
└── test/         test setup and the mock server
```

A page gets server data through a TanStack Query hook, which calls the client in `src/api`. ESLint does not allow `fetch` anywhere else.

Imports go one way: `app` uses `features` and `pages`, and those use `components`, `locales` and `api`. Other features take only two things from `features/auth`. One is the session in `session.ts`, the one place that knows who is logged in. It drops the data of the previous user when that changes. The other is `returnHere` in `authNavigation.ts`, for links that bring users back after they log in.

All tabs of a browser share one session, so an old tab can still show a user after somebody else has logged in. That is why `src/api` sends the shown user with every request, as `X-User-Id`: the ID, or `guest`. When the session belongs to another user, the API answers 409 `user_changed` and does nothing. `EnsureSameUser` checks this on every API route except login, registration and `GET /auth/me`. The header never says who the user is or what they may do: only the session does. Other clients can leave it out. When a request is for one certain user, such as a change or a query with the user in its key, pass that user's ID as `userId`.

Lesson text is Markdown that instructors wrote, so never trust it. Show it only with `components/Markdown`, and check addresses from users with `components/safeUrl`.

Texts live in `src/locales/ar.json`. Every error code of the API needs a text there, under `errors`.

For right-to-left and left-to-right languages to share one layout, use Tailwind's logical classes, such as `ms-4` and `text-start`, instead of `ml-4` and `text-left`.

### Stop the Containers

Use `docker compose down`. Do not add `-v`: it deletes the volumes, including the database.
