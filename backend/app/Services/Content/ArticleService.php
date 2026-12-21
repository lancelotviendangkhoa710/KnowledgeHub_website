<?php

namespace App\Services\Content;

use App\Models\Article;
use App\Models\ArticleVersion;
use App\Models\Category;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ArticleService
{
    /**
     * Public-safe user columns for eager loads (never email or other private fields).
     */
    public const SAFE_AUTHOR = 'author:id,name';
    public const SAFE_CREATOR = 'creator:id,name';

    public function __construct(
        protected TagService $tagService
    ) {}

    private array $newCoverPaths = [];

    protected function coverTransaction(callable $callback): mixed
    {
        $this->newCoverPaths = [];
        try {
            return DB::transaction($callback);
        } catch (\Throwable $error) {
            foreach ($this->newCoverPaths as $path) {
                \Illuminate\Support\Facades\Storage::disk('notebook')->delete($path);
            }
            throw $error;
        } finally {
            $this->newCoverPaths = [];
        }
    }

    protected function storeCover(array $data): ?string
    {
        if (empty($data['cover_image'])) return null;
        $path = $data['cover_image']->store('course-covers/'.Str::uuid(), 'notebook');
        if (!$path) throw new \RuntimeException('Cannot store course cover.');
        $this->newCoverPaths[] = $path;
        return $path;
    }

    /**
     * Safely resolve the UUID string of a user model instance.
     */
    protected function resolveUserId(User $user): string
    {
        return (string) ($user->getRawOriginal('id') ?: ($user->getAttributes()['id'] ?? $user->getKey()));
    }

    /**
     * List published articles with optional filtering and pagination.
     */
    public function listPublished(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Article::published()
            ->with([self::SAFE_AUTHOR, 'category', 'publishedVersion', 'tags']);

        if (!empty($filters['category_slug'])) {
            $query->whereHas('category', function ($q) use ($filters) {
                $q->where('slug', $filters['category_slug']);
            });
        } elseif (!empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        if (!empty($filters['tag_slug'])) {
            $query->whereHas('tags', function ($q) use ($filters) {
                $q->where('slug', $filters['tag_slug']);
            });
        } elseif (!empty($filters['tag_id'])) {
            $query->whereHas('tags', function ($q) use ($filters) {
                $q->where('tags.id', $filters['tag_id']);
            });
        }

        if (!empty($filters['author_id'])) {
            $query->where('author_id', $filters['author_id']);
        }

        if (!empty($filters['search'])) {
            $search = '%' . strtolower($filters['search']) . '%';
            $query->whereHas('publishedVersion', function ($q) use ($search) {
                $q->whereRaw('LOWER(title) LIKE ?', [$search]);
            });
        }

        // Articles can share the same published_at, so id is added as a unique
        // tie-breaker to keep pagination stable (no duplicates or gaps across pages).
        $sort = $filters['sort'] ?? 'latest';
        $direction = $sort === 'oldest' ? 'asc' : 'desc';
        $query->orderBy('published_at', $direction)
            ->orderBy('id', $direction);

        return $query->paginate($perPage);
    }

    /**
     * List articles authored by a user (including drafts and archived).
     */
    public function listAuthorArticles(string $authorId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Article::where('author_id', $authorId)
            ->with(['category', 'publishedVersion', 'tags', 'versions']);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        // id is a unique tie-breaker for rows sharing the same updated_at.
        return $query->orderBy('updated_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }

    /**
     * Find a published article by slug.
     */
    public function getPublishedBySlug(string $slug): ?Article
    {
        return Article::published()
            ->where('slug', $slug)
            ->with([self::SAFE_AUTHOR, 'category', 'publishedVersion.attachments', 'tags'])
            ->first();
    }

    /**
     * Find any article by slug (including drafts/archived for authorized users).
     */
    public function getBySlug(string $slug): ?Article
    {
        return Article::where('slug', $slug)
            ->with([self::SAFE_AUTHOR, 'category', 'publishedVersion.attachments', 'tags'])
            ->first();
    }

    /**
     * Find an article by ID.
     */
    public function getById(string $id): ?Article
    {
        return Article::with([self::SAFE_AUTHOR, 'category', 'publishedVersion.attachments', 'tags'])
            ->find($id);
    }

    /**
     * Versions of an article visible to the caller, newest first, with only
     * safe creator columns. Without $includeUnpublished (readers) only the
     * currently published version is returned.
     */
    public function listVisibleVersions(Article $article, bool $includeUnpublished): EloquentCollection
    {
        $query = $article->versions()->with(self::SAFE_CREATOR);

        if (!$includeUnpublished) {
            if (!$article->published_version_id) {
                return new EloquentCollection();
            }

            $query->where('id', $article->published_version_id);
        }

        return $query->get();
    }

    /**
     * Create a new article with initial version (version 1) in draft status.
     * Wrapped in DB::transaction() for atomicity.
     */
    public function create(array $data, User $author): Article
    {
        return $this->coverTransaction(function () use ($data, $author) {
            $title = $data['title'];
            $slug = !empty($data['slug']) ? Str::slug($data['slug']) : Str::slug($title);

            // Ensure unique slug
            $baseSlug = $slug;
            $counter = 1;
            while (Article::withTrashed()->where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$counter}";
                $counter++;
            }

            $authorId = $this->resolveUserId($author);

            $article = Article::create([
                'author_id' => $authorId,
                'category_id' => $data['category_id'] ?? null,
                'slug' => $slug,
                'status' => Article::STATUS_DRAFT,
                'published_version_id' => null,
                'published_at' => null,
            ]);

            // Create initial version 1
            $version = ArticleVersion::create([
                'article_id' => $article->id,
                'version_no' => 1,
                'cover_template' => $data['cover_template'] ?? null,
                'cover_image_path' => $this->storeCover($data),
                'title' => $title,
                'content' => $data['content'],
                'created_by' => $authorId,
            ]);

            if (!empty($data['tags']) && is_array($data['tags'])) {
                $this->tagService->syncArticleTags($article, $data['tags']);
            }

            return $article->load(['category', 'tags', 'versions']);
        });
    }

    /**
     * Create a new version snapshot for an existing article.
     * Wrapped in DB::transaction() for concurrency safety.
     */
    public function createVersion(Article $article, array $data, User $creator): ArticleVersion
    {
        return $this->coverTransaction(function () use ($article, $data, $creator) {
            $coverSource = isset($data['cover_source_version'])
                ? $article->versions()->findOrFail($data['cover_source_version'])
                : $article->versions()->latest('version_no')->first();
            $nextVersionNo = ((int) $article->versions()->max('version_no')) + 1;
            $creatorId = $this->resolveUserId($creator);

            $version = ArticleVersion::create([
                'article_id' => $article->id,
                'version_no' => $nextVersionNo,
                'cover_template' => $data['cover_template'] ?? $coverSource?->cover_template,
                'cover_image_path' => $this->storeCover($data) ?? (array_key_exists('cover_template', $data) ? null : $coverSource?->cover_image_path),
                'title' => $data['title'],
                'content' => $data['content'],
                'created_by' => $creatorId,
            ]);

            if (isset($data['category_id'])) {
                $article->category_id = $data['category_id'];
            }

            if (!empty($data['tags']) && is_array($data['tags'])) {
                $this->tagService->syncArticleTags($article, $data['tags']);
            }

            $article->touch();

            return $version;
        });
    }

    /**
     * Publish an article with a specific version or its latest version.
     * Validates that the version belongs to this article!
     */
    public function publish(Article $article, ?string $versionId = null): Article
    {
        return DB::transaction(function () use ($article, $versionId) {
            $version = null;

            if ($versionId) {
                $version = ArticleVersion::find($versionId);
                if (!$version) {
                    throw new \InvalidArgumentException('Specified version not found.');
                }

                // Strict invariant check: version must belong to this article!
                if ($version->article_id !== $article->id) {
                    throw new \InvalidArgumentException('Cannot publish version: version does not belong to this article.');
                }
            } else {
                $version = $article->versions()->orderBy('version_no', 'desc')->first();
                if (!$version) {
                    throw new \RuntimeException('Cannot publish article without any content versions.');
                }
            }

            $article->published_version_id = $version->id;
            $article->status = Article::STATUS_PUBLISHED;
            $article->published_at = now();
            $article->save();

            return $article->fresh(['publishedVersion', 'category', 'tags', self::SAFE_AUTHOR]);
        });
    }

    /**
     * Archive an article.
     */
    public function archive(Article $article): Article
    {
        $article->status = Article::STATUS_ARCHIVED;
        $article->save();

        return $article->fresh();
    }

    /**
     * Soft delete an article.
     */
    public function delete(Article $article): void
    {
        $article->delete();
    }

    public function listManaged(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Article::query()->with([self::SAFE_AUTHOR, 'category', 'publishedVersion', 'tags', 'versions']);
        if (!$actor->can('viewTrash', Article::class)) {
            $query->where('author_id', $this->resolveUserId($actor));
        }
        if (($filters['trashed'] ?? null) === 'only') {
            $query->onlyTrashed();
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['search'])) {
            $query->whereHas('versions', fn ($q) => $q->where('title', 'ilike', '%'.$filters['search'].'%'));
        }

        return $query->orderByDesc('updated_at')->orderByDesc('id')->paginate($perPage);
    }

    public function restore(Article $article): Article
    {
        $article->restore();

        return $article->fresh([self::SAFE_AUTHOR, 'category', 'publishedVersion', 'tags', 'versions']);
    }
}
