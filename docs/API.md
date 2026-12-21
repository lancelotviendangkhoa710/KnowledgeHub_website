# docs/API.md — KnowledgeHub API Contract

**Version**: 0.8 | **Date**: 2026-11-06
**Status**: AUTH-01, Content, Learning, and AI-05 routes are implemented; verify using the documented suites.

> This document is the frontend/backend boundary once API implementation begins.
> It intentionally does **not** invent endpoints, auth mechanisms, response envelopes, or pagination rules.
> Add an endpoint only after its task is approved and implementation/contract decision exists.

---

## 1. Evidence Audited

| Evidence | Result |
| --- | --- |
| `backend/routes/` | Present: `auth.php`, `content.php`, `learning.php` |
| `backend/app/` | Present: Auth, Content and Learning controllers/services |
| `backend/composer.json` | Present; `laravel/sanctum` provides bearer-token auth |
| `backend/tests/` | Present: Auth, Content and Learning feature/unit tests |
| Tracked endpoint definitions | Auth (3) + Content (21) + Learning (12) routes |

Backend source and tests are tracked. AUTH-01 uses Sanctum bearer tokens; registration creates a pending user and does not activate or issue a token. Content Domain implements all 21 endpoints with full CRUD, versioning, tree categories, tags, bookmarks, and S3 attachments metadata. The Learning routes are implemented; roadmap, item, and prerequisite business rules listed as OPEN QUESTION in `docs/specs/learning/` still require Product/API approval.

---

## 2. Contract Rules

For each approved endpoint, record:

| Field | Required information |
| --- | --- |
| Status | `PROPOSED`, `APPROVED`, or `IMPLEMENTED` |
| Method and path | Exact HTTP method + versioned path |
| Owner/domain | Domain owner from `docs/team/OWNERSHIP.md` |
| Authentication | Exact mechanism and required role/ownership |
| Request schema | Fields, types, required/optional, validation |
| Response schema | Successful JSON structure |
| Error format | Status codes and error schema |
| Pagination | Page/cursor shape, filtering, sorting rules |
| Tests | Contract and authorization coverage |

Rules:

- Do not mark a contract `IMPLEMENTED` until route/controller tests run.
- Do not change an existing method, path, request, or response without cross-domain coordination.
- Do not infer token format, auth package, response envelope, or resource shape before approved implementation.
- Version/API base path remains **TBD** until the Laravel route configuration exists.

---

## 3. API Inventory

Identity/Auth, Content, and Learning progress endpoints are documented below.

| Domain | Owner | Implemented | Approved contract | Notes |
| --- | --- | ---: | ---: | --- |
| Identity/Auth | TEAM_MEMBER_A | 12 | 12 | AUTH-07 Google sign-in (2 browser routes); AUTH-01 registration, login and logout; AUTH-02 profile, password, account deletion and admin user management; role assignment (AUTH-03) deferred |
| Content | TEAM_MEMBER_B | 21 | 21 | Implemented in routes/api/content.php; verified with 37 tests |
| Learning/Engagement | TEAM_MEMBER_C | 12 | 2 | 5 roadmap, 3 item, 2 progress, 2 prerequisite routes; only progress contract approved |
| AI Companion | TBD | 11 | 0 | AI-01..03 V1 implemented in routes/api/ai.php; contract is a V1 draft pending approval; chat is feature-flagged (`AI_CHAT_ENABLED=false`); owner still TBD |
| Payment | TBD | 0 | 0 | Payment implementation absent |

---

## 4. Identity / Auth

**Owner**: `TEAM_MEMBER_A`  
**Authentication**: Laravel Sanctum personal access tokens in `Authorization: Bearer <token>`.

### IMPLEMENTED (backend) - Cookie session mode (AUTH-06)

Backend implemented per `docs/decisions/2026-11-03-session-policy.md` (status Proposed). Bearer tokens
above remain valid for non-browser clients; the web frontend still migrates in a
separate PR, and the endpoint sections after it describe the Bearer behavior.

- **Same origin**: the web app calls `/api/*` (including `/api/sanctum/csrf-cookie`) on its own
  origin; the Next.js server forwards them to the Laravel API. Browsers never call
  the API host directly.
- **CSRF**: `GET /api/sanctum/csrf-cookie` (`204`) sets the `XSRF-TOKEN` cookie. Every
  state-changing request (`POST`, `PUT`, `PATCH`, `DELETE`) from the web app sends
  its value in `X-XSRF-TOKEN` and uses `credentials: 'include'`. A missing or wrong
  value returns `419`.
- **Login** (`POST /api/auth/login`): a stateful web request starts a session cookie
  (`HttpOnly`, `Secure` outside local dev, `SameSite=Lax`) and returns `200` with
  `data.user` and **no** `data.token`. A request without stateful headers keeps the
  current behavior and receives `data.token`.
- **Logout** (`POST /api/auth/logout`): invalidates the current session (or deletes
  the current token for Bearer clients); `200`, `data: null`.
- **Current user** (`GET /api/me`): the web app uses it at startup to learn whether
  it is signed in; `401` means no valid session.
- **Lifetime**: idle timeout 30 minutes (renewed on activity, value to be confirmed)
  and absolute lifetime 12 hours; an expired session returns `401`. Personal access
  tokens expire after 720 minutes.
- **Revocation**: password change, password reset, status change away from `active`, role change and
  account deletion end the affected user's other sessions and tokens, as they do for
  tokens today.
- **Error format**: unchanged (`401` unauthenticated, `403` forbidden, `419` CSRF,
  `422` validation, `429` throttled).

### IMPLEMENTED - POST `/api/auth/register`

Guest-only registration accepts `name`, `email`, `password`, and
`password_confirmation` (and `captcha_token`, see AUTH-09). Email is trimmed and
lowercased before validation. A successful request returns `201` with
`data.email`; the new account has `status=pending`, only the `user` role, and is
sent a verification email. No token is issued. Requests that already carry an
authenticated credential are rejected with `403`. Validation failures return
`422` with Laravel's `errors` object, including duplicate active emails.

### IMPLEMENTED - POST `/api/auth/login`

Guest login accepts `email`, `password` and, when asked for, `captcha_token`. Only a non-deleted user with
`status=active` and a matching password receives `200` with `data.user` and a
one-time plain token in `data.token`; the stored token is hashed. Invalid
credentials and `inactive` or `banned` accounts return `422` with a generic
credentials error. A `pending` account with the right password returns `403`
`email_not_verified`. After 3 failures for one email and IP the request needs
`captcha_token` (`422` `captcha_required`); the 10th failure locks that pair for
15 minutes (`429` `too_many_attempts` with `retry_after`). Login is throttled: five attempts per minute per email + source IP pair,
and twenty-five attempts per minute per public source IP (not applied to a private or
internal address: behind a proxy that does not forward the client IP it stands for
every visitor); a throttled request returns
`429`. Requests that already carry an authenticated credential are rejected
with `403`.

### IMPLEMENTED - Email verification and password recovery (AUTH-09)

Public routes (Guest, User, Contributor and Admin alike); the signed link or the
reset token is the proof. Success answers use `{status: "success", message, data}`.
Errors use `{status: "error", code, message}`; validation errors use Laravel's
`errors` object (`422`).

| Method and path | Body | Success | Error codes |
| --- | --- | --- | --- |
| POST `/api/auth/email/verification-notification` | `email`, `captcha_token` | `202`, `data: null` | `captcha_failed`, `captcha_unavailable`, `resend_cooldown` |
| POST `/api/auth/email/verify` | `id`, `hash`, `expires`, `signature`, `password` | `200`, `data.result`: `verified` or `already_verified` | `link_invalid`, `link_expired`, `password_required`, `wrong_password` (`422`), `too_many_attempts` (`429`) |
| POST `/api/auth/forgot-password` | `email`, `captcha_token` | `200`, `data: null` | `captcha_failed`, `captcha_unavailable`, `resend_cooldown` |
| POST `/api/auth/reset-password/check` | `email`, `token` | `200`, `data: null` | `link_expired` (`422`) |
| POST `/api/auth/reset-password` | `email`, `token`, `password`, `password_confirmation` | `200`, `data: null` | `link_expired` (`422`) |

