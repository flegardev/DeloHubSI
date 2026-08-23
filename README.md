# DeloHubSI

Slovenian job marketplace platform built with Symfony 7, Vue 3, Elasticsearch, PostgreSQL, Redis, and Docker Compose.

![DeloHubSI Desktop Showcase](docs/screenshots/home-desktop.png)

## Overview

**DeloHubSI** is a full-stack job marketplace application engineered for the Slovenian employment market. Built with Symfony 7 (PHP 8.2 API) and Vue 3 (TypeScript), it features high-performance job searching via Elasticsearch 8, applicant resume submissions, employer job posting portals, application candidate status tracking, company analytics dashboards, and Redis-backed background queue processing.

## Architecture

```mermaid
flowchart TD
    VueFrontend["Vue 3 + TypeScript Single Page App"]
    SymfonyAPI["Symfony 7 REST API (PHP 8.2)"]
    ElasticSearch["Elasticsearch 8 (Full-Text Job Index)"]
    Postgres[(PostgreSQL 16 Database)]
    Redis[("Redis 7 (Session & Queue Cache)")]

    VueFrontend -->|REST / JSON API| SymfonyAPI
    SymfonyAPI -->|Search Queries| ElasticSearch
    SymfonyAPI -->|Data Persistence| Postgres
    SymfonyAPI -->|Queue Jobs / Caching| Redis
```

## Key Features

* **Elasticsearch Full-Text Search**: Instant search filtering across job titles, skills, salary ranges, and Slovenian regions.
* **Applicant Tracking System (ATS)**: Employer dashboard to review applications, change candidate status, and download resume attachments.
* **Employer Job Management**: Step-by-step job posting wizard with markdown description editor and expiry management.
* **Slovenian Regional Taxonomy**: Pre-configured database mappings for Slovenian municipalities, industries, and education levels.
* **Containerized Production Setup**: Complete `compose.yaml` and `compose.production.yaml` with PHP-FPM, Nginx, PostgreSQL, Redis, and Elasticsearch.

## Tech Stack

**Frontend (`/frontend`)**
* Vue 3 (Composition API), TypeScript, Vite, Pinia, Vue Router, Tailwind CSS

**Backend (`/backend`)**
* Symfony 7, PHP 8.2, Doctrine ORM, PHPUnit

**Services & Infrastructure**
* Elasticsearch 8, PostgreSQL 16, Redis 7, Nginx
* Docker, Docker Compose, Jenkinsfile, GitHub Actions CI

## Getting Started

### Prerequisites
* Docker Desktop & Docker Compose
* Node.js 18+ & PHP 8.2 (for non-docker local dev)

### Docker Quickstart

1. Clone the repository:
   ```bash
   git clone https://github.com/flegardev/DeloHubSI.git
   cd DeloHubSI
   ```

2. Copy environment configuration:
   ```bash
   cp .env.example .env
   ```

3. Launch all services via Docker Compose:
   ```bash
   docker compose up -d
   ```

4. Access the applications:
   * **Frontend UI**: [http://localhost:5173](http://localhost:5173)
   * **Symfony API**: [http://localhost:8000](http://localhost:8000)

## Development Commands

```bash
# Frontend commands
cd frontend && npm run dev       # Start Vue dev server
cd frontend && npm run build     # Build production frontend
cd frontend && npm test          # Run frontend tests

# Backend commands
cd backend && composer install   # Install PHP dependencies
cd backend && bin/phpunit        # Run PHPUnit test suite
```

## License

This project is licensed under the MIT License.
