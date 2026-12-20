<?php
namespace Tests\Feature\Content;

use App\Services\Content\ArticleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourseCoverTest extends TestCase
{
    use RefreshDatabase, ContentTestHelper;

    public function test_upload_is_versioned_and_only_current_published_cover_is_public(): void
    {
        Storage::fake('notebook');
        $owner = $this->createUserWithRole('contributor');
        $reader = $this->createUserWithRole('user');
        $other = $this->createUserWithRole('contributor');
        $admin = $this->createUserWithRole('admin');
        $this->actingAs($owner, 'sanctum');
        $result = $this->post('/api/v1/articles', [
            'title' => 'Cover test', 'content' => 'Content',
            'cover_image' => UploadedFile::fake()->createWithContent('cover.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aF6kAAAAASUVORK5CYII=')),
        ], ['Accept' => 'application/json'])->assertCreated();
        $id = $result->json('data.id');
        $version = \App\Models\Article::findOrFail($id)->versions()->first();
        Storage::disk('notebook')->assertExists($version->cover_image_path);
        $url = '/api/v1/versions/'.$version->id.'/cover';
        $this->get($url)->assertOk();
        $this->actingAs($reader, 'sanctum')->get($url)->assertForbidden();
        $this->actingAs($other, 'sanctum')->get($url)->assertForbidden();
        $this->actingAs($admin, 'sanctum')->get($url)->assertOk();
        $service = app(ArticleService::class);
        $article = $service->publish($version->article, $version->id);
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertOk();
        $revision = $service->createVersion($article, ['title' => 'Revision', 'content' => 'Revision', 'cover_template' => 'data'], $owner);
        $this->assertNull($revision->cover_image_path);
        $this->assertSame('data', $revision->cover_template);
        $inherited = $service->createVersion($article, ['title' => 'Preserve source', 'content' => 'Content', 'cover_source_version' => $version->id], $owner);
        $this->assertSame($version->cover_image_path, $inherited->cover_image_path);
        $this->assertSame($version->id, $article->fresh()->published_version_id);
        $service->publish($article, $revision->id);
        $this->get($url)->assertForbidden();
        Storage::disk('notebook')->assertExists($version->cover_image_path);
        $service->publish($article, $version->id);
        $this->get($url)->assertOk();
        $article->delete();
        $this->get($url)->assertNotFound();
    }

    public function test_failed_version_write_removes_only_new_upload(): void
    {
        Storage::fake('notebook');
        $owner = $this->createUserWithRole('contributor');
        try {
            app(ArticleService::class)->create([
                'title' => 'Failed draft', 'content' => null,
                'cover_image' => UploadedFile::fake()->createWithContent('cover.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aF6kAAAAASUVORK5CYII=')),
            ], $owner);
            $this->fail('Expected the required content constraint to reject this draft.');
        } catch (\Illuminate\Database\QueryException $error) {
            $this->assertSame([], Storage::disk('notebook')->allFiles());
        }
    }

    public function test_cover_validation_and_creation_permissions(): void
    {
        Storage::fake('notebook');
        $payload = ['title' => 'Valid title', 'content' => 'Content', 'cover_template' => 'invalid'];
        $this->postJson('/api/v1/articles', $payload)->assertUnauthorized();
        $this->actingAs($this->createUserWithRole('user'), 'sanctum')->postJson('/api/v1/articles', $payload)->assertForbidden();
        $this->actingAs($this->createUserWithRole('contributor'), 'sanctum')->postJson('/api/v1/articles', $payload)->assertUnprocessable();
        unset($payload['cover_template']);
        $payload['cover_image'] = UploadedFile::fake()->create('image.svg', 1, 'image/svg+xml');
        $this->post('/api/v1/articles', $payload, ['Accept' => 'application/json'])->assertUnprocessable();
        $payload['cover_image'] = UploadedFile::fake()->createWithContent('huge.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aF6kAAAAASUVORK5CYII='))->size(5121);
        $this->post('/api/v1/articles', $payload, ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame([], Storage::disk('notebook')->allFiles());
    }
}