- `captcha_failed` is `422`, `captcha_unavailable` is `503`. Registration takes the
  same CAPTCHA. Without a secret on a local or test machine the check is off.
- `resend_cooldown` is `429` with `retry_after`: one email per address and per
  public IP every 60 seconds.
- A `pending` account is activated only with the password set at registration.
  `password` may be left out to learn the state of a link (`password_required`
  means the form should ask for it; that answer carries the account `email`). 10 wrong passwords block for 15 minutes.
- Forgot-password sends a `pending` account a reset link; completing it sets the
  new password and activates the account.
- Resend and forgot-password answer the same whether or not the account exists.
- Links last 60 minutes. A reset signs out other sessions and deletes tokens;
  changing the password in the profile also cancels a pending reset link.
- Verification never lifts `inactive` or `banned`.

### IMPLEMENTED - POST `/api/auth/logout`

Requires a valid Sanctum bearer token. The current token is deleted and the
endpoint returns `200` with `data: null`. Missing, invalid, or revoked tokens
return `401`; other tokens belonging to the same user remain valid.

**Tests**: `backend/tests/Feature/Auth/AuthTest.php` covers registration,
normalization, duplicate and soft-deleted email behavior, pending-login
rejection, guest-only authorization failures, login throttling, token issuance,
and current-token-only revocation.

### IMPLEMENTED - GET `/api/auth/google/redirect` and `/api/auth/google/callback` (AUTH-07)

Browser navigations for "Continue with Google" (decision: `docs/decisions/2026-11-13-google-sign-in.md`).
They are web routes, not JSON endpoints, and are reached through the same `/api` proxy.

- `redirect`: `302` to Google's consent screen. Without `GOOGLE_CLIENT_ID` it answers `302 /login?error=google_not_configured`.
- `callback`: needs the `state` Google echoes back (no per-IP throttle: behind the proxy all visitors share one IP). Always answers `302` to a relative URL:
  - `/login?from=google` on success: a cookie session is started (same limits as the password login); the login page shows a waiting line and forwards the signed-in visitor.
  - `/login?error=google_failed` (consent denied, bad or expired state, Google error), `google_unverified` (email not verified by Google), `google_email_unconfirmed` (verified, but Google does not vouch for ownership: not Gmail and no matching hosted domain), `google_unavailable` (the account exists but is not `active`) or `google_domain_not_allowed` (no account yet and the email domain is not in `GOOGLE_ALLOWED_DOMAINS`) or `google_too_many_signups` (the per-IP or overall hourly limit on new accounts is reached).
- A verified email without an account, on an allowed domain (default `*.edu`, `*.edu.vn`; configurable, empty = no limit) and under the new-account limits (per public IP per day, default 3; overall per hour, default 30), creates an `active` account with the `user` role; an `active` account is reused with its roles; any other status is refused. Accounts are matched by lowercased email only.
- A Google-only account has no usable password, so password login, change-password, account deletion and admin role changes (which ask for the current password) are not possible for it yet.

### IMPLEMENTED - GET `/api/me`

Requires a Sanctum bearer token. Returns `200` with `data.user`
(`id`, `name`, `email`, `status`, `roles`, `created_at`) for the authenticated
user only; no user id is accepted from the client. Never returns the password
hash or tokens. Missing or revoked token returns `401`.

### IMPLEMENTED - PATCH `/api/me`

Updates the caller's profile. The only editable field is `name` (required,
string, max 255). Any other key in the payload (`email`, `status`, `roles`,
`id`, `user_id`, `password`, ...) is rejected with `422` and nothing is
written. Returns `200` with the updated `data.user`. Email change and extra
profile columns are deferred: the `users` table has no such columns and the
schema is unchanged.

### IMPLEMENTED - PUT `/api/me/password`

Body: `current_password`, `password` (min 8, must differ from the current
one), `password_confirmation`. A wrong `current_password` returns `422` and the
stored hash is untouched. On success every other token of the user is revoked;
the token used for the request stays valid. Returns `200` with `data: null`.
Throttled to 6 requests per minute (`429`).

### IMPLEMENTED - DELETE `/api/me`

Body: `current_password`. Soft-deletes the account (`deleted_at`), revokes all
its tokens and returns `200` with `data: null`. Conversations, payments,
roadmaps and other dependent rows are retained (RESTRICT foreign keys); the
account can no longer sign in and its email may be registered again. The last
active administrator cannot delete their account (`422`). Wrong password
returns `422`. Throttled to 6 requests per minute.

### IMPLEMENTED - GET `/api/admin/users`

Admin only (`403` for User/Contributor, `401` for Guest). Query: `status`
(`active|inactive|banned|pending`), `role` (`user|contributor|admin`),
`search` (name/email substring, max 100), `per_page` (1-100, default 20),
`sort` (`oldest` default, or `newest`) and `created_within_days` (1-365, only users who joined
in the last N days; used to review new sign-ups). Soft-deleted users are excluded. Returns
`{ status, data: [user...], meta: { current_page, last_page, per_page, total } }`.

### IMPLEMENTED - GET `/api/admin/users/{id}`

Admin only. `{id}` must be a UUID. Returns `data.user`. Soft-deleted or
malformed ids return `404`.

### IMPLEMENTED - PATCH `/api/admin/users/{id}/status`

Admin only. Body: `status` in `active|inactive|banned`; other keys are
rejected with `422`. Moving a user away from `active` revokes all their tokens.
A `pending` account can only be moved to `active` (this is how accounts are
activated). An admin cannot change their own status (`403`). Roles are changed
through the endpoint below.

### IMPLEMENTED - PUT `/api/admin/users/{id}/role`

Admin only (`401` for Guest, `403` for User/Contributor; an admin cannot change
their own role). Throttled to 6 requests per minute (`429`). Body:
`role` in `user|contributor|admin` and optional `current_password`; other keys
are rejected with `422`. New accounts have exactly one role; legacy accounts
may hold several rows in `user_roles` (`data.user.roles` is an array), and this
call replaces all of them with the requested role (same single role again is a
no-op). Granting or revoking `admin` requires the acting
admin's `current_password`. Fails with `422` when the target is `pending` or
`banned`, or when it would remove the last active admin; soft-deleted or
malformed ids return `404`. A change revokes all of the target's tokens. The
change is logged to the application log (actor, target, old and new role); no
audit table exists yet. Returns `data.user`.

**AUTH-03 tests**: `backend/tests/Feature/Auth/AdminUserRoleTest.php` (RBAC for
all four actors, own-role guard, password confirmation, last-admin guard,
legacy multi-role targets, missing role row, throttling, token revocation; the
last-admin guard is tested at service level only, as the API cannot reach it).

**AUTH-02 tests**: `ProfileTest.php` (ownership, mass-assignment, password,
deletion, last-admin guard) and `AdminUserTest.php` (RBAC for all four actors,
filters, pagination, token revocation, strict payload).

---

## 5. Content Domain (TEAM_MEMBER_B)

### IMPLEMENTED — GET /api/v1/articles
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: None (Public)
- **Query Parameters**:
  - `category_slug` (string, optional)
  - `category_id` (uuid, optional)
  - `tag_slug` (string, optional)
  - `tag_id` (uuid, optional)
  - `search` (string, optional - searches title)
  - `author_id` (uuid, optional)
  - `sort` (string, `latest`|`oldest`, default `latest`)
  - `per_page` (integer, default 15)
  - `my_articles` (boolean, requires authenticated Contributor/Admin)
- **Success — 200 OK**:
```json
{
  "current_page": 1,
  "data": [
    {
      "id": "uuid",
      "author_id": "uuid",
      "category_id": "uuid",
      "published_version_id": "uuid",
      "slug": "getting-started",
      "status": "published",
      "published_at": "2026-11-03T00:00:00Z",
      "author": { "id": "uuid", "name": "Author Name" },
      "category": { "id": "uuid", "name": "Programming", "slug": "programming" },
      "published_version": { "id": "uuid", "version_no": 1, "title": "Getting Started", "content": "..." },
      "tags": [{ "id": "uuid", "name": "PHP", "slug": "php" }]
    }
  ],
  "per_page": 15,
  "total": 1
}
```
- **Tests**: `tests/Feature/Content/ArticleApiTest.php`

