# ERD – KnowledgeHub Database Schema

> Version: 2.1 | Generated: 2026-10-07 | Laravel 11 · PostgreSQL 16 / Supabase PostgreSQL · UUID PKs · timestamptz

Diagrams split by domain. See `docs/DATABASE.md` for full constraint details.

**Roles**: `admin` · `contributor` · `user` (3 roles only; legacy `learner`/`reviewer` assignments normalized by migration)
**Content model**: Course-based curated learning platform. No social article-feed model.

---

## Domain A – Identity and Access Control

```mermaid
erDiagram
    users {
        uuid id PK
        string name
        string email "unique partial (deleted_at IS NULL)"
        string password "hash only"
        boolean has_password "false = Google-only"
        string status "active|inactive|banned|pending"
        timestamptz email_verified_at
        timestamptz created_at
        timestamptz updated_at
        timestamptz deleted_at "soft delete"
    }
    roles {
        uuid id PK
        string name "unique — admin|contributor|user"
        string description
        timestamptz created_at
        timestamptz updated_at
    }
    user_roles {
        uuid user_id PK,FK
        uuid role_id PK,FK
        timestamptz created_at
    }
    daily_user_visits {
        uuid id PK
        uuid user_id FK
        date visit_date "unique with user_id"
    }
    visit_tracking_settings {
        uuid id PK
        timestamptz started_at
    }
    password_reset_tokens {
        string email PK "matches users.email, no FK"
        string token "hashed"
        timestamptz created_at
    }
    users ||--o{ user_roles : "holds"
    users ||--o{ daily_user_visits : "visits per day"
    roles ||--o{ user_roles : "assigned via"
```

---

## Domain B – Course / Content

> Current schema uses `articles` as learning content materials.
> A full Course → Section → Material hierarchy is planned in a future migration.
> `article_reviews` is dormant legacy schema — no Reviewer role, no editorial submission workflow.
> Contributor publishes content directly; Admin oversees platform-wide.

The approved Contributor agent maps one verified public YouTube playlist to one published `articles` row and its initial `article_versions` snapshot; individual videos remain embedded content, not separate database rows.

```mermaid
erDiagram
    categories {
        uuid id PK
        string name
        string slug "unique"
        uuid parent_id FK "nullable self-ref"
        timestamptz created_at
        timestamptz updated_at
    }
    articles {
        uuid id PK
        uuid author_id FK "contributor_id"
        uuid category_id FK "nullable"
        uuid published_version_id FK "nullable"
        string slug "unique"
        string status "draft|published|archived"
        timestamptz published_at
        timestamptz created_at
        timestamptz updated_at
        timestamptz deleted_at "soft delete"
    }
    article_versions {
        uuid id PK
        uuid article_id FK
        int version_no "unique per article"
        string cover_template "nullable"
        string cover_image_path "nullable private object key"
        string title
        text content
        uuid created_by FK
        timestamptz created_at
    }
    tags { uuid id PK; string name; string slug "unique"; timestamptz created_at }
    article_tags { uuid article_id PK,FK; uuid tag_id PK,FK }
    bookmarks { uuid user_id PK,FK; uuid article_id PK,FK; timestamptz created_at }
    article_attachments {
        uuid id PK
        uuid article_version_id FK
        string object_key "unique S3 key"
        string file_name
        string mime_type
        bigint size_bytes
        timestamptz created_at
    }
    categories ||--o{ categories : "parent_id"
    users ||--o{ articles : "authors (contributors)"
    categories ||--o{ articles : "categorises"
    articles ||--o{ article_versions : "has versions"
    article_versions ||--o| articles : "published_version_id"
    users ||--o{ article_versions : "created_by"
    articles ||--o{ article_tags : "tagged"
    tags ||--o{ article_tags : "applied"
    users ||--o{ bookmarks : "bookmarks"
    articles ||--o{ bookmarks : "bookmarked"
    article_versions ||--o{ article_attachments : "attachments"
```

---


## Domain C – AI Learning Companion

```mermaid
erDiagram
    conversations {
        uuid id PK
        uuid user_id FK
        string title "nullable"
        timestamptz created_at
        timestamptz updated_at
    }
    messages {
        uuid id PK
        uuid conversation_id FK
        bigint sequence "M1: unique per conversation, durable order"
        string role "user|assistant|system|tool"
        text content
        jsonb metadata "nullable – no secrets"
        uuid client_message_id "M1: nullable, unique per conversation (user rows)"
        timestamptz created_at
    }
    user_memories {
        uuid id PK
        uuid user_id FK
        string memory_type "preference|fact|goal|instruction"
        text content
        uuid source_message_id FK "nullable"
        string status "active|superseded|expired|deleted"
        timestamptz expires_at
        timestamptz created_at
        timestamptz updated_at
    }
    users ||--o{ conversations : "owns"
    conversations ||--o{ messages : "contains"
    users ||--o{ user_memories : "has"
    messages ||--o{ user_memories : "source"
```

---


### CV persistence (CV-02)

