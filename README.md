<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/assets/logo-knowledgehub-ngang-toi.svg">
  <img src="docs/ui-redesign/logo/logo-knowledgehub-ngang-sang.svg" alt="KnowledgeHub" width="300">
</picture>

**Curated learning platform with an AI learning companion.**

[Live site](https://knowledgehub-vn.duckdns.org) (the interface is in Vietnamese)

[Quick Start](#quick-start) · [Documentation](#documentation) · [Project Structure](#project-structure) · [Contributing](#contributing)

<img src="https://img.shields.io/badge/Next.js-14-23272F?style=flat-square&labelColor=2443E0" alt="Next.js 14">
<img src="https://img.shields.io/badge/Laravel-11-23272F?style=flat-square&labelColor=2443E0" alt="Laravel 11">
<img src="https://img.shields.io/badge/PostgreSQL-17-23272F?style=flat-square&labelColor=2443E0" alt="PostgreSQL 17">
<img src="https://img.shields.io/badge/Docker-Compose-23272F?style=flat-square&labelColor=2443E0" alt="Docker Compose">

<br><br>

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/assets/screenshot-home-dark.png"><img src="docs/assets/screenshot-home.png" alt="KnowledgeHub home page with the hero and the latest courses" width="880"></picture>

<br>

<table>
  <tr>
    <td><picture><source media="(prefers-color-scheme: dark)" srcset="docs/assets/screenshot-courses-dark.png"><img src="docs/assets/screenshot-courses.png" alt="Course library with search, topic filters and course cards" width="430"></picture></td>
    <td><picture><source media="(prefers-color-scheme: dark)" srcset="docs/assets/screenshot-lesson-dark.png"><img src="docs/assets/screenshot-lesson.png" alt="Course page with table of contents, video and related courses" width="430"></picture></td>
  </tr>
</table>

</div>

## About

KnowledgeHub is operated by an internal content team. Contributors create and publish courses; Users discover, enroll, and learn; Admins manage the platform. An AI learning companion helps Users plan and follow their path.

## Features

- Course library with search, topic filters and course pages
- Learning roadmaps, including roadmaps drafted by the AI companion
- AI learning companion that remembers a User's goals
- Notebook: ask questions about uploaded documents and get answers with citations
- Saved courses for each User
- Studio for Contributors: course editor with local draft recovery, publishing, archiving and version history
- Admin area for users, roles, categories and tags
- Accounts: email sign-up with verification (the link and the registration password), password reset, Google sign-in, Cloudflare Turnstile and login lockout
- Privacy policy page at `/privacy`

## Stack

| Layer | Technology |
|---|---|
| Frontend | Next.js 14 / React |
| Backend | Laravel 11 REST API |
| Database | PostgreSQL 17 (each developer locally, and the VPS); disposable PostgreSQL 16 for tests |
| AI Service | Python + FastAPI |
| File Storage | Private local files for notebooks; legacy S3-compatible storage |
| Email | Gmail SMTP in production, Mailpit in development |
| Dev Environment | Docker Compose |

## Quick Start

1. Set up your own local database with [`docs/LOCAL_POSTGRES_NOTEBOOK_DEPLOY.md`](docs/LOCAL_POSTGRES_NOTEBOOK_DEPLOY.md).
2. See [`docs/DEV_CHEATSHEET.md`](docs/DEV_CHEATSHEET.md) for Google sign-in, email and CAPTCHA settings.
3. The website runs at http://localhost:3000; emails sent locally appear in Mailpit at http://localhost:8025.

After pulling new code, apply new migrations **to your local database only**
(`docker compose exec app php artisan migrate`; check which database `backend/.env`
points to first). Never run migrations, seeders, resets or tests against a shared
or production database.

## Deployment

Production runs on a virtual machine with Docker Compose
([`deploy/compose.production.yml`](deploy/compose.production.yml)). Releases are
manual: run the **Deploy VPS** workflow with the current `dev` commit SHA and the
ID of its successful Runtime CI run. The workflow backs up the database, applies
migrations and checks that the site answers.

## Documentation

**For developers**

| Document | Description |
|---|---|
| [`docs/PROJECT-ARCHITECTURE.md`](docs/PROJECT-ARCHITECTURE.md) | Concise project architecture and implementation status |
| [`docs/DEV_CHEATSHEET.md`](docs/DEV_CHEATSHEET.md) | Google sign-in, email, CAPTCHA and other development settings |
| [`docs/LOCAL_POSTGRES_NOTEBOOK_DEPLOY.md`](docs/LOCAL_POSTGRES_NOTEBOOK_DEPLOY.md) | Local database, notebook worker and VPS deployment |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | System architecture, components, domain boundaries |
| [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) | Deployment guide and production checklist |
| [`docs/DATABASE.md`](docs/DATABASE.md) | Schema design, constraints, deletion policies |
| [`docs/ERD.md`](docs/ERD.md) | Entity-relationship diagrams by domain |
| [`docs/API.md`](docs/API.md) | API contract reference (contract-first boundary) |

**For AI agents**

| Document | Description |
|---|---|
| [`AGENTS.md`](AGENTS.md) | Global AI agent constitution (start here) |
| [`backend/AGENTS.md`](backend/AGENTS.md) | Backend-specific agent rules |
| [`skills/`](skills/) | Specialized skills for database and data engineering tasks |

**For team collaboration**

| Document | Description |
|---|---|
| [`docs/team/OWNERSHIP.md`](docs/team/OWNERSHIP.md) | Domain ownership with allowed and forbidden paths |
| [`docs/team/WORKFLOW.md`](docs/team/WORKFLOW.md) | Git workflow, PR rules, hotspot inventory |
| [`docs/team/FEATURES.md`](docs/team/FEATURES.md) | Feature registry by domain |
| [`docs/team/TASK_TEMPLATE.md`](docs/team/TASK_TEMPLATE.md) | Task template for AI agents |
| [`docs/decisions/`](docs/decisions/) | Architecture decision records (ADRs) |

## Design

The interface follows the mockup in [`docs/ui-redesign/mockup/index.html`](docs/ui-redesign/mockup/index.html), in light and dark mode. Headings use Plus Jakarta Sans and body text uses Roboto. The palette is cobalt `#2443E0`, hero blue `#1F3ACF`, accent yellow `#FFD84A` and ink `#101214`; the full set of tokens lives in [`frontend/src/app/globals.css`](frontend/src/app/globals.css).

Handoff notes: [`TAI-LIEU-BAN-GIAO-GIAO-DIEN.md`](docs/ui-redesign/TAI-LIEU-BAN-GIAO-GIAO-DIEN.md) (Vietnamese). UI rules for contributors: [`CLAUDE.md`](CLAUDE.md).

## Development

```bash
# Shell into app container
docker compose exec app sh

# Read-only check of your local API
curl -f http://localhost:8080/api/v1/categories
```

For isolated tests, follow [`docs/AGENT_RUNBOOK.md`](docs/AGENT_RUNBOOK.md).
The `test-db` service is disposable and is not your development database.

## Project Structure

```
knowledgehub/
├── AGENTS.md             # Global AI agent constitution
├── backend/              # Laravel 11 REST API
│   └── AGENTS.md         # Backend-specific agent rules
├── frontend/             # Next.js application
├── ai-service/           # Python AI service
├── deploy/               # Production Compose file, Dockerfiles and nginx config
├── database/             # Database files (mounted into container)
│   ├── migrations/       # Schema migrations
│   ├── seeders/          # Development data
│   └── manual/           # Manual SQL scripts
├── docs/                 # Technical documentation
│   ├── ARCHITECTURE.md   # System architecture (implemented + planned)
│   ├── API.md            # API contract reference
│   ├── DATABASE.md       # Schema reference
│   ├── ERD.md            # Entity relationships
│   ├── SETUP.md          # Setup guide
│   ├── validation_tests.sql
│   ├── decisions/        # Architecture decision records (ADRs)
│   ├── team/             # Team collaboration docs
│   └── ui-redesign/      # Interface mockup, logo and handoff notes
├── skills/               # AI agent skills for DB/data work
├── scripts/              # Helper scripts for agent workflow
│   ├── agent-start-task.ps1
│   ├── agent-finish-task.ps1
│   └── create-pr.ps1
└── docker/               # Container configuration
```

## Contributing

1. Follow [Quick Start](#quick-start) to set up your environment
2. Review [`AGENTS.md`](AGENTS.md) if using AI coding assistants
3. Check [`docs/DATABASE.md`](docs/DATABASE.md) for schema conventions
4. Create a task branch from `dev` (never work directly on `main` or `dev`)
5. Make changes with tests and documentation updates
6. Submit pull request with clear description

## License

TBD