---

### Course management and recovery

- `GET /api/v1/contributor/courses` requires a contributor or admin. Contributors see their own courses; admins see all courses. Supports `page`, `per_page` (1–100), `status`, and `search`.
- `GET /api/v1/contributor/courses?trashed=only` lists soft-deleted courses for admins only.
- `POST /api/v1/contributor/courses/{article}/restore` restores a soft-deleted course for admins only. Its prior publication state and associated learning data are retained. Active or missing courses return 404.
- Deletion is soft deletion; deleted courses are unavailable to readers until restored. There is no permanent deletion endpoint in this workflow.

### IMPLEMENTED — GET /api/v1/articles/{slugOrId}
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: None for published; author/admin required for draft/archived
- **Success — 200 OK**:
```json
{
  "status": "success",
  "data": {
    "id": "uuid",
    "slug": "getting-started",
    "status": "published",
    "published_version": {
      "id": "uuid",
      "version_no": 1,
      "title": "Getting Started",
      "content": "Full article markdown content...",
      "attachments": []
    }
  }
}
```
- **Errors**:
  - 404: Not Found
  - 403: Forbidden (Draft or archived article viewed by non-author)
- **Tests**: `tests/Feature/Content/ArticleApiTest.php`

---

### IMPLEMENTED — POST /api/v1/articles
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Authenticated Contributor or Admin
- **Request**:
```json
{
  "title": "Clean Code Principles",
  "content": "Comprehensive markdown content...",
  "category_id": "uuid (optional)",
  "slug": "custom-slug (optional)",
  "tags": ["clean-code", "best-practices"]
}
```
- **Success — 201 Created**:
```json
{
  "status": "success",
  "message": "Article draft created successfully.",
  "data": {
    "id": "uuid",
    "status": "draft",
    "slug": "clean-code-principles",
    "published_version_id": null
  }
}
```
- **Errors**:
  - 401: Unauthenticated
  - 403: Forbidden (Learners cannot create articles)
  - 422: Validation failure
- **Tests**: `tests/Feature/Content/ArticleApiTest.php`

---

### IMPLEMENTED — POST /api/v1/articles/{article}/versions
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Author Contributor or Admin
- **Request**:
```json
{
  "title": "Clean Code Principles (2nd Edition)",
  "content": "Updated markdown content...",
  "category_id": "uuid (optional)",
  "tags": ["clean-code", "architecture"]
}
```
- **Success — 200 OK**:
```json
{
  "status": "success",
  "message": "New article version created successfully.",
  "data": {
    "id": "uuid",
    "article_id": "uuid",
    "version_no": 2,
    "title": "Clean Code Principles (2nd Edition)",
    "content": "..."
  }
}
```
- **Tests**: `tests/Feature/Content/ArticleApiTest.php`

---

### IMPLEMENTED — POST /api/v1/articles/{article}/publish
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Author Contributor or Admin
- **Request**:
```json
{
  "version_id": "uuid (optional - defaults to latest version)"
}
```
- **Success — 200 OK**:
```json
{
  "status": "success",
  "message": "Article published successfully.",
  "data": {
    "id": "uuid",
    "status": "published",
    "published_version_id": "uuid",
    "published_at": "2026-11-03T01:00:00Z"
  }
}
```
- **Errors**:
  - 422: Validation failure (e.g. version does not belong to this article)
- **Tests**: `tests/Feature/Content/ArticleApiTest.php`

---

### IMPLEMENTED — POST /api/v1/articles/{article}/archive
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Author Contributor or Admin
- **Success — 200 OK**:
```json
{
  "status": "success",
  "message": "Article archived successfully.",
  "data": { "id": "uuid", "status": "archived" }
}
```
- **Tests**: `tests/Feature/Content/ArticleApiTest.php`

---

### IMPLEMENTED — DELETE /api/v1/articles/{article}
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Author Contributor or Admin (Soft deletes)
- **Success — 200 OK**:
```json
{
  "status": "success",
  "message": "Article deleted successfully."
}
```
- **Tests**: `tests/Feature/Content/ArticleApiTest.php`

---

### IMPLEMENTED — GET /api/v1/categories
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: None (Public)
- **Success — 200 OK**:
```json
{
  "status": "success",
  "data": [
    {
      "id": "uuid",
      "name": "Programming",
      "slug": "programming",
      "parent_id": null,
      "articles_count": 5,
      "children": [
        {
          "id": "uuid",
          "name": "PHP",
          "slug": "php",
          "parent_id": "uuid",
          "articles_count": 3
        }
      ]
    }
  ]
}
```
- **Tests**: `tests/Feature/Content/CategoryApiTest.php`

---

### IMPLEMENTED — POST /api/v1/categories
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Admin only
- **Request**:
```json
{
  "name": "DevOps",
  "slug": "devops (optional)",
  "parent_id": "uuid (optional)"
}
```
- **Success — 201 Created**:
```json
{
  "status": "success",
  "message": "Category created successfully.",
  "data": { "id": "uuid", "name": "DevOps", "slug": "devops" }
}
```
- **Tests**: `tests/Feature/Content/CategoryApiTest.php`

---

### IMPLEMENTED — GET /api/v1/tags
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: None (Public)
- **Success — 200 OK**: paginated list of tags with `articles_count`.
- **Tests**: `tests/Feature/Content/TagApiTest.php`

---

### IMPLEMENTED — POST /api/v1/tags
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Contributor or Admin
- **Request**: `{ "name": "PostgreSQL", "slug": "postgresql" }`
- **Success — 201 Created**
- **Tests**: `tests/Feature/Content/TagApiTest.php`

---

### IMPLEMENTED — GET /api/v1/bookmarks
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Authenticated User
- **Success — 200 OK**: paginated list of user's bookmarked published articles.
- **Tests**: `tests/Feature/Content/BookmarkApiTest.php`

---

### IMPLEMENTED — POST /api/v1/articles/{articleId}/bookmark
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Authenticated User
- **Success — 201 Created**: `{ "status": "success", "message": "Article bookmarked successfully." }`
- **Errors**: 404 if article not found or not published.
- **Tests**: `tests/Feature/Content/BookmarkApiTest.php`

---

### IMPLEMENTED — DELETE /api/v1/articles/{articleId}/bookmark
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Authenticated User
- **Success — 200 OK**: `{ "status": "success", "message": "Bookmark removed successfully." }`
- **Tests**: `tests/Feature/Content/BookmarkApiTest.php`

---

### IMPLEMENTED — POST /api/v1/versions/{version}/attachments
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Author Contributor or Admin
- **Request**:
```json
{
  "object_key": "courses/materials/doc1.pdf",
  "file_name": "doc1.pdf",
  "mime_type": "application/pdf",
  "size_bytes": 1048576
}
```
- **Success — 201 Created**
- **Tests**: `tests/Feature/Content/AttachmentApiTest.php`

---

### IMPLEMENTED — DELETE /api/v1/attachments/{attachmentId}
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Author Contributor or Admin
- **Success — 200 OK**
- **Tests**: `tests/Feature/Content/AttachmentApiTest.php`

---

### IMPLEMENTED — Placement-test question bank (ASM-01)
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Contributor (own questions) or Admin (all). A plain user gets `403`; another contributor's question answers `404`.

| Method | Path | Notes |
|--------|------|-------|
| `GET` | `/api/v1/assessment/questions?track=&status=&level=&q=` | Newest first, with `options` and `author`; `meta.tracks`, `meta.levels`. |
| `POST` | `/api/v1/assessment/questions` | Creates a **draft**. `201`. |
| `GET` | `/api/v1/assessment/questions/{question}` | One question. |
| `PUT` | `/api/v1/assessment/questions/{question}` | Replaces fields and the whole option list. |
| `POST` | `/api/v1/assessment/questions/{question}/publish` | Status `published`; first `published_at` kept. |
| `POST` | `/api/v1/assessment/questions/{question}/archive` | Status `archived` (no longer used by the test). |
| `DELETE` | `/api/v1/assessment/questions/{question}` | `204`; options cascade. |