```mermaid
erDiagram
    users ||--o{ user_cvs : "owns; one active row per user"
    user_cvs {
        uuid id PK
        uuid user_id FK "ON DELETE CASCADE"
        string object_key "unique opaque private Storage key"
        string title "nullable Notebook title"
        text summary "nullable Notebook summary"
        string filename
        bigint size_bytes
        text extracted_text "nullable; cleared on pending_delete"
        jsonb assessment "nullable; explicit confirmation only"
        timestamptz consented_at
        string status "active|pending_delete"
        timestamptz created_at
        timestamptz updated_at
    }
```

A partial unique index enforces at most one `active` row per `user_id`; pending cleanup rows remain until Storage deletion is verified. RLS is enabled and browser Data API access is not granted. Laravel owns application reads and writes. PDF bytes live only in the private Supabase Storage bucket.

### CV-RAG indexes

```mermaid
erDiagram
    user_cvs ||--o| user_cv_indexes : "has derived index"
    user_cv_indexes ||--o{ user_cv_chunks : "contains"
    user_cv_indexes { uuid id PK uuid user_cv_id FK string status "pending|processing|ready|failed" string embedding_model string embedding_revision smallint embedding_dimensions string content_hash timestamptz indexed_at }
    user_cv_chunks { uuid id PK uuid user_cv_index_id FK int position "zero-based" smallint page "one-based" string content_hash string content vector embedding }
```

Chunks and their embeddings cascade with the saved CV; RLS and revoked browser-role privileges keep them Laravel-only.

### Admin agent approvals

```mermaid
erDiagram
    users ||--o{ ai_agent_approvals : "proposes as actor"
    users ||--o{ ai_agent_approvals : "is target"
    ai_agent_approvals {
        uuid id PK
        uuid actor_id FK "ON DELETE CASCADE"
        uuid target_user_id FK "ON DELETE CASCADE"
        string action "allowlisted role or status change"
        string value "constrained by action"
        string summary
        string target_status
        string target_roles_hash
        timestamptz expires_at
        timestamptz consumed_at "nullable; single use"
        timestamptz created_at
        timestamptz updated_at
    }
```

Laravel owns approval reads and writes and rechecks live actor and target permissions when the Admin accepts. RLS is enabled; browser Data API access is not granted.

### CV preview confirmation claims

```mermaid
erDiagram
    users ||--o{ ai_cv_confirmations : "confirms a preview"
    ai_cv_confirmations {
        uuid id PK
        uuid user_id FK "ON DELETE CASCADE"
        string token_hash "unique SHA-256; no raw token"
        timestamptz expires_at
        timestamptz created_at
        timestamptz updated_at
    }
```

The confirmation claim is inserted only after explicit consent and prevents concurrent or later replay. A daily job removes expired hashes after one day. RLS is enabled, with no browser Data API grants.

## Domain D – Learning Roadmap

> **Status authority (2026-10-22):** `learning_progress.status` is authoritative; `roadmap_items.status` is a transactional mirror for roadmap reads. See `docs/decisions/2026-10-22-learning-progress-authority.md`.

```mermaid
erDiagram
    learning_roadmaps {
        uuid id PK
        uuid user_id FK
        string title
        text goal
        string status "active|completed|archived|paused"
        string origin "legacy|ai"
        uuid generation_key "nullable unique"
        text ai_summary "nullable"
        jsonb coverage "nullable score snapshot"
        timestamptz created_at
        timestamptz updated_at
    }
    roadmap_items {
        uuid id PK
        uuid roadmap_id FK
        uuid article_id FK "nullable"
        string title
        text description
        smallint position "unique per roadmap"
        string status "pending|in_progress|completed|skipped"
        jsonb ai_details "nullable stage and resources"
        timestamptz created_at
        timestamptz updated_at
    }
    learning_progress {
        uuid id PK
        uuid roadmap_item_id FK "unique 1:1"
        string status "pending|in_progress|completed|skipped"
        string status_source "manual|course|nullable"
        timestamptz started_at
        timestamptz completed_at
        timestamptz updated_at
    }
    roadmap_item_prerequisites {
        uuid roadmap_item_id PK,FK
        uuid prerequisite_item_id PK,FK "CHECK != self"
    }
    article_completions {
        uuid id PK
        uuid user_id FK "unique with article_id"
        uuid article_id FK
        timestamptz completed_at
        timestamptz created_at
        timestamptz updated_at
    }
    article_enrollments {
        uuid id PK
        uuid user_id FK "unique with article_id"
        uuid article_id FK
        timestamptz started_at
        timestamptz created_at
        timestamptz updated_at
    }
    users ||--o{ learning_roadmaps : "owns"
    learning_roadmaps ||--o{ roadmap_items : "contains"
    articles ||--o{ roadmap_items : "referenced by"
    roadmap_items ||--|| learning_progress : "1:1 progress"
    roadmap_items ||--o{ roadmap_item_prerequisites : "depends on"
    users ||--o{ article_completions : "completes"
    articles ||--o{ article_completions : "completed by"
    users ||--o{ article_enrollments : "starts"
    articles ||--o{ article_enrollments : "started by"
```

---

## Domain E – Premium and Payment

