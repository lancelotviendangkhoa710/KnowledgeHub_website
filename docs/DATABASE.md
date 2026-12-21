# KnowledgeHub – Database Documentation

> Version: 2.1 | Date: 2026-10-07 | Laravel 11 · PostgreSQL 16 / Supabase PostgreSQL · UUID PKs · timestamptz

---

## 0. Business Model (read first)

KnowledgeHub is a **curated learning platform**, not a social or user-generated-content platform.

**Roles** (exactly 3):

| Role | DB name | Description |
|------|---------|-------------|
| Admin | `admin` | Full platform control: manages users, contributors, courses, categories, plans |
| Contributor | `contributor` | Internal content-team member: creates, edits, and publishes courses and course content |
| User | `user` | Discovers and learns from courses; uses AI Companion, Learning Roadmap, bookmarks |

> A normal User does NOT automatically become a Contributor. Admin explicitly grants the Contributor role.
> There is NO Reviewer role and NO community moderation workflow.

**Content model**: Primary educational unit is a **Course**. A course contains learning materials (articles, videos, documents, external links, etc.). Contributor creates courses. User consumes courses.

**AI Learning Companion**: Learning assistant for Users — conversation history, long-term memory, learning goals, progress tracking, personalized recommendations, roadmap generation.

---

## 1. Design Principles

| Principle | Decision |
|-----------|----------|
| Primary keys | UUID v4 for all entities |
| Timestamps | `TIMESTAMP WITH TIME ZONE` (`timestampTz`) everywhere |
| Foreign keys | Explicit FK on every relationship |
| Enumerations | `VARCHAR` + `CHECK` – not native PG ENUM (avoids `ALTER TYPE`) |
| Monetary values | `NUMERIC(12,2)` – no float error |
| Currency | `CHAR(3)` ISO 4217, regex-validated |
| Flexible metadata | `JSONB` only where genuinely variable (`messages.metadata`) |
| File storage | Metadata only in PG; binary files go to S3 |
| Soft deletion | `users` + content tables only – downstream records require retention |
| Secrets | Never stored: no plaintext passwords, API keys, card numbers |

---

## 2. Table Inventory

### A – Identity
| Table | Responsibility |
|-------|---------------|
| `users` | Accounts. Soft-deletable. Email unique per active account. `has_password` (boolean, NOT NULL, default true) is false for Google-only accounts. |
| `password_reset_tokens` | Laravel password broker: `email` (PK), hashed `token`, `created_at` timestamptz. Framework-defined shape, so no UUID PK or FK. |
| `roles` | Named roles. Seeded: `user`, `contributor`, `admin`. |
| `user_roles` | Many-to-many join. Composite PK = uniqueness. |
| `daily_user_visits` | One authenticated account visit per Vietnam calendar day; UUID PK, user FK with cascade, unique `(user_id, visit_date)`, indexed date. |
| `visit_tracking_settings` | UUID PK and `started_at` timestamptz record the beginning of visit measurement. |

Visit data starts at deployment and cannot reconstruct earlier traffic. The app role may insert and read visits, and only read the tracking settings; both tables have RLS enabled. Reports omit soft-deleted accounts. The measurement-start day is partial and reported as unavailable.

### B – Course / Content

> **Note**: The current schema uses `articles` and `article_versions` as the learning-content backbone.
> These represent **course content materials** within a course, not a social article feed.
> A full Course → Section → Material hierarchy will be designed in a future migration.
> Until then, `articles` maps conceptually to "course learning material".

The Contributor playlist agent stores a resumable draft before publishing. A published course has one `articles` row, a course-level `article_versions` summary, and ordered `course_video_items` loaded in pages. No AI-written per-video prose is stored.

