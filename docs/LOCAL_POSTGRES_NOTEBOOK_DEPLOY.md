# Local PostgreSQL, notebook worker và deploy (2026-12-02)

## Quy tắc cho mọi agent

- Task hạ tầng/learning: nhánh `p3/<task-id>-<slug>`, commit `p3: <task-id> mô tả`. Không tự đặt tiền tố `codex/`, `code/fit`.
- Đọc `AGENTS.md`, tài liệu này và `docs/AGENT_RUNBOOK.md` trước khi chạy runtime.
- Mỗi thành viên có PostgreSQL riêng: `db:5432` trong Compose, `127.0.0.1:5433` từ Windows; database/user `knowledgehub_local`.
- PHPUnit chỉ dùng `test-db/knowledgehub_test`; bootstrap đã ép connection. Không chạy test/reset/seed trên Supabase hoặc VPS.
- Supabase là nguồn snapshot đọc. VPS là production độc lập. Chỉ chuyển thay đổi schema bằng migration đã review; không chép database local lên VPS.
- CV đã gỡ khỏi luồng người dùng. Giữ nguyên migration, bảng và dữ liệu CV lịch sử; notebook dùng embedding riêng tại `ai-service/app/embedding.py`.

## Thiết lập máy mới

Yêu cầu Docker Desktop, Git, PowerShell 7. Từ root repo:

```powershell
Copy-Item backend/.env.example backend/.env
$bytes = [Security.Cryptography.RandomNumberGenerator]::GetBytes(32)
"LOCAL_DB_PASSWORD=$([Convert]::ToHexString($bytes))" | Set-Content .env.local-db
```

Sửa riêng `backend/.env`: `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://localhost:3000`,
`DB_CONNECTION=pgsql`, `DB_HOST=db`, `DB_PORT=5432`, `DB_DATABASE=knowledgehub_local`,
`DB_USERNAME=knowledgehub_local`, `DB_PASSWORD` bằng giá trị vừa tạo, `DB_SSLMODE=disable`,
`DB_URL=` trống, `QUEUE_CONNECTION=database`, `DB_QUEUE_RETRY_AFTER=600`,
`NOTEBOOK_STORAGE_DRIVER=local`, `AI_SERVICE_URL=http://ai-service:8000`.
Worker xử lý cả hàng đợi `notebooks` và `agent-courses`; tác vụ tạo khóa học từ playlist lưu tiến độ từng trang và từng đợt AI.
Điền provider key và service token qua kênh riêng. API và AI phải dùng cùng `AI_SERVICE_TOKEN`.

```powershell
docker compose --env-file .env.local-db -f docker-compose.yml -f compose.local-db.yml up -d --wait db
docker compose --env-file .env.local-db -f docker-compose.yml -f compose.local-db.yml run --rm app php artisan key:generate
```

Snapshot cần pgvector trong schema `extensions`; script refresh chuẩn bị extension và restore.
Nếu bắt đầu database rỗng, chạy migration local và chỉ seed khi đã xác nhận đúng database local.

## Refresh Supabase thủ công

Tạo `.env.supabase.local` (đã ignore) chứa `DB_HOST`, `DB_PORT=5432`, `DB_DATABASE=postgres`,
`DB_USERNAME=postgres.<project>`, `DB_PASSWORD`, `DB_SSLMODE=require`.
Dùng **session pooler** IPv4 từ Connect của Supabase (`*.pooler.supabase.com`), không dùng transaction pooler cho pg_dump.

```powershell
pwsh -File scripts/refresh-local-db.ps1
```

Script backup database local vào `.local-db-backups/local-before-refresh-*.dump`, export `public` từ Supabase,
dừng app/worker, restore chỉ database `knowledgehub_local` của container `db`, xóa notebook cũ chỉ ở local,
chạy migration mới và bật lại dịch vụ. Snapshot không chứa object storage, Supabase auth/storage/vault.
Backup chứa dữ liệu riêng: không commit/chia sẻ công khai. Không chạy refresh khi đang test upload.
Nếu restore lỗi, giữ file backup; không chạy lại lệnh reset mù. Phục hồi backup vào database local riêng để kiểm tra trước.

```powershell
docker compose --env-file .env.local-db -f docker-compose.yml -f compose.local-db.yml up -d --build app nginx frontend ai-service worker
```

`-f` ghép các file Compose; `--env-file` chọn biến cấu hình Compose. `.env.local-db` không thay thế `backend/.env`.

## Notebook thay đổi thế nào

