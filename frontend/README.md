# DeloHub SI frontend

Vue 3 + TypeScript frontend for the DeloHub SI employment platform.

## Local development

```bash
cp .env.example .env
npm install
npm run dev
```

`VITE_API_BASE_URL` defaults to `/api/v1`. During local development the reverse proxy should route that path to the Laravel API.

## Quality checks

```bash
npm run format:check
npm run lint
npm run typecheck
npm run test
npm run build
```

## Routes

- `/` — product homepage
- `/student-jobs` — student vacancies and API-backed states
- `/career-jobs` — career vacancies and API-backed states
- `/employers` — employer experience
- `/login` — API-backed sign in
- `/register` — candidate or employer registration
