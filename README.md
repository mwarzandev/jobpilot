# JobPilot – AI Job Application Assistant

JobPilot helps you apply for jobs faster with the **Google Gemini API**. Paste a job post and the AI pulls out the details, scores how well your resume fits, writes a tailored cover letter, and prepares you for the interview. Semantic search lets you find saved jobs by meaning instead of exact keywords.

**Stack:** Laravel 13 (REST API) · Next.js 16 + TypeScript + Tailwind CSS · Gemini API (generation + embeddings) · PostgreSQL / MySQL / SQLite

![Job page: match score, skill gap and cover letter](docs/job.png)

<details>
<summary>More screenshots</summary>

| Dashboard | Resume |
|---|---|
| ![Dashboard with stats, add job and smart search](docs/dashboard.png) | ![Parsed resume with experience calculated from dates](docs/resume.png) |

</details>

## Features

| Area | What it does |
|---|---|
| **Automation** | Upload a PDF resume and Gemini reads it into structured data (skills, experience, projects). Paste a job post or a link and the title, company, location, work mode, salary and skills are extracted automatically using Gemini's JSON schema output. |
| **Smart search** | Every job is converted into a Gemini embedding. Searching "remote PHP backend jobs" also finds "Laravel developer, work from home", ranked by cosine similarity. |
| **Content generation** | Resume match score (0–100) with matching and missing skills. Tailored cover letters in a choice of tone and length, which you can edit. Likely interview questions with answer tips based on your own experience. |
| **Tracker** | Application status (saved → applied → interview → offer / rejected), notes and a paginated dashboard with stats. |
| **Accounts** | Register / log in with Laravel Sanctum tokens. Every resume, job and AI task belongs to one user. |
| **Background AI** | Every Gemini call runs in a Laravel queue job. The API answers at once (202) and the UI shows a live progress bar. |
| **Quota safety** | Per-user rate limits on AI endpoints, duplicate-click protection and a daily cap. |

## Project structure

```
backend/                      Laravel API
  app/Services/GeminiService.php   Gemini REST client: JSON output, text, embeddings
  app/Services/JobAssistant.php    All prompts and AI features
  app/Services/ExperienceCalculator.php  Years of experience from the dates (not the AI's guess)
  app/Services/VectorSearch.php    pgvector search, with a PHP fallback for SQLite/MySQL
  app/Jobs/RunAiTask.php           Queue job that runs every AI request and reports progress
  app/Http/Controllers/Api/        Auth, Resume, JobPost, Application, AiTask controllers
  routes/api.php                   API routes (auth + rate limits)
  tests/                           Feature + unit tests, Gemini mocked
frontend/                     Next.js app
  src/app/login/page.tsx           Log in / create account
  src/app/(app)/page.tsx           Dashboard: stats, add job, smart search, pagination
  src/app/(app)/resume/page.tsx    Resume upload, parsed view and edit form
  src/components/JobDetail.tsx     Match, cover letter, interview prep, tracker
  src/components/Toast.tsx         Toast notifications
  src/lib/api.ts                   API client: token, errors, runTask() polling
```

## Setup

You need PHP 8.3+, Composer, Node.js 20+ and a free Gemini API key from https://aistudio.google.com/apikey.

### 1. Backend (Laravel)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Open `.env` and set:

```env
GEMINI_API_KEY=your_key_here

# Option A: SQLite (easiest, no install)
DB_CONNECTION=sqlite

# Option B: PostgreSQL
# DB_CONNECTION=pgsql
# DB_HOST=127.0.0.1
# DB_PORT=5432
# DB_DATABASE=jobpilot
# DB_USERNAME=postgres
# DB_PASSWORD=secret
```

Then:

```bash
php artisan migrate
```

AI requests run in a queue, so you need **two terminals** for the backend:

```bash
# Terminal 1: the API on http://localhost:8000
php artisan serve

# Terminal 2: the queue worker that talks to Gemini
composer run worker        # = php artisan queue:work --tries=1 --timeout=200
```

On macOS/Linux, `composer run dev` starts the API, the worker and a log viewer in one terminal. On **Windows** use the two commands above: the log viewer in `composer run dev` (Laravel Pail) needs the `pcntl` extension, which Windows does not have. Avoid a plain `php artisan queue:listen` too: it stops every job after 60 seconds, which is shorter than a slow Gemini answer.

**Upgrading an existing install?** Old resumes and jobs have no owner yet. Register in the app, then:

```bash
php artisan jobpilot:claim you@example.com   # give old data to your account
php artisan jobpilot:reembed                  # rebuild embeddings at the new 768 size
```

### 2. Frontend (Next.js)

```bash
cd frontend
npm install
cp .env.example .env.local   # NEXT_PUBLIC_API_URL=http://localhost:8000/api
npm run dev                  # http://localhost:3000
```

### 3. Use it

1. Create an account on the login page.
2. Go to **My Resume** and upload your PDF. Check the details and use **Edit details** to fix anything the AI got wrong.
3. On the **Dashboard**, paste a job description and click **Extract with AI**.
4. Open the job and click **Analyze my fit**, **Write with AI** and **Generate questions**.

## Gemini models

Model names are set in `.env`, so you can switch them without changing code:

```env
GEMINI_MODEL=gemini-flash-latest
GEMINI_EMBEDDING_MODEL=gemini-embedding-001
```

If Google renames a model and you see a "model not found" error, pick a current model name from Google AI Studio and update `.env`.

When the main model is overloaded, JobPilot retries and then switches to `GEMINI_FALLBACK_MODELS` (default `gemini-flash-lite-latest,gemini-3.1-flash-lite,gemini-flash-latest`). All of that is capped by `GEMINI_TIME_BUDGET` (150 seconds), so a busy Gemini ends with a clear "try again" message instead of a stuck progress bar.

## Troubleshooting

| Problem | Fix |
|---|---|
| `cURL error 60` or `77` (SSL certificate) | Point `curl.cainfo` and `openssl.cafile` in `php.ini` at a real `cacert.pem` (Laragon ships one in `C:\laragon\etc\ssl\cacert.pem`), then restart `php artisan serve` and the worker. |
| "This model is currently experiencing high demand" | Google is overloaded. Wait a minute, or set `GEMINI_MODEL=gemini-flash-lite-latest`. |
| "The AI task never started" | The queue worker is not running. Start `composer run worker`. |
| "The AI task stopped unexpectedly" | The worker was closed or killed mid-task. Restart it and click the button again. |
| Changed PHP code but the worker still runs the old code | `queue:work` keeps code in memory. Stop it (`Ctrl + C`) and start it again. |

## API

All endpoints except register/login need `Authorization: Bearer <token>`. Endpoints marked **AI task** answer `202` with a task; poll `GET /api/tasks/{id}` until `status` is `done` (the result is in `result`) or `failed` (see `error`).

| Method | Endpoint | Description |
|---|---|---|
| POST | `/api/register`, `/api/login` | Returns `{ user, token }` |
| GET / POST | `/api/me`, `/api/logout` | Current user / revoke this token |
| GET | `/api/tasks/{id}` | Status and progress of an AI task |
| GET / POST | `/api/resume` | Get the active resume / upload a PDF (**AI task**) |
| PUT | `/api/resume/{id}` | Correct parsed resume data (`total_experience_years: null` = calculate from dates) |
| GET / POST | `/api/jobs` | List jobs (`?status=applied&page=2&per_page=20`) / add from `text` or `url` (**AI task**) |
| GET / DELETE | `/api/jobs/{id}` | Job detail / delete |
| GET | `/api/jobs/search?q=...` | Semantic search |
| POST | `/api/jobs/{id}/analyze` | Match score and skill gap (**AI task**) |
| POST | `/api/jobs/{id}/cover-letter` | `{ tone: professional\|friendly\|confident, length: short\|medium }` (**AI task**) |
| POST | `/api/jobs/{id}/interview-questions` | Interview prep (**AI task**) |
| PATCH | `/api/applications/{id}` | Update status, cover letter or notes |
| GET | `/api/stats` | Dashboard counts |

## Tests

```bash
cd backend
php artisan test        # auth, ownership, queue, rate limits, pagination, experience calculator...

cd frontend
npm test                # Vitest + Testing Library: API client, login, resume editor, job page, toasts
```

The tests fake the Gemini API, so they run without a key or internet access. To also run the pgvector test, point the backend at PostgreSQL:
`DB_CONNECTION=pgsql DB_DATABASE=jobpilot_test GEMINI_EMBEDDING_DIMENSIONS=3 php artisan test`.

## How it works

- **Structured output:** prompts send a `responseSchema` with `responseMimeType: application/json`, so Gemini always returns valid JSON that maps straight onto database columns.
- **Resume reading:** the PDF is sent to Gemini as `inline_data`, so no PDF parsing library is needed.
- **Background jobs:** controllers validate the request, create an `ai_tasks` row and dispatch `RunAiTask`. The worker writes progress ("Reading your resume", 20% ...) to the row; the frontend's `runTask()` polls it. A second click while a task is still running returns the same task instead of a new Gemini call.
- **No stuck tasks:** every Gemini call has a total time budget (150s) below the job timeout (200s) and the queue's `retry_after` (240s). If a worker still dies mid-task, the next status poll notices the task has not moved and marks it failed, so the UI shows an error and a retry starts a fresh task.
- **Rate limiting:** named limiters in `AppServiceProvider`: `ai` (per user, per minute and per day), `search` and `auth` (login attempts). A 429 comes with a friendly message and `retry_after`.
- **Experience in code:** `ExperienceCalculator` reads periods like "Jan 2022 – Present", "03/2020 - 06/2021" or "2021-2023", merges overlapping jobs and replaces the AI's guess. The UI shows "(from your dates)".
- **Embeddings:** on PostgreSQL, stored in a `vector(768)` column with an HNSW index and ranked by the database (`ORDER BY embedding_vector <=> :query`). On SQLite/MySQL, a JSON column and a memory-safe PHP fallback that only keeps the top results.
- **Honesty guardrails:** cover letter prompts tell the model to use only what is in the resume, never invented skills.

## Ideas for next steps

- Server-sent events or WebSockets (Laravel Reverb) instead of polling for task progress
- Chrome extension: "Save this job to JobPilot" from any job page