```json
{
  "track": "data-engineer",
  "skill": "SQL",
  "level": "beginner",
  "prompt": "Câu lệnh nào đếm số đơn theo khách hàng?",
  "explanation": "GROUP BY gom nhóm.",
  "options": [{ "body": "GROUP BY customer_id", "is_correct": true }, { "body": "ORDER BY customer_id", "is_correct": false }]
}
```
`options`: 2–6 items, unique bodies, exactly one `is_correct`. `422` otherwise.
Sample data: `php artisan db:seed --class=AssessmentQuestionSeeder` (18 published questions).
- **Tests**: `tests/Feature/Content/AssessmentQuestionTest.php`

---

### IMPLEMENTED — Placement test for newcomers (ASM-02)
- **Owner**: `TEAM_MEMBER_B`

| Method | Path | Auth | Notes |
|--------|------|------|-------|
| `GET` | `/api/v1/assessment/tracks` | Public | Per track: published `counts` per level, `ready` (≥ 2 per level), `question_count`. `meta.pass_rate` = 0.6. |
| `GET` | `/api/v1/assessment/tracks/{track}/questions` | Signed in | Up to 4 random published questions per level, easiest first, **without** correct answers; options come in random order. `422` if the track is not ready. Throttle 30/min. |
| `POST` | `/api/v1/assessment/attempts` | Signed in | `{ "track": "...", "answers": [{ "question_id": "uuid", "option_id": "uuid\|null" }] }` → graded attempt, `201`. Every level must have as many answers as the questions endpoint hands out (unanswered = `option_id` null, counted wrong); otherwise, or if a question or option changed meanwhile, `422`. Throttle 20/min. |
| `GET` | `/api/v1/assessment/attempts` | Signed in | Caller's last 20 attempts (summary). |
| `GET` | `/api/v1/assessment/attempts/{attempt}` | Owner | Full result; another user's attempt answers `404`. |

Placement is rule based: a level is passed at ≥ 60 % correct. Passing beginner places the user at
intermediate; passing beginner and intermediate places them at advanced. `results.recommended_template`
is the frontend roadmap template id (`<track>-foundation|intermediate|senior`).
- **Tests**: `tests/Feature/Content/PlacementTestTest.php`

---

### IMPLEMENTED — Career orientation quiz (CAR-01)
- **Owner**: `TEAM_MEMBER_B`
- **Authentication**: Public. Nothing is stored; no database table.

| Method | Path | Notes |
|--------|------|-------|
| `GET` | `/api/v1/career/meta` | Majors (`key`, `label`, `group`) and counts (careers, questions, `max_questions`). |
| `POST` | `/api/v1/career/step` | `{ "major": "httt", "answers": [{ "question_id": "q4", "option": 0 }] }`; `option: null` = "Mình chưa rõ". No throttle (guests share the proxy IP; the step only reads a JSON file). |

Both endpoints use the usual envelope `{ status, message, data }`. For `step`, `data` is either `{ done: false, answered, max_questions, question: { id, group, prompt, hint, options: [{ index, text }] } }`
(no scores are sent) or `{ done: true, answered, unsure_count, result: { careers: [3 × { key, label, field, description, percent, placement_track }], reasons, major_matches } }`.
Data: `backend/resources/data/career-orientation.json` (27 careers, 13 majors, 23 questions, each option with points per career).
Next question = the unasked one whose options separate the two leading careers most; two "not sure" in a row bring an easy question;
stop at 16 questions, or from 9 on when the leader is 10 percentage points ahead.
- **Tests**: `tests/Feature/Content/CareerOrientationTest.php`

---

## 6. Learning / Engagement

**Common authentication**: all routes below use `auth:sanctum` Bearer tokens. Owner of the parent roadmap or an Admin may access. Token issuance/login is implemented by Identity/Auth AUTH-01; Learning tests use Sanctum test authentication and a real token regression test.

**Common success envelope**: `{ "status": "success", "data": ... }`. Prerequisite mutation errors use `{ "status": "error", "message": "..." }`; Laravel validation errors use `{ "message": "...", "errors": { ... } }`.

**Open decisions**: see OQ-01..OQ-08 in `docs/specs/learning/`. OQ-05 is resolved (see the progress section and `docs/decisions/2026-10-22-learning-progress-authority.md`); the remaining OQs still need Product/API approval.

### IMPLEMENTED — Roadmaps

| Method | Path | Request | Success | Main errors |
|---|---|---|---|---|
| GET | `/api/learning/roadmaps` | Optional `mine=1`, `origin=legacy\|ai` | 200, `data` array; owner sees own, Admin sees all unless `mine=1`; items ordered by `position` | 401, 422 |
| POST | `/api/learning/roadmaps` | `title` required, `goal` required, `status` optional enum | 201, `data` roadmap with `items` | 401, 422 |
| GET | `/api/learning/roadmaps/{roadmap}` | UUID path | 200, `data` roadmap with items | 401, 404 foreign/unknown |
| PUT | `/api/learning/roadmaps/{roadmap}` | partial `title`, `goal`, `status` | 200, `data` roadmap | 401, 404, 422 |
| DELETE | `/api/learning/roadmaps/{roadmap}` | — | 200, `{ "status": "success" }`; cascades items/progress/prerequisite edges | 401, 404 |

`user_id` is derived from the authenticated actor and is never accepted from the payload. Invalid/non-UUID path values return 404 before any database query. Create/update state transitions, quota, and archived-edit rules remain OQ-01/OQ-02.

### IMPLEMENTED — Roadmap items

| Method | Path | Request | Success | Main errors |
|---|---|---|---|---|
| POST | `/api/learning/roadmaps/{roadmap}/items` | `title` required, `position` required integer 0..65535, optional `article_id`/`description`; `status` must be omitted | 201, `data` item (status defaults to `pending`) | 401, 404 foreign roadmap, 422 validation/position conflict/status supplied |
| PUT | `/api/learning/roadmaps/{roadmap}/items/{item}` | partial `title`/`description`/`article_id`/`position`; `status` must be omitted | 200, `data` item | 401, 404 foreign/mismatched item, 422 validation/position conflict/status supplied |
| DELETE | `/api/learning/roadmaps/{roadmap}/items/{item}` | — | 200, `{ "status": "success" }`; cascades progress/edges | 401, 404 |

Position uniqueness is enforced by `(roadmap_id, position)`; the application maps a concurrent unique violation to a 422 `position` validation error rather than a 500. `article_id` must reference a non-soft-deleted article; published/draft/visibility rules remain OQ-04. Item `status` is read-only through this API: it mirrors `learning_progress.status` and is written only by the progress endpoint. Sending `status` to an item endpoint returns 422.

### IMPLEMENTED — Prerequisites

| Method | Path | Request | Success | Main errors |
|---|---|---|---|---|
| POST | `/api/learning/roadmap-items/{item}/prerequisites` | `prerequisite_item_id` required UUID | 201, `data: { roadmap_item_id, prerequisite_item_id }` | 401, 403 foreign item, 404 missing/foreign prerequisite, 409 duplicate, 422 self/cycle |
| DELETE | `/api/learning/roadmap-items/{item}/prerequisites/{prerequisite}` | UUID paths | 200, `{ "status": "success" }` | 401, 403 foreign item, 404 missing/foreign prerequisite/edge |

The full graph for the roadmap is validated before insert. Concurrent edge additions are serialized by locking the roadmap's items; a cycle created by two simultaneous requests is rejected by the second transaction. Cross-roadmap prerequisites are rejected in the current implementation; whether cross-roadmap should be allowed remains OQ-06. Batch endpoints are not implemented.

### IMPLEMENTED — GET `/api/learning/roadmap-items/{item}/progress`

**Owner**: `TEAM_MEMBER_C`
**Authentication**: `auth:sanctum` Bearer token. Owner of the parent roadmap or Admin only. Token issuance/login is not yet implemented; see the common authentication note above.

**Success — 200**

```json
{
  "status": "success",
  "data": {
    "id": "uuid",
    "roadmap_item_id": "uuid",
    "status": "in_progress",
    "started_at": "2026-10-21T10:00:00.000000Z",
    "completed_at": null,
    "updated_at": "2026-10-21T10:00:00.000000Z"
  }
}
```