Upload vẫn trả HTTP 201 nhưng `status=processing`, có document ID ngay sau lưu file và enqueue.
Worker lấy job từ PostgreSQL queue `notebooks`, đọc file gốc và gọi AI; frontend poll danh sách tài liệu mỗi 2 giây.
Thành công: `ready`, title/summary/chunks được lưu. Thất bại: `failed`, giữ file gốc, nút Thử lại enqueue cùng ID.
Chỉ chủ sở hữu được retry; tài liệu ready/processing không được retry (409). File bị xóa thì retry trả 409.
AI timeout 240s, worker timeout 300s, reservation 600s; giữ retry_after lớn hơn worker timeout.
Queue dùng bảng framework `jobs`/`failed_jobs` có integer ID theo chuẩn Laravel; không dùng chúng như domain models.
`ai_model_cache` lưu Hugging Face model qua recreate; không dùng `docker compose down -v` nếu muốn giữ dữ liệu/model.

File local: `backend/storage/app/private/notebooks/notebook/<user>/<document>/source.pdf`.
Production: bind mount `/opt/knowledgehub-data/notebooks` vào cùng đường dẫn container.
App và worker phải dùng cùng env, image và storage mount. Không công khai thư mục này bằng Nginx.

```powershell
docker compose --env-file .env.local-db -f docker-compose.yml -f compose.local-db.yml logs --tail 100 worker ai-service
docker compose --env-file .env.local-db -f docker-compose.yml -f compose.local-db.yml --profile test up -d --wait test-db
docker compose --env-file .env.local-db -f docker-compose.yml -f compose.local-db.yml exec -T app php vendor/bin/phpunit
```

Log `notebook_queued` → `notebook_processing` → `notebook_ready`, hoặc `notebook_ingest_failed` với ID/stage/type.
Không log nội dung PDF, câu hỏi, token hoặc mật khẩu. Model cold start có thể chậm, trạng thái processing vẫn phải tự cập nhật.
Không chạy `next build` chung volume `.next` trong khi dev server đang phục vụ UI; dùng CI hoặc container build riêng.

## CI/CD

Giữ nguyên PR Quality Gate (guardrails, branch/commit, Laravel safety, CodeRabbit).
`Runtime CI` chạy trên PR dev/main và push dev: backend với test-db, AI unit tests, frontend build, validate production Compose/bash.
`Deploy VPS` chỉ có `workflow_dispatch` trên dev; nhập SHA đầy đủ của **dev hiện tại**, workflow kiểm tra Runtime CI push dev đã success đúng SHA.
Không trigger deploy khi PR/CI hoàn thành. Operator tự bấm Run workflow.

Thiết lập GitHub environment `Production`, hạn chế deployment branch `dev`; thêm reviewer nếu team cần.
Secrets: `VPS_HOST`, `VPS_USER`, `VPS_SSH_KEY`, `VPS_KNOWN_HOSTS`. Known hosts phải đối chiếu fingerprint qua kênh tin cậy.
Dùng SSH key deploy riêng, không commit private key hoặc đưa key vào tài liệu. Workflow files phải merge lên default dev trước khi xuất hiện trong Actions.

VPS đã có DB Compose `/opt/knowledgehub-infra`, network `knowledgehub-production`, env riêng tại
`/home/azureuser/knowledgehub.env`, `/opt/knowledgehub-infra/ai.env`. User deploy cần quyền Docker/sudo theo vận hành hiện tại.
Migration dùng DB owner từ `/opt/knowledgehub-infra/.env`; app role `knowledgehub_app` chỉ được cấp quyền ghi queue và dùng sequence, không được cấp CREATE schema. Không dùng Supabase role. Nếu đổi tên DB/role production, cập nhật script deploy tương ứng trước khi chạy.
Trước lần chuyển đầu tiên: backup/reconcile các sửa thủ công trên `/opt/knowledgehub` (script từ chối checkout bẩn), xác nhận volume project `knowledgehub-web_backend_storage` và `knowledgehub-web_ai_model_cache` đang dùng.
Production Compose không chứa dịch vụ database nên `--remove-orphans` chỉ được dùng với project web, không phải project infra.

Deploy build trước, dừng worker, backup PostgreSQL production, chạy **migrate --force** (không fresh/seed), restart web/worker.
Script chỉ pull code, không upload dump local. Sau deploy operator kiểm tra đăng nhập/upload/query trên domain thật.
Nếu lỗi: đọc log, dùng previous SHA in log để rollback code đã review; không tự rollback/restore DB vì có dữ liệu user mới.
Migration mới phải tương thích rollback code và có recovery plan.

## Nghiệm thu bắt buộc

Tạo notebook mới trên localhost, upload PDF có nội dung biết trước, chờ ready; hỏi câu cụ thể và đối chiếu dẫn filename/trang;
reload/mở lại notebook phải còn file/hội thoại. Thử lỗi AI rồi khôi phục và retry không upload lại, không nhân đôi document/chunks.
Container healthy hoặc API 200 không thay thế bước UI.
