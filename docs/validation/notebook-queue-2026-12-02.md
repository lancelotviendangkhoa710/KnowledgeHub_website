# Notebook queue acceptance — 2026-12-02

Branch: `p3/notebook-local-postgres`. All destructive test/reset actions were local only. No deployment or production migration executed.

## Direct browser acceptance on localhost:3000

- Signed in as an isolated local test user, created a new notebook through the UI.
- Uploaded the user-selected `D:\University\Olap\ck-23-24.pdf` (145211 bytes).
- API returned 201 at 16:26:48 UTC; document `6ed95ec1-1e04-4735-8d0d-6515e322551a` queued immediately.
- Worker started 16:26:49, downloaded the embedding model into the new persistent cache, completed 16:27:43 (54s). The page kept polling and automatically showed ready with 5 chunks and 1/1 selected source, without another upload or manual refresh.
- Asked in Vietnamese how long the exam lasts and whether documents are permitted. UI answer: 90 minutes, no documents; inline citation `ck-23-24.pdf p.1` and source cards present.
- Reloaded, reopened notebook mode: document, summary, both messages and selected source remained.

## Failure and retry in the browser

- Stopped only local AI container, created a second notebook and uploaded the same PDF.
- Worker logged ConnectionException at ai_request, UI automatically showed failed and a Retry button.
- Started AI again, clicked Retry without choosing/uploading a file. UI returned to processing then ready with 1/1 selected source.
- Document ID remained `3f7f4e60-0bd0-4fab-a8d3-5e091d3ec44a`, exactly 5 chunks, queue drained. Persistent model cache reused after restart.

## Automated evidence

- PHPUnit on disposable test-db: 277 tests, 1592 assertions, pass. Includes real PostgreSQL queue dispatch/worker execution, non-owner denial, retained source and retry without duplicate documents/chunks.
- AI image: 58 unit tests pass; removed CV-only tests with the removed feature.
- Production frontend build passes TypeScript/lint/build (existing roadmap useEffect warning).
- Production backend image builds; queue migration included, pcntl installed, .env excluded.
- actionlint and bash syntax check pass for the new workflow/deploy script. Production Compose validates without secrets using temporary dummy env file paths.

## Deployment readiness

Runtime CI runs on PRs and dev pushes. Deploy VPS requires manual action and successful push CI for the current dev SHA. Existing PR gates retained.
SSH deploy credential provisioning was rejected by automatic approval review; it requires separate explicit user approval. No VPS SSH access or GitHub secret has been added by that rejected command. The VPS checkout currently has a manual notebook storage configuration change and backup file that must be reconciled before the first clean checkout deploy.