`data` is `null` when no tracker exists. GET never creates a tracker.

**Errors**: `401` unauthenticated; `403` foreign item; `404` absent item. No foreign tracker data is exposed.

### IMPLEMENTED — PATCH `/api/learning/roadmap-items/{item}/progress`

**Owner**: `TEAM_MEMBER_C`
**Authentication**: same as GET.

**Request**

```json
{ "status": "pending|in_progress|completed|skipped" }
```

**Success — 200**: standard `{ "status": "success", "message": "...", "data": { ...progress } }` envelope.

**Errors**: `401` unauthenticated; `403` foreign item; `404` absent item; `422` missing or invalid `status`.

**Progress decision (OQ-05)**:

- `learning_progress.status` is authoritative. In the same transaction this endpoint also updates `roadmap_items.status` as a denormalized mirror for roadmap reads. Item create/update endpoints reject `status`.
- All transitions among `pending`, `in_progress`, `completed`, `skipped` are allowed.
- Entering `in_progress` sets `started_at` only if it is null. It is never reset by this endpoint.
- Entering `completed` sets `completed_at`; every non-completed status clears it.
- Same-status `completed` retry keeps the original `completed_at`; every non-completed status clears it.
- A database transaction locks the parent item before find-or-create. The unique `roadmap_item_id` constraint remains the final 1:1 guard. Same-status retry returns one canonical tracker row.
- No enrollment, course progress, time spent, bookmark sync, or roadmap auto-completion occurs.

> **Resolution**: OQ-05 was resolved on 2026-10-22 by explicit user authorization. See `docs/decisions/2026-10-22-learning-progress-authority.md`. The data migration `2026_10_22_000001_sync_roadmap_item_status_with_progress.php` backfills item statuses from progress rows and normalizes items without progress to `pending`.

**Tests**: `backend/tests/Feature/Learning/RoadmapProgressTest.php`.

### Course completion and learning activity (ACT-BE-01..05)

Owner-only: every route reads and writes the caller's own rows, whatever their role.

| Method | Path | Notes |
|--------|------|-------|
| `PUT` | `/api/learning/articles/{article}/completion` | Mark a published course as completed. Idempotent: a retry keeps the first `completed_at`. `404` if the article is not published. Throttle 60/min. |
| `DELETE` | `/api/learning/articles/{article}/completion` | Unmark. Always `204`, also when nothing was marked. Throttle 60/min. |
| `GET` | `/api/learning/completions?article_ids[]=uuid` | Caller's completions (`article_id`, `completed_at`), newest first; `article_ids` optional, max 100. |

Marking also completes the caller's own roadmap steps that link the same article (skipped steps unchanged); unmarking moves completed ones back to `in_progress`. Both happen in one transaction.

`GET /api/learning/activity` counts completed roadmap steps and completed courses per Vietnam day. A step whose article was also marked as a course the same Vietnam day is counted once. `GET /api/learning/activity/recent` returns both kinds with `type`: `roadmap_step` (has `item_*`, `roadmap_*`) or `course` (`item_*` and `roadmap_*` are null).

**Tests**: `backend/tests/Feature/Learning/ArticleCompletionTest.php`, `LearningActivityTest.php`.

---

## 7. AI Companion / Roadmap Assistant

### IMPLEMENTED — Conversation-based personalized roadmap

`POST /api/ai/conversations/{conversation}/roadmaps/preview` and
`POST /api/ai/conversations/{conversation}/roadmaps/confirm` require Sanctum and an
owner-scoped conversation. A foreign conversation returns 404, including for
Admin; guests receive 401. The new flow does not change the two older AI-05
endpoints below.

Preview reads at most 20 recent chat turns and 10 active explicit memories. It
uses the existing FastAPI/DeepSeek service to extract goal, level, weeks, weekly
hours, constraints and 1–12 skills. If essentials are missing, it returns
`data: {"state":"needs_input","question":"...","missing_fields":[...]}` and
stores the question as an assistant message. Otherwise it retrieves multiple
published course candidates, ranks them, composes 4–12 ordered stages, searches
official documentation for uncovered skills, and returns:

```json
{
  "status": "success",
  "data": {
    "state": "ready",
    "preview_token": "opaque encrypted token",
    "expires_at": "ISO-8601 timestamp",
    "draft": {
      "title": "Data engineer path",
      "summary": "A practical plan",
      "goal": "Become a data engineer",
      "items": [{"position": 1, "title": "SQL", "description": "Practice queries", "stage_title": "Foundation", "skills": ["SQL"], "estimated_minutes": 1440, "article_id": "published-course-uuid-or-null", "course": {"id": "published-course-uuid", "title": "Published title", "url": "/courses/slug"}, "external_resources": []}],
      "coverage": {"internal_percent": 75, "external_percent": 0, "overall_percent": 75, "gaps": ["Airflow"], "skills": [{"skill": "SQL", "internal": 100, "external": 0, "evidence": ["Published title — Published course title or tag"]}], "resource_status": "ok"}
    }
  }
}
```

Numbers above illustrate the response shape, not a hardcoded result. Scores are
deterministic averages of per-skill evidence: title/tag match 100%, published
content/category match 75%, related-term match 50%, no match 0%. Verified
external material fills only the uncovered portion and is reported separately.
`resource_status=unavailable` means web retrieval could not be verified; no URL
is invented. A score describes resource fit, not learner mastery. Preview does
not create a Learning roadmap. Companion previews are limited to 10 requests
per minute per user.

Confirm accepts `{ "preview_token": "..." }` only. The token binds user,
conversation and generation key, expires after 30 minutes, and prevents client
changes to the preview. Laravel rechecks published course IDs and external URL
accessibility before one transaction saves the roadmap and items. Success is
201; a replay of the same token returns the same roadmap with 200. Invalid or
expired tokens return 422, changed resources return 409, and provider failures
return 502/503/504. The saved response includes `origin=ai`, `ai_summary`,
`coverage`, and each item's `ai_details` (stage, skills, estimated minutes,
canonical course snapshot and verified external resources). On later Learning
reads, a course link is returned only while the article remains published.
Previously saved roadmaps have `origin=legacy`; no old data is reclassified.

The independent form in `/ai/companion` uses two additional authenticated
endpoints. `POST /api/ai/roadmaps/form-preview` accepts multipart fields
`career_goal` (3–500 characters), `current_level` (free text, 3–200),
optional `target_job_requirements` (up to 5000 characters), `weeks` (1–104),
`hours_per_week` (1–80), and optional `cv_file` (PDF, at most 2 MiB).
It returns the same `state=ready`, `draft`, `preview_token`, `expires_at`
envelope as the conversation preview. The PDF is parsed in memory by FastAPI;
blank/scanned/encrypted or malformed PDFs receive 422. The draft includes
`week_start`/`week_end`, total item minutes equal to the requested study budget,
and optional `cv_analysis` with quoted skill evidence, gaps, recommendations,
an encouraging CV comment and a deterministic CV evidence percentage. Raw PDF
and extracted CV text are not stored. `POST /api/ai/roadmaps/form-confirm` accepts only
`{ "preview_token": "..." }`; it saves without a conversation link and has
the same owner binding, 30-minute expiry, course/resource recheck and
idempotent 201/200 behavior. Unauthorized requests return 401, invalid input
422, changed sources 409, rate limit 429 and service errors 502/503/504.

### IMPLEMENTED — POST `/api/ai/roadmaps/preview`

**Owner**: TEAM_MEMBER_C

**Authentication**: `auth:sanctum` Bearer token. Laravel calls the separate FastAPI service using a private service token; the DeepSeek key stays in that service only.

**Request**

```json
{
  "goal": "Become a Data Engineer",
  "level": "beginner",
  "weeks": 24,
  "hours_per_week": 8,
  "job_postings": ["Pasted job requirements text"]
}
```

**Success — 200**