| Table | Responsibility |
|-------|---------------|
| `categories` | Hierarchical taxonomy via self-referencing parent_id. |
| `articles` | Course content material. Contributor-authored. Soft-deletable. |
| `article_versions` | Immutable content snapshots. Audit history. |
| `tags` | Global reusable labels. |
| `article_tags` | Article ↔ tag join. Composite PK. |
| `bookmarks` | User saves content. Composite PK. |
| `article_attachments` | S3 file metadata per version. |
| `assessment_questions` | ASM-01: placement-test question per track (`data-engineer`, `software-engineer`), skill and level (beginner/intermediate/advanced). Lifecycle draft/published/archived; author = contributor. RLS enabled. |
| `assessment_options` | ASM-01: answer choices of a question, ordered by `position`; exactly one `is_correct` (enforced by the API). RLS enabled. |
| `assessment_attempts` | ASM-02: one graded placement test of a user: track, placed level, score, and a `results` JSONB snapshot (per level, per skill, reviewed answers, recommended roadmap template). Owner-only. RLS enabled. |
| `course_video_items` | Ordered, verified YouTube videos for a published AI course. Unique article and position; loaded in pages. |
| `course_quizzes` | Optional end-of-course quiz for an article; points to one published quiz version. |
| `course_quiz_versions` | Immutable question-set versions. Publishing a revision changes the pointer, not earlier attempts. |
| `course_quiz_questions` / `course_quiz_options` | Ordered multiple-choice questions with exactly four options and one correct answer, enforced by the API. |
| `course_quiz_attempts` | Immutable user result tied to a quiz version; answers JSONB stores the variable selected-option map. A pass requires `10 * correct_count > 7 * question_count`. |

> `article_reviews` table from the old review workflow has been removed conceptually.
> No Reviewer role, no editorial submission pipeline.
> Contributor publishes content directly (with Admin oversight).

### C – AI Companion
| Table | Responsibility |
|-------|---------------|
| `conversations` | Chat session per user. |
| `messages` | Individual turns. Not one JSON blob. |
| `user_memories` | Cross-session AI memory. Separate from history and articles. |
| `ai_agent_approvals` | Short-lived, single-use Admin agent proposals; Laravel enforces actor and target policy. |
| `ai_cv_confirmations` | Hash-only, single-use claims for explicitly confirmed CV assessment previews. |
| `agent_course_drafts` | Owner-scoped, resumable playlist course draft; phase, page token, summary cursor, source notes and reviewed output. Variable exclusions and compact summaries are JSONB. |
| `agent_course_draft_videos` | Playlist videos discovered page by page with availability, duration and exclusion state. |

### CV persistence (CV-02)

`user_cvs` stores metadata and extracted text for one explicitly saved PDF per user. The PDF binary remains in a private Supabase Storage bucket. Columns: UUID v4 `id`; UUID `user_id` FK to `users.id` with explicit `ON DELETE CASCADE`; opaque unique `object_key`; safe original `filename`; `size_bytes`; nullable `extracted_text` (up to 12,000 characters while active); nullable LLM-generated `title` (255 characters) and `summary` (5,000 characters); `consented_at`; `status` VARCHAR constrained to `active` or `pending_delete`; `created_at` and `updated_at` timestamptz. A check also caps extracted text at 12,000 characters and requires it to be null for pending deletion. A partial unique index on `user_id WHERE status = 'active'` permits one active CV while retaining cleanup tombstones. RLS is enabled and browser Data API access is not granted. Application access is through owner-scoped Laravel only.

When replacement or deletion begins, clear extracted text and mark the old row `pending_delete` before attempting external cleanup. Never return or retrieve pending rows. Keep a pending row/key until object removal is verified; retry failed cleanup with the hourly `ai:cleanup-pending-cvs` task. Account soft deletion must first remove active and pending CV objects; on failure, fail the account deletion request without soft-deleting the user. Hard deletion of a user cascades metadata as a final database safeguard, but is not the CV cleanup mechanism. Provider backups may retain copies for their configured retention window.

The agent CV assessment adds nullable `assessment` JSONB to `user_cvs`. The PDF and assessment remain absent during preview. Explicit confirmation stores both together for the authenticated owner. The assessment is cleared when an active CV is replaced or marked for deletion; a check requires `assessment IS NULL` for `pending_delete` rows. The existing owner-scoped CV delete path deletes the assessment as well.

### CV-RAG embeddings (AI-DEMO-01B)

`user_cv_indexes` is one-to-one with `user_cvs` (`ON DELETE CASCADE`) and records `pending` (legacy), `processing`, `ready`, or `failed` indexing state, embedding model/revision, 384 dimensions, content hash, and indexed timestamp. `user_cv_chunks` belongs to an index (`ON DELETE CASCADE`) and stores zero-based position, one-based source page, bounded text/hash and `extensions.vector(384)` embedding; `(user_cv_index_id, position)` is unique. Both tables have FK/ready lookup indexes, RLS enabled, and revoked `anon`/`authenticated` privileges; Laravel is the only data authority. Exact `<=>` cosine retrieval requires the active owner CV and ready matching model/revision, returns at most three rows, and never reads pending-delete/stale data.

### Admin agent acceptance

