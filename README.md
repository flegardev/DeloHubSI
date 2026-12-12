# DeloHubSI

A Slovenian job marketplace built with Laravel, Vue, PostgreSQL, Redis and Elasticsearch.

[Engineering case study](https://flegardev-portfolio.vercel.app/work/delohub-si) · [Architecture](docs/architecture.md) · [FlegarDev portfolio](https://flegardev-portfolio.vercel.app/)

## Project status

The API owns candidate, employer and administrator permissions, including access to résumés. The repository’s CI and recovery rehearsal cover isolated services. Hosted staging still needs its own worker, mail, storage and recovery checks.

Source entry points are organized in `backend`, `frontend`, `docs`. See [security reporting](SECURITY.md) for sensitive findings.

A full-stack Slovenian employment and career matching platform built with Vue 3, Laravel REST API, PostgreSQL, and Docker Compose, featuring regional taxonomy search, candidate portals, employer analytics, and admin moderation workflows.

![DeloHub SI Homepage](./docs/screenshots/home-desktop.png)

## Overview

**DeloHub SI** is an employment marketplace and career discovery platform tailored to the Slovenian labor market. It connects job seekers with employers across Slovenian statistical regions and municipalities.

The architecture comprises a Laravel API backend coupled with a reactive Vue 3 Single Page Application (SPA). The platform delivers faceted job filtering by region, industry, and education level, candidate application management, employer job posting pipelines, and administrative platform governance.

## Features

- **Faceted Job Search & Regional Filtering**: Browse opportunities filtered by Slovenian municipalities, work arrangements (remote, hybrid, on-site), job types, and education tiers.
- **Candidate Career Portal**: Build candidate profiles, manage CVs, track application statuses, and bookmark job listings.
- **Employer Operations & Analytics**: Post job vacancies, manage candidate applicant funnels, and view engagement metrics.
- **Administrative Governance**: Review posted listings, moderate employer accounts, and inspect platform activity logs.
- **Slovenian Regional Taxonomy**: Database mappings covering Slovenian statistical regions and municipalities.
- **Sanctum Authentication**: Token and session authentication via Laravel Sanctum with policy-based authorization.
- **Quality Assurance**: Unit and feature test suites utilizing PHPUnit, Vitest, and Playwright.

## Screenshots

| Candidate Dashboard | Employer Analytics | Admin Operations |
|:---:|:---:|:---:|
| ![Candidate Dashboard](./docs/screenshots/candidate-dashboard.png) | ![Employer Analytics](./docs/screenshots/employer-analytics.png) | ![Admin Operations](./docs/screenshots/admin-operations.png) |

| Career Job Listings | Job Detail & Apply | Mobile Responsive UI |
|:---:|:---:|:---:|
| ![Career Jobs](./docs/screenshots/career-jobs.png) | ![Job Detail](./docs/screenshots/job-detail.png) | ![Mobile UI](./docs/screenshots/home-mobile.png) |

## Tech Stack

### Frontend (`/frontend`)
- **Framework**: Vue 3 (Composition API, `<script setup>`), Vite
- **State & Routing**: Pinia, Vue Router, Vue I18n
- **Styling**: Tailwind CSS, PostCSS
- **Testing & Quality**: Vitest, Playwright E2E, ESLint, Prettier, Vue-TSC

### Backend (`/backend`)
- **Framework**: Laravel 13, PHP 8.5+
- **Authentication**: Laravel Sanctum
- **Database & Messaging**: PostgreSQL 16, AMQP / RabbitMQ
- **Quality & Static Analysis**: PHPUnit, Laravel Pint, PHPStan

### DevOps & Infrastructure
- Docker, Docker Compose (`compose.yaml`, `compose.production.yaml`), Nginx, PHP-FPM

## Project Structure

```text
DeloHubSI/
├── backend/                    # Laravel REST API application
│   ├── app/                    # HTTP Controllers, Models, Policies, Services
│   ├── bootstrap/              # Framework bootstrapping
│   ├── config/                 # Application and service configuration
│   ├── database/               # Migrations, seeders, and regional taxonomies
│   ├── routes/                 # API and web route definitions (`routes/api.php`)
│   ├── tests/                  # PHPUnit backend feature and unit test suites
│   ├── composer.json           # PHP dependencies and automation scripts
│   └── artisan                 # Laravel CLI tool
├── frontend/                   # Vue 3 Single Page Application
│   ├── src/                    # Components, views, stores, router, locales
│   ├── e2e/                    # Playwright end-to-end tests
│   ├── package.json            # Frontend dependencies and npm scripts
│   └── vite.config.ts          # Vite build configuration
├── docs/                       # Architecture diagrams, API specs, and screenshots
│   └── screenshots/            # Production UI screen captures
├── compose.yaml                # Multi-container local development orchestration
└── compose.production.yaml     # Production container setup
```

## Installation & Quickstart

### Option 1: Docker Compose (Recommended)

1. **Clone the repository:**
   ```bash
   git clone https://github.com/flegardev/DeloHubSI.git
   cd DeloHubSI
   ```

2. **Configure environment:**
   ```bash
   cp .env.example .env
   ```

3. **Start services:**
   ```bash
   docker compose up -d
   ```

4. Access the applications:
   - **Frontend UI**: [http://localhost:5173](http://localhost:5173)
   - **Laravel API**: [http://localhost:8000](http://localhost:8000)

---

### Option 2: Local Development Setup

#### 1. Backend Setup (Laravel)

```bash
cd backend

# Install PHP dependencies
composer install

# Environment configuration
cp .env.example .env
php artisan key:generate

# Run database migrations and seeders
php artisan migrate --seed

# Start development server
php artisan serve --port=8000
```

#### 2. Frontend Setup (Vue 3)

```bash
cd frontend

# Install Node dependencies
npm install

# Start Vite development server
npm run dev
```

## Available Scripts

### Frontend Commands (`/frontend`)

| Command | Description |
|---|---|
| `npm run dev` | Starts the Vite development server with HMR |
| `npm run build` | Compiles TypeScript and builds production bundle |
| `npm test` | Runs unit tests with Vitest |
| `npm run test:e2e` | Executes end-to-end tests with Playwright |
| `npm run typecheck` | Validates Vue template and TypeScript types (`vue-tsc`) |
| `npm run lint` | Lints codebase using ESLint |

### Backend Commands (`/backend`)

| Command | Description |
|---|---|
| `composer setup` | Automated setup: install, key generation, migrations, seeding |
| `composer test` | Executes PHPUnit / Pest test suites |
| `composer lint` | Code formatting check via Laravel Pint |
| `composer analyse` | Static analysis via PHPStan |
| `composer quality` | Runs QA pipeline (lint + analyse + test) |

## Database & Taxonomies

DeloHub SI uses PostgreSQL with indexed regional mappings:

```bash
# Fresh database migration with Slovenian regional taxonomy
php artisan migrate:fresh --seed
```

## License & Portfolio Notice

Copyright (c) 2026 Tini Flegar. All rights reserved.
Published for portfolio review and technical demonstration.