```mermaid
erDiagram
    plans {
        uuid id PK
        string name
        decimal price "NUMERIC(12,2) >= 0"
        char currency "ISO 4217"
        string billing_interval "monthly|annual|one_time"
        string status "active|inactive|deprecated"
        timestamptz created_at
        timestamptz updated_at
    }
    subscriptions {
        uuid id PK
        uuid user_id FK
        uuid plan_id FK
        string status "active|trialing|past_due|cancelled|expired"
        timestamptz current_period_start
        timestamptz current_period_end
        timestamptz created_at
        timestamptz updated_at
    }
    payments {
        uuid id PK
        uuid subscription_id FK "nullable"
        string provider
        string provider_payment_id "unique per provider"
        decimal amount "NUMERIC(12,2) >= 0"
        char currency "ISO 4217"
        string status "pending|succeeded|failed|refunded|disputed"
        timestamptz created_at
        timestamptz updated_at
    }
    webhook_events {
        uuid id PK
        string provider
        string provider_event_id "unique per provider"
        string status "pending|processed|failed|ignored"
        timestamptz processed_at
        timestamptz created_at
    }
    users ||--o{ subscriptions : "subscribes"
    plans ||--o{ subscriptions : "governs"
    subscriptions ||--o{ payments : "paid via"
```

---

## Cross-Domain FK Summary

| FK Column | From Table | References | On Delete |
|-----------|-----------|-----------|-----------|
| user_id | user_roles | users | CASCADE |
| role_id | user_roles | roles | RESTRICT |
| parent_id | categories | categories | RESTRICT |
| author_id | articles | users | RESTRICT |
| category_id | articles | categories | SET NULL |
| published_version_id | articles | article_versions | RESTRICT |
| article_id | article_versions | articles | RESTRICT |
| created_by | article_versions | users | RESTRICT |
| article_id | article_tags | articles | RESTRICT |
| tag_id | article_tags | tags | RESTRICT |
| user_id | bookmarks | users | CASCADE |
| article_id | bookmarks | articles | CASCADE |
| article_version_id | article_attachments | article_versions | RESTRICT |
| user_id | conversations | users | RESTRICT |
| conversation_id | messages | conversations | CASCADE |
| user_id | user_memories | users | RESTRICT |
| user_id | user_cvs | users | CASCADE |
| actor_id | ai_agent_approvals | users | CASCADE |
| target_user_id | ai_agent_approvals | users | CASCADE |
| user_id | ai_cv_confirmations | users | CASCADE |
| source_message_id | user_memories | messages | SET NULL |
| user_id | learning_roadmaps | users | RESTRICT |
| roadmap_id | roadmap_items | learning_roadmaps | CASCADE |
| article_id | roadmap_items | articles | SET NULL |
| roadmap_item_id | learning_progress | roadmap_items | CASCADE |
| roadmap_item_id | roadmap_item_prerequisites | roadmap_items | CASCADE |
| prerequisite_item_id | roadmap_item_prerequisites | roadmap_items | CASCADE |
| user_id | article_completions | users | CASCADE |
| article_id | article_completions | articles | CASCADE |
| user_id | article_enrollments | users | CASCADE |
| article_id | article_enrollments | articles | CASCADE |
| user_id | subscriptions | users | RESTRICT |
| plan_id | subscriptions | plans | RESTRICT |
| subscription_id | payments | subscriptions | RESTRICT |

> Removed: `article_version_id → article_reviews` and `reviewer_id → article_reviews`.
> The `article_reviews` table is dormant (old model). Pending formal drop migration.


## Notebook processing queue (2026-12-02)

## Course quizzes and playlist drafts (2026-12-19)

```mermaid
erDiagram
    articles ||--o| course_quizzes : "has optional quiz"
    course_quizzes ||--o{ course_quiz_versions : "versions"
    course_quizzes }o--o| course_quiz_versions : "published version"
    course_quiz_versions ||--o{ course_quiz_questions : "questions"
    course_quiz_questions ||--|{ course_quiz_options : "four choices"
    course_quiz_versions ||--o{ course_quiz_attempts : "graded attempts"
    users ||--o{ course_quiz_attempts : "submits"
    articles ||--o{ course_video_items : "ordered videos"
    users ||--o{ agent_course_drafts : "authors"
    agent_course_drafts ||--o{ agent_course_draft_videos : "scans"
    agent_course_drafts }o--o| articles : "publishes"
```

Quiz attempts retain the question-set version and selected options after later edits. A course with a published quiz requires an earlier attempt with strictly more than 70% correct answers before a new `article_completions` row is inserted; existing completions are preserved. Drafts scan every playlist page and process summaries in bounded batches. `course_video_items` are read in pages, so the course page does not require one Markdown embed per video.

## Notebook processing queue (2026-12-02)

Migration `2026_12_02_000001_create_notebook_queue_tables.php` adds Laravel infrastructure tables `jobs` and `failed_jobs`. Framework integer IDs and epoch queue timestamps follow Laravel database queue semantics; these are not domain entities. No foreign keys to notebook data: jobs carry only a document ID and safely skip deleted documents. CV tables/data remain unchanged. See [runtime guide](LOCAL_POSTGRES_NOTEBOOK_DEPLOY.md).