`ai_agent_approvals` is a Laravel-owned table for short-lived proposals. Each UUID row binds `actor_id` and `target_user_id` to `users.id` with explicit `ON DELETE CASCADE`; `action` and `value` have allowlist `CHECK` constraints; `summary` is review text; `target_status` and `target_roles_hash` capture the target state; `expires_at` and nullable `consumed_at` control validity; timestamps use timestamptz. Indexes support actor/expiry and target lookup. RLS is enabled, with no browser Data API access. Laravel must recheck current Admin role, target policy and state, and mark a proposal consumed atomically before executing its allowed operation. No raw natural-language instruction or model-selected endpoint is stored as authority.

`ai_cv_confirmations` has a UUID primary key, `user_id` FK with `ON DELETE CASCADE`, unique SHA-256 `token_hash`, `expires_at`, and timestamptz timestamps. Claiming a preview token is atomic and single use; the table stores no PDF, extracted text, assessment, or token. RLS is enabled with no browser Data API access. The daily `ai:purge-agent-workflow-state` job removes expired claim rows after one day and expired Admin approval metadata after 90 days using bounded predicates.

### D – Learning Roadmap
| Table | Responsibility |
|-------|---------------|
| `learning_roadmaps` | Named plan owned by user. |
| `roadmap_items` | Ordered steps. Optional content link. |
| `learning_progress` | 1:1 progress tracker per item; `status` is authoritative. `status_source` records `manual` or `course` for safe course unmarking. |
| `roadmap_item_prerequisites` | DAG prerequisites. Self-ref forbidden by CHECK. |
| `article_completions` | ACT-DB-01: a user marked a course (published article) as completed. Unique per user and article; feeds the profile heatmap and history together with completed roadmap steps. RLS enabled. |
| `article_enrollments` | Explicit course starts, unique per user and article; `started_at` records the first start. User and article foreign keys cascade. Completion remains authoritative in `article_completions`. RLS is enabled; when present at migration time, `knowledgehub_app` receives a role-specific policy and the application enforces ownership. |

Course cover selections are versioned on `article_versions` using nullable `cover_template` and `cover_image_path`. Cover files use the existing notebook storage disk under the separate `course-covers/` prefix; database backups must be accompanied by backups of that prefix.

AI-05 Companion roadmaps use additive Learning columns: `learning_roadmaps.origin`
(`legacy` by default, `ai` for the new flow), nullable unique UUID
`generation_key`, nullable `ai_summary`, and nullable JSONB `coverage` for the
variable skill evidence and score snapshot. `roadmap_items.ai_details` is
nullable JSONB for stage, skill, time and verified external-resource details.
The ordinary form preview stores only evidence-backed CV strengths and recommendations
in `coverage`; its uploaded PDF and extracted text are not persisted. The separate CV-02 opt-in feature is documented below.
Sequential AI steps are linked through `roadmap_item_prerequisites`.
The existing `roadmap_items.article_id` FK remains the sole internal course
link. Existing rows retain `origin=legacy`; no data is deleted or inferred.

> **Status authority (2026-10-22):** `learning_progress.status` is authoritative. `roadmap_items.status` is a denormalized mirror updated in the same transaction by the progress service; item create/update endpoints reject `status`. The ADR `docs/decisions/2026-10-22-learning-progress-authority.md` is implemented but still **Proposed** pending Product/PM approval.

Existing completed steps are treated as manually completed. A one-time migration marks pending or in-progress steps linked to already completed courses as completed with `status_source=course`; skipped steps remain unchanged. Future course unmarking resets only course-sourced steps.

### E – Payment
| Table | Responsibility |
|-------|---------------|
| `plans` | Plan definitions with pricing. |
| `subscriptions` | User subscription to plan. |
| `payments` | Transaction records. Financial audit trail. |
| `webhook_events` | Idempotent provider event log. |

---

## 3. Published Version Strategy

**Design:** `articles.published_version_id` (nullable FK to `article_versions.id`).

- NULL = draft, no published version.
- Contributor or Admin sets `published_version_id` + `status = 'published'` when ready to publish.
- Pending revision: old `published_version_id` unchanged; learners see prior published version.

**No submission-for-review workflow.** Contributor publishes directly. Admin can archive or override.

**Circular FK resolved in migration 5 (3 steps):**
1. Create `articles` without FK on `published_version_id`.
2. Create `article_versions` with FK to `articles.id`.
3. Add `published_version_id` FK via raw `ALTER TABLE` after both tables exist.

**Limitation:** DB cannot enforce that the referenced version belongs to the same article without a trigger. Application service must validate `version.article_id == article.id` before assignment.

---