Returns a 4-12 step personalized draft; no roadmap is persisted. Optional job postings accept up to 5 strings, 5000 characters each, with a combined maximum of 15000 characters. Laravel returns a field-level 422 validation error if the combined limit is exceeded. Laravel sends only a backend-selected read-only allowlist of up to 100 published catalog IDs and titles. Draft items use `article_id: null`; no resource ID is inferred or created. Provider metadata contains no credentials.

**Errors**: `401` unauthenticated; `422` invalid input; `502` provider rejection/invalid output; `503` provider unavailable or missing configuration; `504` timeout.

**Rate limit**: Non-admin users are limited to 10 requests per minute per user. Admins are exempt from the application limiter.

### IMPLEMENTED — POST `/api/ai/roadmaps/confirm`

**Owner**: TEAM_MEMBER_C
**Authentication**: `auth:sanctum`; User, Contributor, or Admin may save a roadmap owned by that authenticated actor. Guests receive `401`.

**Request**

```json
{
  "goal": "Prepare for a data role",
  "title": "Personal plan",
  "summary": "A preview-only summary",
  "items": [
    { "position": 1, "title": "SQL", "description": "Practice queries", "skills": [] },
    { "position": 2, "title": "Python", "description": "Build data scripts", "skills": ["pandas"] },
    { "position": 3, "title": "Spark", "description": "Process datasets", "skills": ["Spark"] },
    { "position": 4, "title": "Airflow", "description": "Schedule pipelines", "skills": ["Airflow"] }
  ]
}
```

Validation limits: `goal` 3-500 characters; `title` 1-255; `summary` 1-5000; `items` is an ordered list of 4-12 entries with sequential positions starting at 1; item title 1-255; description 1-5000; `skills` must be present as an array (empty is allowed) with at most 30 strings, each at most 100 characters. `article_id` is prohibited.

**Success — 201**

```json
{
  "status": "success",
  "message": "Roadmap saved successfully.",
  "data": {
    "id": "uuid",
    "user_id": "uuid",
    "title": "Personal plan",
    "goal": "Prepare for a data role",
    "status": "active",
    "items": [
      { "id": "uuid", "roadmap_id": "uuid", "title": "SQL", "description": "Practice queries", "position": 1 }
    ]
  }
}
```

The summary is preview-only because the Learning schema has no summary field. Skills are appended to item descriptions because the Learning schema has no skills column; all validated skills are retained. The roadmap and all items are created in one transaction, so a failure while creating any item rolls back the entire save.

**Errors**

| Status | Condition | Response |
|---|---|---|
| 401 | Guest request | Standard unauthenticated API error |
| 422 | Invalid fields or non-sequential item positions | `{ "message": "...", "errors": { "items": ["..."] } }` |

Durable idempotent retry remains pending approval for a Learning generation key and unique constraint. If the response is lost, the client cannot infer whether the commit completed; check the user's roadmap list before retrying because a retry may create a duplicate.

**Tests**: `backend/tests/Feature/AI/RoadmapGenerationTest.php` covers guest rejection, User/Contributor confirmation ownership, empty skills, sequential positions, and rollback when item creation fails. `backend/tests/Unit/AI/AIRoadmapServiceTest.php` verifies the service token and published catalog allowlist.
**AI service deployment**: Build `ai-service/Dockerfile` as a separate web
service. FastAPI requires `DEEPSEEK_API_KEY` and `AI_SERVICE_TOKEN`; Laravel
requires `AI_SERVICE_URL` and the matching `AI_SERVICE_TOKEN`. `AI_MODEL` is
optional and defaults to `deepseek-flash`. DeepSeek API usage is metered by
tokens; configure an API key with available balance before enabling production traffic.

### IMPLEMENTED (V1, feature-flagged) — AI Companion: AI-01, AI-02, AI-03

**Owner**: TBD — must be assigned in `docs/team/OWNERSHIP.md` before merge.
**Contract status**: V1 draft, pending Product/Architecture/Privacy approval (`reviews/proposals/ADR-A|B|C`).
**Authentication**: `auth:sanctum`; **owner-only**. Admin has **no read access** to another user's conversations or memories in V1.
**Feature flag**: Product/operator approved enabling AI chat on **2026-11-08** (privacy decision recorded in the implementation report). Since this release `services.ai.chat_enabled` defaults to **true**; set `AI_CHAT_ENABLED=false` to disable. When disabled, `POST messages` returns `503` with `code: "chat_disabled"` while conversation/history/memory CRUD still works. Enabling chat sends conversation + active memory content to the AI provider (DeepSeek); deploy only after the recorded retention/DPA review. Chat also requires the FastAPI service deployed with `POST /v1/chat`; if the deployed AI service predates that endpoint, Laravel maps the failure to `502` ("AI Companion failed to reply. Please retry.").
**Migration**: none. Uses the existing `conversations`, `messages`, `user_memories` tables (`2026_01_01_000007`).

#### AI-01 — Conversations

| Method | Path | Request | Success | Main errors |
|---|---|---|---|---|
| GET | `/api/ai/conversations?page=` | — | 200, owner's conversations newest-first + `meta` pagination | 401 |
| POST | `/api/ai/conversations` | `title?` (≤120, blank → null) | 201, `data` conversation | 401, 422 |
| GET | `/api/ai/conversations/{uuid}` | — | 200, conversation with `messages_count` | 401, 404 foreign/unknown |
| PATCH | `/api/ai/conversations/{uuid}` | `title` (1–120) | 200, updated conversation | 401, 404, 422 |
| DELETE | `/api/ai/conversations/{uuid}` | — | 200 `{status,message}`; messages cascade | 401, 404 |

#### AI-02 — Message History + sync send

| Method | Path | Request | Success | Main errors |
|---|---|---|---|---|
| GET | `/api/ai/conversations/{uuid}/messages` | query `limit` 1–100 (default 30), `before_id?` | 200, oldest-first `data` + `meta {has_more,next_before_id}` | 401, 404, 422 invalid cursor |
| POST | `/api/ai/conversations/{uuid}/messages` | `content` 1–8000, `client_message_id?` UUID | 201, `data {user_message, assistant_message}` | 401, 404, 422, 429 (20/min/user), 503 `chat_disabled`/provider unavailable, 502, 504 |

- Sync V1, no streaming. The pair is persisted in one transaction **only after** the AI call succeeds; provider failures leave no partial rows.
- `mode` is optional and defaults to `chat`. `mode=cv` is separately feature-gated and uses only the authenticated actor's active CV with a `ready` matching-model index. No active CV or ready index returns `409`; cross-owner conversations remain `404`. Assistant metadata stores only application-generated CV citation fields (`cv_id`, CV version hash, page, bounded excerpt, chunk id, embedding model/revision, similarity), never an embedding or provider prompt.
- Context sent to the AI service: last ≤19 messages (oldest first) + active explicit memories (≤10). Message/memory content is treated as untrusted data; logs never include content.
- Idempotency: M1 (`2026_11_08_000001`) adds `messages.client_message_id` + unique
  `(conversation_id, client_message_id)` for user messages; retries replay the stored pair. The
  service keeps a pre-migration fallback based on `messages.metadata`, so deploy order is safe;
  run `php artisan migrate --force` to activate the durable constraint.
- Ordering: M1 adds `messages.sequence` (unique per conversation); history/context order and the
  `before_id` cursor use it when present, falling back to `(created_at, id)` for legacy rows.
- Conversation title is set from the first user message when empty (≤120 chars).

#### AI-03 — User Memory (explicit-only)

| Method | Path | Request | Success | Main errors |
|---|---|---|---|---|
| GET | `/api/ai/memories` | — | 200, owner's non-deleted memories + pagination meta | 401 |
| POST | `/api/ai/memories` | `memory_type` preference/fact/goal, `content` 1–1000, `expires_at?` | 201 | 401, 422 (`instruction` forbidden) |
| PATCH | `/api/ai/memories/{uuid}` | `content?`, `expires_at?` (null clears) | 200, updated memory | 401, 404, 422 |
| DELETE | `/api/ai/memories/{uuid}` | — | 200; tombstone `status='deleted'` (row retained) | 401, 404 |

- Explicit-only V1: the AI never extracts memories. `instruction` is rejected at the API to prevent stored prompt injection.
- `activeForPrompt()` injects only `status=active`, non-expired memories of the owning user; no ids, source or system metadata.

