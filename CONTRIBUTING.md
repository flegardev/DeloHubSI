# Contributing

## Workflow

1. Create a focused branch from the current protected default branch.
2. Keep changes reviewable and avoid unrelated rewrites.
3. Add migrations for schema changes and tests for behavior changes.
4. Update docs/openapi.json whenever the API route or payload contract changes.
5. Open a pull request using the repository template and wait for required CI and review.

Do not force-push shared branches, rewrite published history, commit real environment files, or include secrets,
production data, real CVs, signed URLs, database dumps, or screenshots containing personal data.

## Quality commands

Backend:

    docker compose exec backend composer validate --strict
    docker compose exec backend composer quality
    docker compose exec backend composer audit --locked --no-interaction

Frontend:

    docker compose exec frontend npm run format:check
    docker compose exec frontend npm run lint
    docker compose exec frontend npm run typecheck
    docker compose exec frontend npm run test
    docker compose exec frontend npm run build

Contracts:

    docker compose exec -T backend php artisan route:list --path=api --json |
      python scripts/validate_openapi.py --spec docs/openapi.json --routes-json -
    python scripts/scan_secrets.py
    python scripts/verify_immutable_refs.py
    docker compose config --quiet
    docker compose --env-file .env.production.example -f compose.production.yaml config --quiet

## Review expectations

- Database work preserves history and includes rollback or corrective-forward implications.
- API resources remain allow-listed and authorization has negative tests.
- Infrastructure uses sanitized examples and least privilege; deployment secrets stay in the environment secret store.
- Security or privacy changes update docs/security.md and the applicable runbook.
- Pull-request summaries include exact commands and results.