| Scenario | Behavior | Rationale |
|----------|----------|-----------|
| User soft-deleted | deleted_at set | Downstream FKs prevent hard delete |
| user_roles on user delete | CASCADE | No value without user |
| bookmarks on user delete | CASCADE | No value without user |
| conversations on user delete | RESTRICT | Application must archive first |
| user_memories on user delete | RESTRICT | May need GDPR export |
| subscriptions on user delete | RESTRICT | Financial audit record |
| Article deleted | Soft delete only | Versions are audit history |
| article_versions deleted | RESTRICT | Immutable content history |
| messages on conversation delete | CASCADE | Belong to conversation |
| source_message_id deleted | SET NULL on user_memories | Memory survives |
| roadmap deleted | CASCADE items and progress | Cascade owned data |
| article_id on roadmap_items | SET NULL | Step survives article soft delete |
| payments on subscription delete | RESTRICT | Never cascade financial records |
| subscriptions on plan delete | RESTRICT | Active subscriptions reference plan |
| category deleted | SET NULL articles.category_id | Article survives |

---

## 5. Index Rationale

| Index | Table | Columns | Benefit |
|-------|-------|---------|---------|
| Unique partial | users | email WHERE deleted_at IS NULL | Re-registration after soft delete |
| Unique | roles | name | Global uniqueness |
| Unique | categories/tags/articles | slug | URL routing |
| Unique | article_versions | (article_id, version_no) | One version per article |
| Composite | articles | (status, published_at) | Public listing query |
| FK indexes | articles | author_id, category_id | Filter queries |
| Unique PK | article_tags | (article_id, tag_id) | No duplicate tagging |
| FK index | article_tags | tag_id | Articles by tag |
| FK index | conversations | user_id | User conversations |
| Composite | messages | (conversation_id, created_at) | Legacy history order |
| Unique | messages | (conversation_id, sequence) | Durable history order (M1 migration 2026_11_08_000001) |
| Unique | messages | (conversation_id, client_message_id) | Durable idempotency, user rows only (M1) |
| Composite | user_memories | (user_id, status) | Active memories |
| Unique partial | user_cvs | user_id WHERE status = active | One active CV per user; pending deletion rows retained |
| Composite | ai_agent_approvals | (actor_id, expires_at) | Review valid proposals by actor |
| FK index | ai_agent_approvals | target_user_id | Target lookup and cleanup |
| Unique | ai_cv_confirmations | token_hash | One confirmation per preview token |
| FK/expiry indexes | ai_cv_confirmations | user_id, expires_at | Ownership and bounded retention cleanup |
| FK index | learning_roadmaps | user_id | User roadmaps |
| Unique | roadmap_items | (roadmap_id, position) | Ordered positions |
| FK indexes | subscriptions | user_id, plan_id | Subscription queries |
| Unique | payments | (provider, provider_payment_id) | Idempotent ingestion |
| Unique | webhook_events | (provider, provider_event_id) | Idempotent processing |
| Composite | webhook_events | (provider, status) | Pending by provider |

---

## 6. CHECK Constraints

| Table.column | Allowed Values |
|--------------|----------------|
| users.status | active, inactive, banned, pending |
| articles.status | draft, published, archived |
| messages.role | user, assistant, system, tool |
| user_memories.memory_type | preference, fact, goal, instruction |
| user_memories.status | active, superseded, expired, deleted |
| learning_roadmaps.status | active, completed, archived, paused |
| roadmap_items.status | pending, in_progress, completed, skipped |
| learning_progress.status | pending, in_progress, completed, skipped |
| roadmap_item_prerequisites | roadmap_item_id != prerequisite_item_id |
| plans.billing_interval | monthly, annual, one_time |
| plans.status | active, inactive, deprecated |
| plans.price | >= 0 |
| plans.currency | regex [A-Z]{3} |
| subscriptions.status | active, trialing, past_due, cancelled, expired |
| payments.status | pending, succeeded, failed, refunded, disputed |
| payments.amount | >= 0 |
| payments.currency | regex [A-Z]{3} |
| webhook_events.status | pending, processed, failed, ignored |
| user_cvs.status | active, pending_delete |
| user_cvs.assessment | NULL while status = pending_delete |
| ai_agent_approvals.action/value | change_user_role with user/contributor/admin; change_user_status with active/inactive/banned |

---

## 7. Limitations and Future Extensions

