<?php

namespace Tests\Feature\AI;

use App\Jobs\ProcessNotebookDocument;
use App\Services\AI\NotebookService;
use Illuminate\Support\Facades\Queue;
use App\Models\Conversation;
use App\Models\NotebookDocument;
use App\Models\NotebookDocumentChunk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * AI-01 Conversations API contract and privacy gate.
 *
 * Admin is intentionally table-tested as a regular non-owner: reading another
 * user's conversation must be 404 in V1 until Product/Privacy approve P9.
 */
class ConversationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_unauthorized_on_every_conversation_endpoint(): void
    {
        $conversation = $this->conversationFor($this->createUser());

        $this->getJson('/api/ai/conversations')->assertUnauthorized();
        $this->postJson('/api/ai/conversations', ['title' => 'Guest chat'])->assertUnauthorized();
        $this->getJson("/api/ai/conversations/{$conversation->id}")->assertUnauthorized();
        $this->patchJson("/api/ai/conversations/{$conversation->id}", ['title' => 'Guest rename'])->assertUnauthorized();
        $this->deleteJson("/api/ai/conversations/{$conversation->id}")->assertUnauthorized();

        $this->assertDatabaseHas('conversations', [
            'id' => $conversation->id,
            'title' => 'Conversation',
        ]);
    }

    public function test_user_lists_only_own_conversations_with_pagination_meta(): void
    {
        $owner = $this->createUser();
        foreach (range(1, 21) as $index) {
            $this->conversationFor($owner, "Own {$index}");
        }
        $this->conversationFor($this->createUser(), 'Foreign conversation');
        Sanctum::actingAs($owner);

        $response = $this->getJson('/api/ai/conversations')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 21)
            ->assertJsonPath('meta.last_page', 2);

        $this->assertSame(
            [$owner->id],
            array_values(array_unique(array_column($response->json('data'), 'user_id'))),
        );
        $this->assertSame(0, $response->json('data.0.messages_count'));

        $this->getJson('/api/ai/conversations?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_list_filters_chat_and_notebook_modes(): void
    {
        $owner = $this->createUser();
        $chat = $this->conversationFor($owner, 'Chat', 'chat');
        $notebook = $this->conversationFor($owner, 'Notebook', 'notebook');
        Sanctum::actingAs($owner);

        $this->getJson('/api/ai/conversations')->assertOk()->assertJsonPath('data.0.id', $chat->id)->assertJsonPath('data.0.mode', 'chat');
        $this->getJson('/api/ai/conversations?mode=notebook')->assertOk()->assertJsonPath('data.0.id', $notebook->id)->assertJsonPath('data.0.mode', 'notebook');
        $this->getJson('/api/ai/conversations?mode=invalid')->assertUnprocessable()->assertJsonValidationErrors('mode');
    }

    public function test_first_notebook_document_sets_notebook_title(): void
    {
        config()->set('services.ai.url', 'http://ai-service:8000');
        config()->set('services.ai.token', 'test-token');
        Storage::fake('notebook');
        Queue::fake();
        Http::fake(['http://ai-service:8000/v1/notebook/ingest' => Http::response(['dimensions' => 384, 'title' => 'Kiến thức PostgreSQL', 'summary' => 'Summary', 'chunks' => [['position' => 0, 'page' => 1, 'content' => 'PostgreSQL basics.', 'embedding' => array_fill(0, 384, 0.1)]]])]);
        $owner = $this->createUser();
        $notebook = $this->conversationFor($owner, null, 'notebook');
        Sanctum::actingAs($owner);

        $response = $this->post('/api/ai/notebook/documents', ['conversation_id' => $notebook->id, 'documents' => [UploadedFile::fake()->create('postgres.pdf', 10, 'application/pdf')]])
            ->assertCreated()
            ->assertJsonPath('data.0.conversation_id', $notebook->id)
            ->assertJsonPath('data.0.status', 'processing');
        Http::assertNothingSent();
        Queue::assertPushed(ProcessNotebookDocument::class);
        (new ProcessNotebookDocument($response->json('data.0.id')))->handle(app(NotebookService::class));

        $this->assertDatabaseHas('conversations', ['id' => $notebook->id, 'mode' => 'notebook', 'title' => 'Kiến thức PostgreSQL']);
    }

    public function test_failed_notebook_keeps_source_and_retry_reuses_document(): void
    {
        config()->set('services.ai.url', 'http://ai-service:8000');
        config()->set('services.ai.token', 'test-token');
        Storage::fake('notebook');
        Queue::fake();
        Http::fake(['http://ai-service:8000/v1/notebook/ingest' => Http::sequence()->push([], 503)->push([
            'dimensions' => 384, 'title' => 'Retry success', 'summary' => 'Summary',
            'chunks' => [['position' => 0, 'page' => 1, 'content' => 'Retry content.', 'embedding' => array_fill(0, 384, 0.1)]],
        ])]);
        $owner = $this->createUser();
        $notebook = $this->conversationFor($owner, 'Retry', 'notebook');
        Sanctum::actingAs($owner);

        $response = $this->post('/api/ai/notebook/documents', [
            'conversation_id' => $notebook->id,
            'documents' => [UploadedFile::fake()->create('retry.pdf', 10, 'application/pdf')],
        ])->assertCreated()->assertJsonPath('data.0.status', 'processing');
        $document = NotebookDocument::query()->findOrFail($response->json('data.0.id'));
        Storage::disk('notebook')->assertExists($document->storage_path);
        (new ProcessNotebookDocument($document->id))->handle(app(NotebookService::class));
        $this->assertSame('failed', $document->fresh()->status);

        Http::fake(['http://ai-service:8000/v1/notebook/ingest' => Http::response([
            'dimensions' => 384, 'title' => 'Retry success', 'summary' => 'Summary',
            'chunks' => [['position' => 0, 'page' => 1, 'content' => 'Retry content.', 'embedding' => array_fill(0, 384, 0.1)]],
        ])]);
        $this->postJson("/api/ai/notebook/documents/{$document->id}/retry")
            ->assertOk()->assertJsonPath('data.status', 'processing');
        (new ProcessNotebookDocument($document->id))->handle(app(NotebookService::class));
        $this->assertSame('ready', $document->fresh()->status);
        $this->assertDatabaseCount('notebook_documents', 1);
        $this->assertSame(1, NotebookDocumentChunk::query()->where('document_id', $document->id)->count());
        Storage::disk('notebook')->assertExists($document->storage_path);
        $this->postJson("/api/ai/notebook/documents/{$document->id}/retry")->assertStatus(409);
    }

    public function test_real_database_queue_processes_upload_and_rejects_foreign_retry(): void
    {
        config()->set('queue.default', 'database');
        config()->set('services.ai.url', 'http://ai-service:8000');
        config()->set('services.ai.token', 'test-token');
        Storage::fake('notebook');
        Http::fake(['http://ai-service:8000/v1/notebook/ingest' => Http::response([
            'dimensions' => 384, 'title' => 'Queued PDF', 'summary' => 'Summary',
            'chunks' => [['position' => 0, 'page' => 1, 'content' => 'Queued content.', 'embedding' => array_fill(0, 384, 0.1)]],
        ])]);
        $owner = $this->createUser();
        $notebook = $this->conversationFor($owner, null, 'notebook');
        Sanctum::actingAs($owner);
        $response = $this->post('/api/ai/notebook/documents', [
            'conversation_id' => $notebook->id,
            'documents' => [UploadedFile::fake()->create('queued.pdf', 10, 'application/pdf')],
        ])->assertCreated()->assertJsonPath('data.0.status', 'processing');
        Http::assertNothingSent();
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'notebooks', '--once' => true, '--tries' => 1])->assertSuccessful();
        $id = $response->json('data.0.id');
        $this->assertDatabaseHas('notebook_documents', ['id' => $id, 'status' => 'ready']);
        $this->assertDatabaseCount('jobs', 0);
        Sanctum::actingAs($this->createUser());
        $this->postJson("/api/ai/notebook/documents/{$id}/retry")->assertNotFound();
        $this->getJson("/api/ai/notebook/documents/{$id}")->assertNotFound();
    }

    public function test_notebook_query_balances_two_documents_and_deduplicates_citations(): void
    {
        config()->set('services.ai.url', 'http://ai-service:8000');
        config()->set('services.ai.token', 'test-token');
        $owner = $this->createUser();
        $notebook = $this->conversationFor($owner, 'Sources', 'notebook');
        $vector = array_fill(0, 384, 0.1);
        $first = $this->readyDocument($owner, $notebook, 'copy.pdf', 'First source', $vector);
        $second = $this->readyDocument($owner, $notebook, 'copy.pdf', 'Second source', $vector);
        Http::fake([
            'http://ai-service:8000/v1/embedding/query' => Http::response(['embedding' => $vector]),
            'http://ai-service:8000/v1/notebook/answer' => fn ($request) => Http::response(['answer' => 'Grounded synthesis. '.implode(' ', array_map(fn ($c) => '[source:'.$c['source_id'].']', $request['chunks']))]),
        ]);

        Sanctum::actingAs($owner);
        $response = $this->postJson('/api/ai/notebook/query', ['conversation_id' => $notebook->id, 'question' => 'Compare sources', 'document_ids' => [$first->id, $second->id]])
            ->assertOk()
            ->assertJsonPath('data.answer', 'Grounded synthesis. [1] [2]')
            ->assertJsonCount(2, 'data.citations')
            ->assertJsonCount(2, 'data.chat_history')
            ->assertJsonPath('data.chat_history.0.role', 'user')
            ->assertJsonPath('data.chat_history.1.role', 'assistant')
            ->assertJsonPath('data.chat_history.1.metadata.citations.0.filename', 'copy.pdf');
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_column($response->json('data.citations'), 'document_id'));
        $this->assertDatabaseHas('messages', ['conversation_id' => $notebook->id, 'role' => 'user', 'content' => 'Compare sources']);
        $this->assertDatabaseHas('messages', ['conversation_id' => $notebook->id, 'role' => 'assistant', 'content' => 'Grounded synthesis. [1] [2]']);
        Http::assertSent(function ($request): bool {
            if (! str_ends_with($request->url(), '/v1/notebook/answer')) {
                return false;
            }
            $body = $request->data();
            return count($body['documents']) === 2
                && ! array_key_exists('chunk_count', $body['documents'][0])
                && count(array_unique(array_column($body['chunks'], 'content'))) === 2;
        });
    }

    public function test_notebook_cites_only_used_chunks_and_rejects_unknown_sources(): void
    {
        config()->set('services.ai.url', 'http://ai-service:8000');
        config()->set('services.ai.token', 'test-token');
        $owner = $this->createUser();
        $notebook = $this->conversationFor($owner, 'Sources', 'notebook');
        $vector = array_fill(0, 384, 0.1);
        $first = $this->readyDocument($owner, $notebook, 'one.pdf', 'Exact original passage', $vector);
        $this->readyDocument($owner, $notebook, 'unused.pdf', 'Unused passage', $vector);
        Http::fake([
            '*/v1/embedding/query' => Http::response(['embedding' => $vector]),
            '*/v1/notebook/answer' => function ($request) {
                $source = collect($request['chunks'])->firstWhere('content', 'Exact original passage');
                return Http::response(['answer' => 'Answer [source:'.$source['source_id'].']']);
            },
        ]);
        Sanctum::actingAs($owner);
        $this->postJson('/api/ai/notebook/query', ['conversation_id' => $notebook->id, 'question' => 'Which passage?'])
            ->assertOk()->assertJsonCount(1, 'data.citations')
            ->assertJsonPath('data.citations.0.document_id', $first->id)
            ->assertJsonPath('data.citations.0.excerpt', 'Exact original passage')
            ->assertJsonPath('data.answer', 'Answer [1]');
    }

    public function test_notebook_passes_below_old_threshold_to_answer_model(): void
    {
        config()->set('services.ai.url', 'http://ai-service:8000');
        $owner = $this->createUser();
        $notebook = $this->conversationFor($owner, 'Sources', 'notebook');
        $query = array_fill(0, 384, 0.0);
        $query[0] = 1.0;
        $passage = $query;
        $passage[0] = 0.75;
        $passage[1] = sqrt(1 - 0.75 ** 2);
        $this->readyDocument($owner, $notebook, 'paper.pdf', 'Relevant passage', $passage);
        Http::fake([
            '*/v1/embedding/query' => Http::response(['embedding' => $query]),
            '*/v1/notebook/answer' => fn ($request) => Http::response(['answer' => 'Supported [source:'.$request['chunks'][0]['source_id'].']']),
        ]);
        Sanctum::actingAs($owner);
        $this->postJson('/api/ai/notebook/query', ['conversation_id' => $notebook->id, 'question' => 'Which passage?'])
            ->assertOk()->assertJsonPath('data.answer', 'Supported [1]')->assertJsonCount(1, 'data.citations');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/notebook/answer') && $request['chunks'][0]['content'] === 'Relevant passage');
    }

    public function test_notebook_accepts_no_answer_from_model_for_unrelated_passages(): void
    {
        config()->set('services.ai.url', 'http://ai-service:8000');
        $owner = $this->createUser();
        $notebook = $this->conversationFor($owner, 'Sources', 'notebook');
        $this->readyDocument($owner, $notebook, 'unrelated.pdf', 'Unrelated', array_fill(0, 384, -0.1));
        Http::fake([
            '*/v1/embedding/query' => Http::response(['embedding' => array_fill(0, 384, 0.1)]),
            '*/v1/notebook/answer' => Http::response(['answer' => 'Không tìm thấy thông tin trong tài liệu đã chọn.']),
        ]);
        Sanctum::actingAs($owner);
        $this->postJson('/api/ai/notebook/query', ['conversation_id' => $notebook->id, 'question' => 'Which passage?'])
            ->assertOk()->assertJsonPath('data.answer', 'Không tìm thấy thông tin trong tài liệu đã chọn.')->assertJsonCount(0, 'data.citations');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/notebook/answer'));
    }

    public function test_notebook_hybrid_retrieval_keeps_equation_with_low_vector_score(): void
    {
        config()->set('services.ai.url', 'http://ai-service:8000');
        $owner = $this->createUser();
        $notebook = $this->conversationFor($owner, 'Paper', 'notebook');
        $vector = array_fill(0, 384, 0.1);
        $doc = $this->readyDocument($owner, $notebook, 'paper.pdf', 'Equation (17): forecast = change + previous observation', array_fill(0, 384, -0.1));
        NotebookDocumentChunk::query()->create(['document_id'=>$doc->id,'position'=>1,'page'=>1,'content_hash'=>hash('sha256','Daily closing values.'),'content'=>'Daily closing values.','embedding'=>'['.implode(',',array_fill(0,384,-0.1)).']']);
        foreach (range(2, 26) as $position) {
            NotebookDocumentChunk::query()->create(['document_id'=>$doc->id,'position'=>$position,'page'=>2,'content_hash'=>hash('sha256', 'Other '.$position),'content'=>'Unrelated '.$position,'embedding'=>'['.implode(',', $vector).']']);
        }
        Http::fake([
            '*/v1/embedding/query' => Http::response(['embedding'=>$vector,'queries'=>[['embedding'=>$vector,'terms'=>['(17)']]]]),
            '*/v1/notebook/answer' => function ($request) {
                $source = collect($request['chunks'])->first(fn ($c) => str_contains($c['content'], '(17)'));
                $this->assertNotNull($source);
                $this->assertTrue(collect($request['chunks'])->contains('content', 'Daily closing values.'));
                return Http::response(['answer'=>'Formula [source:'.$source['source_id'].']']);
            },
        ]);
        Sanctum::actingAs($owner);
        $this->postJson('/api/ai/notebook/query', ['conversation_id'=>$notebook->id,'question'=>'Eq. (17)?'])
            ->assertOk()->assertJsonPath('data.answer','Formula [1]');
    }

    public function test_notebook_unknown_citation_fails_without_saving_messages(): void
    {
        config()->set('services.ai.url', 'http://ai-service:8000');
        $owner = $this->createUser();
        $notebook = $this->conversationFor($owner, 'Paper', 'notebook');
        $vector = array_fill(0,384,0.1);
        $this->readyDocument($owner,$notebook,'paper.pdf','Source',$vector);
        Http::fake(['*/v1/embedding/query'=>Http::response(['embedding'=>$vector]),'*/v1/notebook/answer'=>Http::response(['answer'=>'Claim [source:invented]'])]);
        Sanctum::actingAs($owner);
        $this->postJson('/api/ai/notebook/query',['conversation_id'=>$notebook->id,'question'=>'Explain'])->assertStatus(502);
        $this->assertDatabaseMissing('messages',['conversation_id'=>$notebook->id]);
    }

    public function test_notebook_provider_timeout_returns_504_without_saving_messages(): void
    {
        config()->set('services.ai.url', 'http://ai-service:8000');
        $owner=$this->createUser();
        $notebook=$this->conversationFor($owner,'Paper','notebook');
        $vector=array_fill(0,384,0.1);
        $this->readyDocument($owner,$notebook,'paper.pdf','Source',$vector);
        Http::fake(['*/v1/embedding/query'=>Http::response(['embedding'=>$vector]),'*/v1/notebook/answer'=>Http::response(['detail'=>['code'=>'notebook_answer_timeout']],504)]);
        Sanctum::actingAs($owner);
        $this->postJson('/api/ai/notebook/query',['conversation_id'=>$notebook->id,'question'=>'Explain'])->assertStatus(504);
        $this->assertDatabaseMissing('messages',['conversation_id'=>$notebook->id]);
    }

    public function test_list_orders_conversations_newest_first(): void
    {
        $owner = $this->createUser();
        $oldest = $this->conversationFor($owner, 'Oldest');
        $newest = $this->conversationFor($owner, 'Newest');
        DB::table('conversations')->where('id', $oldest->id)->update(['created_at' => now()->subDay()]);
        DB::table('conversations')->where('id', $newest->id)->update(['created_at' => now()]);
        Sanctum::actingAs($owner);

        $this->getJson('/api/ai/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.id', $newest->id)
            ->assertJsonPath('data.1.id', $oldest->id);
    }

    public function test_create_derives_owner_from_authenticated_user_and_ignores_client_user_id(): void
    {
        $owner = $this->createUser();
        $other = $this->createUser();
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/ai/conversations', [
            'title' => '  SQL study plan  ',
            'user_id' => $other->id,
        ])
            ->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.user_id', $owner->id)
            ->assertJsonPath('data.title', 'SQL study plan')
            ->assertJsonPath('data.messages_count', 0);

        $this->assertDatabaseHas('conversations', [
            'id' => $response->json('data.id'),
            'user_id' => $owner->id,
            'title' => 'SQL study plan',
        ]);
        $this->assertDatabaseMissing('conversations', ['user_id' => $other->id]);
    }

    public function test_create_accepts_missing_or_blank_title_as_null(): void
    {
        Sanctum::actingAs($this->createUser());

        $this->postJson('/api/ai/conversations')
            ->assertCreated()
            ->assertJsonPath('data.title', null);

        $this->postJson('/api/ai/conversations', ['title' => '   '])
            ->assertCreated()
            ->assertJsonPath('data.title', null);

        $this->assertDatabaseCount('conversations', 2);
    }

    public function test_show_returns_own_conversation_with_message_count_and_no_messages_array(): void
    {
        $owner = $this->createUser();
        $conversation = $this->conversationFor($owner, 'Private chat');
        $this->messageFor($conversation, 'user', 'Hello');
        $this->messageFor($conversation, 'assistant', 'Hi');
        Sanctum::actingAs($owner);

        $this->getJson("/api/ai/conversations/{$conversation->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $conversation->id)
            ->assertJsonPath('data.messages_count', 2)
            ->assertJsonMissingPath('data.messages');

        $foreign = $this->conversationFor($this->createUser(), 'Foreign chat');
        $this->getJson("/api/ai/conversations/{$foreign->id}")->assertNotFound();
        $this->getJson('/api/ai/conversations/'.Str::uuid())->assertNotFound();
        $this->getJson('/api/ai/conversations/not-a-uuid')->assertNotFound();
    }

    public function test_owner_can_rename_but_foreign_conversation_is_not_found(): void
    {
        $owner = $this->createUser();
        $other = $this->createUser();
        $conversation = $this->conversationFor($owner, 'Original title');
        Sanctum::actingAs($owner);

        $this->patchJson("/api/ai/conversations/{$conversation->id}", [
            'title' => 'Renamed title',
            'user_id' => $other->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed title')
            ->assertJsonPath('data.user_id', $owner->id)
            ->assertJsonPath('data.messages_count', 0);

        $this->assertDatabaseHas('conversations', [
            'id' => $conversation->id,
            'user_id' => $owner->id,
            'title' => 'Renamed title',
        ]);

        $foreign = $this->conversationFor($other, 'Foreign title');
        $this->patchJson("/api/ai/conversations/{$foreign->id}", ['title' => 'Hijacked'])
            ->assertNotFound();
        $this->assertDatabaseHas('conversations', [
            'id' => $foreign->id,
            'title' => 'Foreign title',
        ]);
    }

    public function test_owner_delete_cascades_messages_and_foreign_delete_is_not_found(): void
    {
        $owner = $this->createUser();
        $conversation = $this->conversationFor($owner, 'Delete me');
        $first = $this->messageFor($conversation, 'user', 'First message');
        $second = $this->messageFor($conversation, 'assistant', 'Second message');
        Sanctum::actingAs($owner);

        $this->deleteJson("/api/ai/conversations/{$conversation->id}")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('messages', ['id' => $first]);
        $this->assertDatabaseMissing('messages', ['id' => $second]);

        $foreign = $this->conversationFor($this->createUser(), 'Foreign chat');
        $foreignMessage = $this->messageFor($foreign, 'user', 'Private message');
        $this->deleteJson("/api/ai/conversations/{$foreign->id}")->assertNotFound();
        $this->assertDatabaseHas('conversations', ['id' => $foreign->id]);
        $this->assertDatabaseHas('messages', ['id' => $foreignMessage]);
    }

    public function test_owner_delete_removes_notebook_storage_before_document_cascade(): void
    {
        Storage::fake('notebook');
        $owner = $this->createUser();
        $notebook = $this->conversationFor($owner, 'Notebook', 'notebook');
        $document = $this->readyDocument($owner, $notebook, 'source.pdf', 'Source', array_fill(0, 384, 0.1));
        Storage::disk('notebook')->put($document->storage_path, 'pdf');
        Sanctum::actingAs($owner);

        $this->deleteJson("/api/ai/conversations/{$notebook->id}")->assertOk();

        Storage::disk('notebook')->assertMissing($document->storage_path);
        $this->assertDatabaseMissing('notebook_documents', ['id' => $document->id]);
    }

    public function test_validation_rejects_invalid_titles(): void
    {
        $owner = $this->createUser();
        $conversation = $this->conversationFor($owner);
        Sanctum::actingAs($owner);

        $this->postJson('/api/ai/conversations', ['title' => str_repeat('x', 121)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
        $this->postJson('/api/ai/conversations', ['title' => ['not', 'a', 'string']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');

        $this->patchJson("/api/ai/conversations/{$conversation->id}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
        $this->patchJson("/api/ai/conversations/{$conversation->id}", ['title' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
        $this->patchJson("/api/ai/conversations/{$conversation->id}", ['title' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
        $this->patchJson("/api/ai/conversations/{$conversation->id}", ['title' => str_repeat('x', 121)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');

        $this->assertDatabaseHas('conversations', [
            'id' => $conversation->id,
            'title' => 'Conversation',
        ]);
    }

    public function test_contributor_is_treated_like_a_regular_owner(): void
    {
        $contributor = $this->createUser();
        $this->assignRole($contributor, 'contributor');
        $own = $this->conversationFor($contributor, 'Contributor chat');
        $foreign = $this->conversationFor($this->createUser(), 'Foreign chat');
        Sanctum::actingAs($contributor);

        $this->getJson('/api/ai/conversations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);

        $this->postJson('/api/ai/conversations', ['title' => 'New chat'])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $contributor->id);
        $this->patchJson("/api/ai/conversations/{$own->id}", ['title' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed');

        $this->getJson("/api/ai/conversations/{$foreign->id}")->assertNotFound();
        $this->patchJson("/api/ai/conversations/{$foreign->id}", ['title' => 'Hijacked'])->assertNotFound();
        $this->deleteJson("/api/ai/conversations/{$foreign->id}")->assertNotFound();
    }

    public function test_admin_cannot_read_or_modify_another_users_conversation(): void
    {
        $admin = $this->createUser();
        $this->assignRole($admin, 'admin');
        $foreign = $this->conversationFor($this->createUser(), 'User private chat');
        $message = $this->messageFor($foreign, 'user', 'Private content');
        Sanctum::actingAs($admin);

        $this->getJson('/api/ai/conversations')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);

        $this->getJson("/api/ai/conversations/{$foreign->id}")->assertNotFound();
        $this->patchJson("/api/ai/conversations/{$foreign->id}", ['title' => 'Admin edit'])
            ->assertNotFound();
        $this->deleteJson("/api/ai/conversations/{$foreign->id}")->assertNotFound();

        $this->assertDatabaseHas('conversations', [
            'id' => $foreign->id,
            'title' => 'User private chat',
        ]);
        $this->assertDatabaseHas('messages', ['id' => $message]);
    }

    private function createUser(): User
    {
        return User::query()->create([
            'name' => 'Conversation user',
            'email' => 'conversation-'.Str::uuid().'@example.test',
            'password' => 'password',
        ]);
    }

    private function conversationFor(User $user, ?string $title = 'Conversation', string $mode = 'chat'): Conversation
    {
        return Conversation::query()->create([
            'user_id' => $user->id,
            'title' => $title,
            'mode' => $mode,
        ]);
    }

    private function messageFor(Conversation $conversation, string $role, string $content): string
    {
        $id = (string) Str::uuid();
        DB::table('messages')->insert([
            'id' => $id,
            'conversation_id' => $conversation->id,
            'role' => $role,
            'content' => $content,
            'created_at' => now(),
        ]);

        return $id;
    }

    private function readyDocument(User $user, Conversation $notebook, string $filename, string $content, array $vector): NotebookDocument
    {
        $document = NotebookDocument::query()->create(['user_id' => $user->id, 'conversation_id' => $notebook->id, 'original_filename' => $filename, 'storage_path' => 'notebook/'.Str::uuid().'.pdf', 'size_bytes' => 1, 'status' => 'ready', 'chunk_count' => 1]);
        NotebookDocumentChunk::query()->create(['document_id' => $document->id, 'position' => 0, 'page' => 1, 'content_hash' => hash('sha256', $content), 'content' => $content, 'embedding' => '['.implode(',', $vector).']']);
        return $document;
    }

    private function assignRole(User $user, string $name): void
    {
        $roleId = DB::table('roles')->where('name', $name)->value('id');
        if (! $roleId) {
            $roleId = (string) Str::uuid();
            DB::table('roles')->insert([
                'id' => $roleId,
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role_id' => $roleId,
            'created_at' => now(),
        ]);
    }
}
