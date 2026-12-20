#!/usr/bin/env bash
set -euo pipefail
sha=${1:?Full dev SHA required}
[[ "$sha" =~ ^[a-f0-9]{40}$ ]] || exit 2
cd /opt/knowledgehub
[[ -z "$(git status --porcelain)" ]] || { echo 'VPS checkout has local changes; reconcile them before deploying.' >&2; exit 3; }
git fetch origin dev
[[ "$(git rev-parse origin/dev)" == "$sha" ]] || { echo 'dev advanced; run CI and deploy again.' >&2; exit 4; }
previous=$(git rev-parse HEAD)
git checkout --detach "$sha"
compose=(sudo docker compose -p knowledgehub-web -f deploy/compose.production.yml)
"${compose[@]}" config --quiet
"${compose[@]}" build
"${compose[@]}" stop worker || true
stamp=$(date -u +%Y%m%dT%H%M%SZ)
sudo install -d -m 700 /opt/knowledgehub-infra/backups
sudo docker compose --project-directory /opt/knowledgehub-infra exec -T db pg_dump -U knowledgehub -d knowledgehub -Fc | sudo tee "/opt/knowledgehub-infra/backups/pre-deploy-$stamp.dump" >/dev/null
# Use the existing DB owner for DDL; the web role has no schema CREATE privilege.
set -a
source /opt/knowledgehub-infra/.env
set +a
"${compose[@]}" run --rm --no-deps -e DB_USERNAME="$POSTGRES_USER" -e DB_PASSWORD="$POSTGRES_PASSWORD" backend php artisan migrate --force
sudo docker compose --project-directory /opt/knowledgehub-infra exec -T db psql -U knowledgehub -d knowledgehub -v ON_ERROR_STOP=1 \
  -c 'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.jobs, public.failed_jobs TO knowledgehub_app;' \
  -c 'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.password_reset_tokens TO knowledgehub_app;' \
  -c 'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.article_completions TO knowledgehub_app;' \
  -c 'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.article_enrollments TO knowledgehub_app;' \
  -c 'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.assessment_questions, public.assessment_options, public.assessment_attempts TO knowledgehub_app;' \
  -c 'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.course_quizzes, public.course_quiz_versions, public.course_quiz_questions, public.course_quiz_options, public.course_quiz_attempts TO knowledgehub_app;' \
  -c 'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.agent_course_drafts, public.agent_course_draft_videos, public.course_video_items TO knowledgehub_app;' \
  -c 'GRANT USAGE, SELECT ON SEQUENCE public.jobs_id_seq, public.failed_jobs_id_seq TO knowledgehub_app;'
unset POSTGRES_PASSWORD
"${compose[@]}" up -d --remove-orphans
# nginx is not recreated when only backend changes; restart it so it picks up config and the new backend address.
"${compose[@]}" restart nginx
for attempt in {1..30}; do
  if curl -fsS http://127.0.0.1:8080/up >/dev/null && curl -fsS http://127.0.0.1:3000/login >/dev/null; then
    echo "Deployed $sha; previous code $previous; database backup pre-deploy-$stamp.dump"
    exit 0
  fi
  sleep 2
done
echo "Health verification failed; inspect logs. Previous code: $previous. Do not restore the database automatically." >&2
exit 5
