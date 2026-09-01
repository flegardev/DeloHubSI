# 🎓 DeloHub.si Job Marketplace — Beginner's Learning Guide

## What This Project Does
**DeloHub SI** is a Slovenian job and career marketplace platform designed to connect employers and candidates across regional industry sectors, featuring full-text Elasticsearch job matching, resume parsing, and employer candidate tracking.

---

## 🗺️ Architecture Map

```
ENTRY POINT
  │  (backend/public/index.php & frontend/src/main.ts)
  ▼
ROUTING & MIDDLEWARE
  │  (backend/routes/api.php, Laravel Auth Middleware, Vue Router)
  ▼
API CONTROLLERS & PINIA STORES
  │  (JobController.php, CompanyController.php, frontend/src/stores/auth.ts)
  ▼
SERVICES & SEARCH ENGINE
  │  ├── Elasticsearch Search Index (ElasticsearchJobSearchIndex.php)
  │  ├── Malware Resume Scanner (ClamAvMalwareScanner.php)
  │  └── Domain Event Recorder (DomainEventRecorder.php)
  ▼
DATABASE & ORM LAYER
  │  (PostgreSQL 16, Doctrine/Eloquent ORM, Job.php, Company.php, User.php)
  ▼
UI / VUE 3 FRONTEND
     (Vue 3 Composition API, Vite, Tailwind CSS, CandidateDashboard.vue, EmployerDashboard.vue)
```

---

## 🎯 Core Files to Study First (Recommended Learning Order)

1. [`backend/app/Models/Job.php`](file:///C:/Users/tinif/repos/DeloHubSI/backend/app/Models/Job.php)
   - **Why study first**: Shows how complex domain models use PHP 8 attributes, soft deletes, and strongly-typed Enum casting.
2. [`backend/app/Services/Search/ElasticsearchJobSearchIndex.php`](file:///C:/Users/tinif/repos/DeloHubSI/backend/app/Services/Search/ElasticsearchJobSearchIndex.php)
   - **Why study next**: Teaches full-text indexing, multi-field score boosting (`title^5`), and Levenshtein typo tolerance.
3. [`backend/app/Http/Controllers/Api/V1/JobController.php`](file:///C:/Users/tinif/repos/DeloHubSI/backend/app/Http/Controllers/Api/V1/JobController.php)
   - **Why study third**: Explains RESTful API controller design, request validation, and paginated JSON responses.
4. [`frontend/src/composables/useJobListings.ts`](file:///C:/Users/tinif/repos/DeloHubSI/frontend/src/composables/useJobListings.ts)
   - **Why study fourth**: Demonstrates Vue 3 Composition API patterns, reactive state filters, and debounced network requests.
5. [`frontend/src/stores/auth.ts`](file:///C:/Users/tinif/repos/DeloHubSI/frontend/src/stores/auth.ts)
   - **Why study fifth**: Shows client-side Pinia store authentication management and token persistence.

---

## 🛠️ How to Run & Verify

1. **Start Docker Environment**:
   ```bash
   docker compose up -d
   ```
2. **Verify PHP Syntax**:
   ```bash
   php -l backend/app/Models/Job.php
   php -l backend/app/Services/Search/ElasticsearchJobSearchIndex.php
   ```