#### AI Companion error mapping

| Status | Condition |
|---|---|
| 401 | Missing/expired Sanctum token |
| 404 | Foreign or unknown conversation/memory |
| 422 | Validation failure or invalid cursor |
| 429 | Chat send rate limit (20/min/user) |
| 502 | AI service/provider rejected or returned invalid output |
| 503 | Chat disabled (`code:"chat_disabled"`) or provider unavailable/config missing |
| 504 | AI provider timeout |

**Tests written (not executed in this environment — no PHP runtime)**: `backend/tests/Feature/AI/{ConversationApiTest,MessageHistoryTest,MessageSendTest,UserMemoryApiTest}.php`. AI service: `ai-service/tests/test_main.py` (runs with `py -m unittest discover -s tests`; 19 tests pass at the time of implementation).

---

### CV persistence (CV-02, approved; implementation contract)

The authenticated CV endpoints are owner-only for User, Contributor, and Admin. Admin status grants no cross-user read or download path. Guests receive 401. All paths use Laravel; the browser receives no Supabase credentials, signed public URL, or extracted text. A normal AI-05 roadmap preview remains ephemeral. Saving requires explicit multipart consent and a valid PDF.

| Method | Path | Request | Success | Main errors |
|---|---|---|---|---|
| GET | `/api/ai/cv` | — | 200, success envelope with CV metadata; `data:null` when none | 401 |
| GET | `/api/ai/cv/rag-status` | — | 200, `data {cv,index}`; both expose document index `status` and `chunk_count`, while `cv` also includes `filename`, `uploaded_at`, `updated_at`, persisted `title`, and `summary` | 401 |
| POST | `/api/ai/cv` | multipart `cv_file` (PDF), `consent=1` | 201 after synchronous extraction, chunking, embedding, and summary; `data:{id,filename,size_bytes,consented_at,uploaded_at,updated_at,title,summary,status,chunk_count,created_at}`. `status` is `ready` or `failed`; replacement uses the same operation | 401, 422 invalid/unsupported/encrypted/textless/oversized PDF or missing consent, 503 cleanup incomplete |
| GET | `/api/ai/cv/download` | — | 200 PDF attachment served through Laravel | 401, 404 no active CV, 503 Storage unavailable |
| DELETE | `/api/ai/cv` | — | 200 success envelope with `data:null` after cleanup | 401, 503 cleanup incomplete |

CV responses never include extracted text, object keys, Storage URLs, or credentials. `cv_file` is limited to the approved 2 MiB PDF policy. Replacement stages a new opaque object key and removes/invalidates the previous CV; pending cleanup data is unavailable for retrieval. Failed cleanup returns a safe error and is retried by the hourly `ai:cleanup-pending-cvs` task; the host must run Laravel `schedule:run`. DELETE is idempotent and returns 200 when no active CV exists. Account deletion must complete CV source cleanup before reporting success; if object removal cannot be verified, return a safe error and leave the account undeleted. This integration is owned by Auth and must be covered by an Auth feature test.

The RAG status endpoint is owner-scoped through Sanctum and returns `cv:null,index:null` when the owner has no active CV. It never returns extracted text, chunks, embeddings, similarity results, prompts, or Storage details.

The implementation tests must cover guest rejection; owner-only behavior for User, Contributor and Admin; cross-user denial including Admin; metadata without extracted text/object key; required consent and PDF validation; upload and download; replacement; delete; simulated Storage/database partial failures and cleanup retry; account deletion blocked on storage failure; and confirmation that the existing preview remains non-persistent. Never run tests against shared Supabase.

### APPROVED — Role-scoped agent workflows

The following additive contracts implement `docs/decisions/2026-11-15-role-scoped-ai-agent-workflows.md`. All browser routes require `auth:sanctum` and use the existing `{status, message, data}` envelope. Set each workflow's feature flag before use; a disabled workflow returns a safe `503`. Laravel is the only authority for roles, ownership, content publication, CV persistence, and administrator changes. The internal FastAPI routes are private to Laravel and use `X-Service-Token`; browsers must never call them directly.

| Method | Path | Actor and request | Success `data` | Main errors |
|---|---|---|---|---|
| POST | `/api/ai/agents/courses/discover` | Contributor/Admin; `{topic,goal,level,language}` | Ranked playlists with sample availability, match signals, reasons, cautions and pagination token | 401/403; 422 input; 503 YouTube unavailable |
| POST | `/api/ai/agents/courses/page` | Contributor/Admin; `{playlist_id,page_token?}` | Up to 50 video metadata rows and next token | 401/403; 422; 503 |
| GET/POST | `/api/ai/agents/courses/drafts` | Contributor/Admin; GET own drafts; POST `{topic,goal,level,language,playlist_id,playlist_title,notes?,excluded_video_ids?}` | GET owner list; POST persisted draft with `202` | 401/403; 422 |
| GET/PATCH | `/api/ai/agents/courses/drafts/{id}` | Draft owner; PATCH reviewed `title`, `summary`, `questions`, or changed notes/exclusions | Draft state, phase, counters, questions and unavailable video issues | 401/404; 409 while processing/published; 422 |
| GET | `/api/ai/agents/courses/drafts/{id}/videos?page=N` | Draft owner | Up to 50 scanned video rows | 401/404 |
| POST | `/api/ai/agents/courses/drafts/{id}/retry` or `/rescan` | Draft owner | Resume failed/stalled step or rescan playlist | 401/404/409 |
| POST | `/api/ai/agents/courses/drafts/{id}/publish` | Draft owner | `{id,slug,status:"published"}` after explicit review | 401/404/409 unresolved videos or draft not ready |
| POST | `/api/ai/agents/admin/plan` | Admin; JSON `{instruction:string (3–500), target_user_id:UUID}` | `{approval_id, action, value, summary, target_user_id, target_name, expires_at}` | 401/403; 404 target; 422 unsupported or ambiguous action; 502/503/504 |
| POST | `/api/ai/agents/admin/confirm` | Admin; JSON `{approval_id:UUID, accepted:true, current_password?:string}` | `{id,status,roles}` for the affected user | 401/403; 404/409 missing, expired, replayed, or stale approval; 422 invalid step-up credential or payload |
| POST | `/api/ai/cv/assessment/preview` | Authenticated owner; multipart `cv_file` (PDF, max 2 MiB), optional `target_role` (max 120) | `{assessment:{summary,strengths:[{skill,evidence}],recommendations,gaps},preview_token,expires_at}` | 401; 422 invalid PDF; 502/503 upstream or disabled |
| POST | `/api/ai/cv/assessment/confirm` | Same authenticated owner; multipart `cv_file` (same PDF), `preview_token` | `{cv:{id,filename,size_bytes,consented_at,created_at},assessment}` | 401; 409/422 invalid, expired, mismatched, or replayed preview; 503 Storage unavailable |
| GET | `/api/ai/cv/assessment` | Authenticated owner | saved assessment or `null` | 401 |

Each agent route has its own throttle counter, keyed per authenticated user: playlist discovery 6/min, playlist pages 30/min, draft creation 3/min, Admin plan 10/min, Admin confirm 10/min, CV preview 3/min, CV confirm 5/min. Exceeding a limit returns `429` with the standard envelope.

Course generation scans every playlist page and processes bounded video batches on the `agent-courses` queue. Public, embeddable, non-live videos are selected unless the creator excludes them. Unavailable video issues block publication until explicitly removed or rescanned. The draft retains progress and supports review before publication. AI writes one course-level summary and 5–10 quiz questions from metadata and optional creator notes; it does not claim to read third-party captions or write per-video descriptions. Publication stores ordered video items, a course article and a published quiz version in one transaction. The old synchronous auto-publish browser route is removed.

Admin plan is a **proposal**, not execution. The initial allowlist contains `change_user_role` (`user`, `contributor`, `admin`) and `change_user_status` (only status values accepted by the existing User service). Every agent Admin operation, including a read-only proposal, requires an explicit Admin request; each mutation requires a separate `accepted:true` response. The approval binds actor, target, action, value, target state, and expiry; it is single use. Laravel rechecks the actor's live Admin role and target policy at confirmation. Existing password step-up for granting or revoking Admin still applies. No model-selected route, SQL, shell, or arbitrary HTTP tool is accepted.