| # | Limitation | Mitigation |
|---|-----------|-----------|
| 1 | published_version_id cross-ref not DB-enforced | App validates version.article_id == article.id |
| 2 | No PG native ENUM | CHECK constraints; new values via migration |
| 3 | Prerequisite cycle detection not at DB level | App service runs DAG check before insert |
| 4 | No FTS indexes | Add GIN tsvector on content when needed |
| 5 | No vector columns | Add pgvector + VECTOR when RAG required |
| 6 | No row-level security | Consider PG RLS for multi-tenant |

Planned: full-text search, pgvector, article analytics, notifications, audit log, GDPR erasure, feature flags.

---

## 8. Migration Order

| # | File suffix | Tables |
|---|-------------|--------|
| 0 | 000000 | Laravel-managed migrations table |
| 1 | 000001 | users |
| 2 | 000002 | roles, user_roles |
| 3 | 000003 | categories |
| 4 | 000004 | tags |
| 5 | 000005 | articles, article_versions |
| 6 | 000006 | article_tags, bookmarks, article_attachments |
| 7 | 000007 | conversations, messages, user_memories |
| 8 | 000008 | learning_roadmaps, roadmap_items, learning_progress, roadmap_item_prerequisites |
| 9 | 000009 | plans, subscriptions, payments, webhook_events |
| 10 | 2026-10-12-000001 | Normalize article statuses to approved lifecycle |
| 11 | 2026-10-12-000002 | Normalize legacy role names and assignments |
| 12 | 2026-10-21-000001 | `personal_access_tokens` (Sanctum, UUID PK) |
| 13 | 2026-10-22-000001 | Backfill `roadmap_items.status` from `learning_progress.status` (OQ-05) |
| 14 | 2026-11-08-000001 | Add `messages.sequence` + `messages.client_message_id` (M1 ordering/idempotency) |
| 15 | 2026-11-13-000001 | Add AI roadmap origin, generation key, evidence and item details (pending shared DB rollout) |
| 16 | CV-02 migration | Add owner-scoped `user_cvs` metadata, RLS and active-CV partial unique index |
| 17 | 2026-11-15-000001 | Add `user_cvs.assessment`, `ai_agent_approvals`, and `ai_cv_confirmations` for bounded agent workflows |
| 18 | 2026-11-21-000003 | Persist Notebook title/summary and add `processing` CV-RAG state |
| 19 | 2026-12-04-000001 | `password_reset_tokens` (AUTH-09) |
| 20 | 2026-12-05-000001 | Add `users.has_password` and backfill Google-only accounts (AUTH-09) |
| 21 | 2026-12-05-000002 | `article_completions` (ACT-DB-01: course completion feeding learning activity) |
| 22 | 2026-12-09-000001 | `assessment_questions`, `assessment_options` (ASM-01 placement-test question bank) |
| 23 | 2026-12-09-000002 | `assessment_attempts` (ASM-02 placement test results) |
| 24 | 2026-12-19-000002 | Course quiz, immutable versions/questions/options and attempts |
| 25 | 2026-12-19-000003 | Resumable agent course drafts, draft videos and published video items |

> `article_reviews` table exists in migration 000006 (old model). It will be dropped in a future
> migration once the team approves the schema cleanup task. Until then it is dormant — no application
> code should reference it.

The dormant `article_reviews` table remains in the database and is not used by application code.

---

## 9. Development Commands

```bash
docker compose up -d
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
docker compose exec app php artisan migrate:fresh --seed
docker compose exec postgres psql -U knowledgehub -d knowledgehub -c "\dt"

# Test CHECK constraint (expects ERROR)
docker compose exec postgres psql -U knowledgehub -d knowledgehub \
  -c "INSERT INTO users(id,name,email,password,status,created_at,updated_at)
      VALUES(gen_random_uuid(),'T','t@x.com','h','invalid',now(),now());"

# Test duplicate webhook (expects ERROR)
docker compose exec postgres psql -U knowledgehub -d knowledgehub \
  -c "INSERT INTO webhook_events(id,provider,provider_event_id,status,created_at)
      VALUES(gen_random_uuid(),'stripe','evt_001','pending',now()),
            (gen_random_uuid(),'stripe','evt_001','pending',now());"
```


## Notebook processing queue (2026-12-02)

Migration `2026_12_02_000001_create_notebook_queue_tables.php` adds Laravel infrastructure tables `jobs` and `failed_jobs`. Framework integer IDs and epoch queue timestamps follow Laravel database queue semantics; these are not domain entities. No foreign keys to notebook data: jobs carry only a document ID and safely skip deleted documents. CV tables/data remain unchanged. See [runtime guide](LOCAL_POSTGRES_NOTEBOOK_DEPLOY.md).