CV preview neither creates a `user_cvs` row nor uploads an object. The preview token is bound to actor, assessment, PDF digest, and expiry. Confirm requires the same PDF again and explicit user action; an atomic one-time claim id rejects concurrent or later replay. A failed confirmation consumes the claim, so the User must generate a new preview before retrying. Only then are CV and assessment saved together. The existing owner-only `DELETE /api/ai/cv` removes the CV and its assessment. Responses never expose extracted CV text, private Storage keys, provider credentials, or raw prompts.

The private FastAPI course contract uses `/v1/agents/course/discover`, `/page`, `/summarize-batch`, `/reduce`, and `/finalize`; each AI step is bounded and resumable by Laravel. Admin and CV internal contracts remain unchanged. Laravel never treats AI responses as authorization.

### Course quiz and video items

| Method | Path | Actor | Result |
|---|---|---|---|
| GET | `/api/v1/articles/{id}/videos?page=N` | Anyone for a published course | Ordered video page (50) and total count |
| GET | `/api/v1/articles/{id}/videos/draft?page=N` | Author/Admin | Ordered editable video page (50) and total count |
| PUT | `/api/v1/articles/{id}/videos` | Author/Admin | Replace the ordered list using `videos: [{video_id, title}]` (up to 5000); existing video metadata is retained for matching occurrences |
| GET | `/api/v1/articles/{id}/quiz` | Anyone for a published course | Published questions/options without correct answers; `passed` for the authenticated learner |
| GET | `/api/v1/articles/{id}/quiz/draft` | Author/Admin | Latest editable quiz version including answers |
| POST | `/api/v1/articles/{id}/quiz` | Author/Admin | Save a new 5–10 question version; four distinct options and one correct answer per question |
| POST | `/api/v1/articles/{id}/quiz/publish` | Author/Admin; published course | Point the course quiz at its latest version |
| POST | `/api/learning/articles/{id}/quiz/attempts` | Authenticated learner; `{answers:{question_uuid:option_uuid}}` | Score and answer review; immutable attempt tied to the published version |

For courses with a published quiz, `PUT /api/learning/articles/{id}/completion` returns `409` until the caller has any attempt with `10 * correct_count > 7 * question_count`. A prior completion remains valid when a quiz is added later. Courses without a published quiz keep the existing completion behavior. A later quiz edit does not change earlier attempts or passing eligibility.

Laravel forwards a validated UUID `X-Request-ID` to FastAPI for each agent call. Both services log that ID with safe duration/status metadata; FastAPI logs aggregate input/output token counts under the same ID. Malformed IDs are replaced with generated UUIDs. Logs must not contain prompts, CV text, YouTube API keys, bearer/service tokens, or private tool results. Benchmark cost and quota fields stay unreported until joined to actual provider telemetry by request ID.

## 8. Endpoint Template

Copy this block only after feature approval:

~~~~markdown
### <STATUS> — <METHOD> <PATH>

**Owner**: `<TEAM_MEMBER_X>`  
**Authentication**: `<none | exact mechanism and role>`

**Request**
```json
{ "field": "type" }
```

**Success — <HTTP status>**
```json
{ "data": {} }
```

**Errors**
| Status | Condition | Response |
|---|---|---|
| 422 | Validation failure | `<schema>` |

**Filtering / sorting / pagination**: `<none | specification>`

**Tests**: `<test paths and cases>`
~~~~

---

## 9. Change Log

| Version | Date | Change |
| --- | --- | --- |
| 1.0 | 2026-11-14 | Approved CV-02 private Storage persistence endpoints and owner-only contract |
| 0.9 | 2026-11-08 | Documented AI Companion V1 (AI-01 conversations, AI-02 message history/sync send, AI-03 explicit memory); owner-only, feature-flagged `AI_CHAT_ENABLED=false`; contract pending approval |
| 0.8 | 2026-11-06 | Documented AI-05 preview and confirm endpoints; separated generation into FastAPI service |
| 0.7 | 2026-11-03 | Documented all 21 Content Domain endpoints, verified by automated unit and feature test suite |
| 0.6 | 2026-10-30 | AUTH-01 authorization and login hardening: guest-only `UserPolicy` checks on register/login/logout, `429` login throttling, explicit failure when the seeded `user` role is missing; frontend keeps the bearer token in memory instead of web storage |
| 0.5 | 2026-10-23 | Implemented AUTH-01 registration, login, logout, Sanctum bearer-token contract, and feature coverage; activation/throttling/token lifetime remain deferred |
| 0.4 | 2026-10-22 | Resolved OQ-05: progress status authoritative; item status mirror; item endpoints reject `status`; data backfill migration |
| 0.3 | 2026-10-22 | Documented all 12 Learning routes; corrected inventory/evidence; noted OQ-05 approval gap |
| 0.2 | 2026-10-21 | Approved/implemented LRN-002 roadmap-item progress contract |
| 0.1 | 2026-10-06 | Created evidence-based empty API inventory and endpoint template |


## Notebook processing update (2026-12-02)

### Admin reports and visit tracking

`GET /api/admin/reports?days=30&page=1&filter=all` requires an authenticated admin. `days` is 7, 30 or 90; `page` is a positive integer; `filter` is `all`, `never` (no eligible enrollment ever), or `period` (no eligible enrollment in the selected period). It returns `data.top_users`, `data.contributors`, `data.daily`, and paginated `data.courses`. Dates use Vietnam calendar days including today. Deleted accounts are excluded; course learner counts exclude the course author. Contributor and course information uses current published courses and current roles, so it is not a historical snapshot. Course completion reflects users marking courses complete.

Daily rows contain `date`, `signups`, `visits`, `active_users`, and `activities`. `visits` is null for days before or on the first day of collection, which may be partial. The activity series counts course completions and roadmap-step completions; a step linked to a course completed by the same user on the same day is not counted twice. One account can generate multiple activity completions.

`POST /api/activity/visit` requires authentication and records at most one visit per account per Vietnam day. It returns `status: success`. No historical visit data exists before tracking begins.

### Learning dashboard, temporary chat and course covers

- `GET /api/learning/study-progress` requires authentication and returns the current user's explicitly started or completed courses and up to four related published course recommendations. Roadmaps continue to use the existing roadmap API.
- `PUT /api/learning/articles/{article}/enrollment` requires authentication and records a first explicit start for a published course; repeated requests are idempotent.
- `POST /api/ai/companion/quick-chat` requires authentication and accepts up to 20 user/assistant messages plus optional `context` fields `title`, `topic`, and `description`. It returns `data.content`; the application does not store a conversation or messages for this endpoint. The request is sent to the configured AI provider.
- Article create and version endpoints accept `cover_template` and an optional `cover_image` upload (JPEG, PNG or WebP, maximum 5 MB). A version update can specify `cover_source_version` belonging to the same article to retain that version's cover. Version data exposes `cover_image_url` without exposing the storage path. `GET /api/v1/versions/{version}/cover` serves the currently published version publicly and restricts other versions to authorized users.

- `POST /api/ai/notebook/documents`: ownership validation and private source storage occur before HTTP 201; response documents initially have `status=processing`. AI inference runs on the `notebooks` database queue, not the upload request.
- `GET /api/ai/notebook/documents?conversation_id=<uuid>` / `GET /api/ai/notebook/documents/<uuid>`: poll owner-scoped state until `ready` or `failed`.
- `POST /api/ai/notebook/documents/<uuid>/retry`: owner only (foreign/guest 404/401), failed documents with an existing source only; HTTP 200 `processing`, same ID, no new upload. Other states/missing source 409.
- Failures retain source bytes. Ready results include title/summary/chunk_count. The existing query endpoint persists the question/reply and filename/page citations.
- CV upload/assessment/RAG routes and CV chat mode are removed. Historical CV tables remain; account erasure retains internal cleanup for old personal data.

See [team runtime guide](LOCAL_POSTGRES_NOTEBOOK_DEPLOY.md).
