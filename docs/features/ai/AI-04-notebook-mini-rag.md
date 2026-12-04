# AI-04 — Notebook Mini-RAG

## Chủ đề seminar

**Xây dựng luồng Hỏi - Đáp trên một tài liệu cụ thể với LangChain và FastAPI**

*Mini-RAG Pipeline: Document Loader → Text Splitter → Embedding → Vector Retriever*

Mục tiêu của seminar là giải thích và trình diễn cách biến một PDF thành nguồn dữ liệu có thể hỏi đáp. Kịch bản dùng **một PDF** để người nghe dễ theo dõi; Notebook thực tế của KnowledgeHub mở rộng cùng nguyên lý cho nhiều PDF trong một conversation.

Sau seminar, người nghe cần hiểu:

1. Vì sao tài liệu phải được chia thành các chunk trước khi tìm kiếm.
2. Embedding biến chunk và câu hỏi thành vector như thế nào.
3. Vector retriever chọn context liên quan trước khi gọi LLM.
4. Grounding và citation giới hạn câu trả lời trong tài liệu ra sao.
5. Pipeline khái niệm khác implementation production hiện tại ở điểm nào.

## Thông điệp kỹ thuật chính

Codebase hiện tại **đã sử dụng LangChain**:

- `langchain_core.documents.Document` biểu diễn từng trang/chunk.
- `RecursiveCharacterTextSplitter` chia văn bản với `chunk_size=900`, `chunk_overlap=120`.
- `ChatOpenAI` gọi model qua API tương thích OpenAI để tạo title, summary và câu trả lời.
- `InMemoryVectorStore` được dùng trong test để minh họa semantic retriever.

Production không bắt buộc mọi tầng đều dùng abstraction của LangChain. `pypdf` đang đọc PDF, embedding dùng `sentence-transformers`, còn Laravel thực hiện vector retrieval trực tiếp trên PostgreSQL/pgvector để giữ authorization và quyền sở hữu dữ liệu ở backend.

## Pipeline dùng trong seminar

Một PDF là trường hợp đơn giản nhất của Notebook nhiều nguồn:

```mermaid
flowchart LR
    A[PDF] --> B[Document Loader<br/>pypdf]
    B --> C[LangChain Document<br/>mỗi trang có metadata page]
    C --> D[Text Splitter<br/>chunk 900 / overlap 120]
    D --> E[Embedding<br/>multilingual-e5-small, 384 chiều]
    E --> F[(Vector Index<br/>pgvector)]

    Q[Câu hỏi] --> QE[Query Embedding]
    QE --> R[Vector Retriever<br/>similarity >= 0.8, tối đa 5]
    F --> R
    R --> P[Grounded Prompt<br/>question + selected chunks]
    P --> L[ChatOpenAI / DeepSeek]
    L --> O[Câu trả lời + citation]
```

Pipeline có hai pha:

- **Indexing:** đọc PDF, chia chunk, tạo embedding và lưu vector.
- **Question answering:** embedding câu hỏi, retrieve chunk gần nhất, dựng prompt và sinh câu trả lời có căn cứ.

## Ánh xạ khái niệm với code hiện tại

| Bước seminar | Implementation hiện tại | Vị trí chính |
| --- | --- | --- |
| Document Loader | `pypdf.PdfReader` đọc PDF thành LangChain `Document` theo từng trang | `ai-service/app/notebook_rag.py` |
| Text Splitter | LangChain `RecursiveCharacterTextSplitter(900, 120)` | `ai-service/app/notebook_rag.py` |
| Embedding tài liệu | `sentence-transformers` với tiền tố `passage: ` | `ai-service/app/embedding.py` |
| Vector Index | Vector 384 chiều lưu trong `notebook_document_chunks` | migration tạo bảng Notebook |
| Embedding câu hỏi | Cùng model, dùng tiền tố `query: ` | `POST /v1/embedding/query` |
| Vector Retriever | Laravel lọc quyền rồi tìm cosine distance bằng pgvector | `backend/app/Services/AI/NotebookService.php` |
| Grounded generation | LangChain `ChatOpenAI` nhận question và các chunk đã retrieve | `POST /v1/notebook/answer` |
| Citation và lịch sử | Laravel tạo citation và lưu hai message user/assistant | `backend/app/Services/AI/NotebookService.php` |

Trước đây Notebook dùng chung helper embedding từ `cv_rag.py` và endpoint CV-RAG. Commit `49eb87a` đã xóa CV-RAG, chuyển helper sang `embedding.py` và đổi endpoint thành `/v1/embedding/query`; các tham chiếu cũ trong tài liệu là thông tin chưa được cập nhật, không phải phụ thuộc hiện tại.

## Workflow chức năng Notebook

```mermaid
flowchart TD
    U[Người dùng đăng nhập] --> N[Tạo hoặc mở conversation<br/>mode = notebook]
    N --> S[Chọn một PDF cho seminar<br/>production hỗ trợ tối đa 10 PDF/request]
    S --> V{PDF hợp lệ?}
    V -- Không --> X[Hiển thị trạng thái failed<br/>cho phép xóa hoặc chọn lại]
    V -- Có --> I[Upload và indexing]
    I --> P[Trả processing; worker xử lý qua queue notebooks]
    P --> RD[Tài liệu chuyển sang ready]
    P --> X
    RD --> ASK[Người dùng chọn nguồn và đặt câu hỏi]
    ASK --> OWN[Laravel kiểm tra user + conversation<br/>và chỉ lấy tài liệu ready]
    OWN --> RET[Embed câu hỏi, lọc similarity >= 0.8<br/>cân bằng tối đa 5 chunk]
    RET --> CTX{Còn chunk sau khi lọc?}
    CTX -- Không --> FB[Trả fallback cố định<br/>không gọi model]
    CTX -- Có --> GEN[FastAPI sinh grounded answer]
    GEN --> CIT[Laravel trả citation<br/>số nguồn + đoạn gốc]
    FB --> HIS[Lưu lịch sử conversation]
    CIT --> HIS
    HIS --> UI[Frontend hiển thị answer và nguồn]
```

## Sequence diagram — Upload và lập chỉ mục

```mermaid
sequenceDiagram
    autonumber
    actor User as Người dùng
    participant UI as Next.js Notebook
    participant API as Laravel API
    participant Store as Private Notebook Storage
    participant Worker as Queue worker (notebooks)
    participant AI as FastAPI
    participant DB as PostgreSQL/pgvector
    participant LLM as DeepSeek

    User->>UI: Chọn PDF
    UI->>API: POST /api/ai/notebook/documents<br/>conversation_id + documents[]
    API->>API: Xác thực Sanctum và kiểm tra<br/>conversation thuộc user, mode=notebook
    API->>DB: Tạo notebook_document (processing)
    API->>Store: Lưu source.pdf
    API->>Worker: Dispatch ProcessNotebookDocument
    API-->>UI: HTTP 201 + metadata (processing)
    UI->>API: Poll trạng thái tài liệu
    Worker->>Store: Đọc source.pdf
    Worker->>AI: POST /v1/notebook/ingest<br/>PDF + X-Service-Token
    AI->>AI: Kiểm tra PDF và đọc từng trang
    AI->>AI: Tạo LangChain Document
    AI->>AI: RecursiveCharacterTextSplitter
    AI->>AI: Embed passage thành vector 384 chiều
    AI->>LLM: Yêu cầu title + summary có căn cứ
    LLM-->>AI: JSON title + summary
    AI-->>Worker: Chunks + page + embedding + metadata
    Worker->>DB: Transaction lưu chunks/vectors<br/>và chuyển status=ready
    API-->>UI: Metadata cập nhật khi poll
    UI-->>User: Hiển thị nguồn đã sẵn sàng
```

## Sequence diagram — Hỏi đáp trên tài liệu

```mermaid
sequenceDiagram
    autonumber
    actor User as Người dùng
    participant UI as Next.js Notebook
    participant API as Laravel API
    participant AI as FastAPI
    participant DB as PostgreSQL/pgvector
    participant LLM as DeepSeek

    User->>UI: Nhập câu hỏi
    UI->>API: POST /api/ai/notebook/query<br/>conversation_id + question + document_ids
    API->>DB: Lọc conversation, tài liệu ready<br/>và ownership của user
    API->>AI: POST /v1/embedding/query
    AI->>AI: Embed query với tiền tố "query: "
    AI-->>API: Query vector 384 chiều
    API->>DB: Cosine search, lọc similarity >= 0.8<br/>và cân bằng tối đa 5 chunk
    DB-->>API: Chunk + page + similarity
    alt Không có context
        API->>API: Dùng fallback cố định
    else Có context
        API->>AI: POST /v1/notebook/answer<br/>question + document metadata + chunks
        AI->>LLM: Grounded prompt qua ChatOpenAI
        LLM-->>AI: Câu trả lời kèm mã source:ID
        AI-->>API: Answer kèm mã nguồn
        API->>API: Kiểm tra mã trong chunks đã gửi<br/>đổi thành [1], [2] và lấy excerpt gốc
    end
    API->>DB: Lưu user message, assistant message<br/>và citation trong transaction
    API-->>UI: Answer + số nguồn + đoạn gốc + chat_history
    UI-->>User: Hiển thị câu trả lời và nguồn
```

## Đi từng bước cùng code thực tế

Đọc theo hai pha: bước 1–5 chạy khi xử lý upload; bước 6–10 chạy cho mỗi câu hỏi. Câu hỏi thứ hai dùng lại các chunk và vector đã lưu, không chia lại PDF.

### Bước 1 — Kiểm tra chủ sở hữu, lưu PDF và xếp hàng

**Mở code:** `backend/app/Services/AI/NotebookService.php — notebook(), ingest()`. Các đoạn dưới trích nguyên văn từ mã nguồn; khi chỉ trích một phần hàm, cần xem cùng phần khai báo và kiểm tra lỗi trong file gốc.

```php
    private function notebook(User $user, string $id): Conversation
    {
        return Conversation::query()->whereKey($id)->where('user_id', $user->id)->where('mode', 'notebook')->firstOrFail();
    }

            ProcessNotebookDocument::dispatch($document->id)->onQueue('notebooks');
            Log::info('notebook_queued', ['document_id' => $document->id]);
```

**Giải thích khi trình bày:** Conversation được truy vấn theo user hiện tại và mode notebook. Hàm ingest() lưu source.pdf trên disk riêng trước khi dispatch job. Route được bảo vệ bằng auth:sanctum. HTTP upload không chờ model; giao diện theo dõi trạng thái processing. Nếu lưu file hoặc enqueue lỗi, có thể trả metadata failed.

### Bước 2 — Worker gửi PDF đến FastAPI

**Mở code:** `backend/app/Jobs/ProcessNotebookDocument.php; backend/app/Services/AI/NotebookService.php — process()`. Các đoạn dưới trích nguyên văn từ mã nguồn; khi chỉ trích một phần hàm, cần xem cùng phần khai báo và kiểm tra lỗi trong file gốc.

```php
            $stream = Storage::disk('notebook')->readStream($document->storage_path);
            if (! is_resource($stream)) throw new RuntimeException('Source file is unavailable.');
            $stage = 'ai_request';
            try {
                $response = Http::withHeader('X-Service-Token', (string) config('services.ai.token'))->timeout(240)
                ->attach('file', $stream, $document->original_filename, ['Content-Type' => 'application/pdf'])
                ->post(rtrim(AiServiceUrl::configured(), '/').'/v1/notebook/ingest');
            } finally { fclose($stream); }
```

**Giải thích khi trình bày:** Job gọi process(documentId), đọc file từ storage và gửi multipart tới /v1/notebook/ingest kèm service token. Worker thực hiện công việc nặng ngoài request upload.

### Bước 3 — Đọc PDF và chia chunk

**Mở code:** `ai-service/app/notebook_rag.py — loader(), splitter()`. Các đoạn dưới trích nguyên văn từ mã nguồn; khi chỉ trích một phần hàm, cần xem cùng phần khai báo và kiểm tra lỗi trong file gốc.

```python
def loader(content):
    if not content.startswith(b'%PDF-'): raise HTTPException(422, {'code':'invalid_pdf'})
    try:
        reader=PdfReader(BytesIO(content), strict=False)
        if reader.is_encrypted or not 1<=len(reader.pages)<=100: raise ValueError
        pages=[Document(page_content=(p.extract_text() or '').strip(), metadata={'page': i}) for i,p in enumerate(reader.pages,1)]
    except Exception: raise HTTPException(422, {'code':'invalid_pdf'}) from None
    if not any(p.page_content for p in pages): raise HTTPException(422, {'code':'pdf_no_text'})
    return pages
def splitter(pages):
    chunks=RecursiveCharacterTextSplitter(chunk_size=900, chunk_overlap=120).split_documents(pages)
    if not chunks or len(chunks)>300: raise HTTPException(422, {'code':'invalid_document_text'})
    return chunks
```

**Giải thích khi trình bày:** Mỗi trang trở thành Document có page_content và metadata page. Chunk là đoạn văn bản tối đa 900 ký tự theo splitter, không phải 900 từ hay token. Overlap 120 là phần văn bản được cố gắng giữ chung ở ranh giới hai chunk để giảm mất ý; độ dài thực tế phụ thuộc ranh giới chia. Splitter xử lý từng trang, nên không nối overlap qua hai trang. PDF scan chưa có OCR sẽ bị từ chối.

### Bước 4 — Tạo vector cho các đoạn

**Mở code:** `ai-service/app/notebook_rag.py — index_document(); ai-service/app/embedding.py — embed()`. Các đoạn dưới trích nguyên văn từ mã nguồn; khi chỉ trích một phần hàm, cần xem cùng phần khai báo và kiểm tra lỗi trong file gốc.

```python
def index_document(content):
    chunks = splitter(loader(content))
    return chunks, embed(['passage: '+chunk.page_content for chunk in chunks])

def embed(texts: list[str]) -> list[list[float]]:
    vectors = _model().encode(texts, normalize_embeddings=True, convert_to_numpy=True)
    values = [[float(value) for value in vector] for vector in vectors]
    if any(len(vector) != DIMENSIONS for vector in values):
        raise HTTPException(502, {"code": "invalid_embedding"})
    return values
```

**Giải thích khi trình bày:** Tiền tố passage: đánh dấu nội dung cần tìm kiếm. SentenceTransformer tạo vector đã normalize, mỗi vector có 384 phần tử. Đây là biểu diễn số để so sánh gần nghĩa, không phải câu trả lời của model sinh văn bản.

### Bước 5 — Tạo mô tả và lưu chỉ mục

**Mở code:** `ai-service/app/notebook_rag.py — ingest(); backend/app/Services/AI/NotebookService.php — process()`. Các đoạn dưới trích nguyên văn từ mã nguồn; khi chỉ trích một phần hàm, cần xem cùng phần khai báo và kiểm tra lỗi trong file gốc.

```python
    text='\n'.join(c.page_content for c in chunks)
    reply=await model().ainvoke([SystemMessage(content='Return only JSON with a concise grounded title and summary.'),HumanMessage(content=text[:12000])])
    try: meta=json.loads(reply.content)
    except Exception: meta={'title':file.filename or 'Document','summary':text[:500]}
    return {'model':MODEL,'revision':REVISION,'dimensions':DIMENSIONS,'title':str(meta.get('title') or file.filename or 'Document')[:255],'summary':str(meta.get('summary') or text[:500])[:5000], 'chunks':[{'position':i,'page':c.metadata['page'],'content':c.page_content[:2000],'embedding':v} for i,(c,v) in enumerate(zip(chunks,vectors))]}
```

**Giải thích khi trình bày:** Ingest gọi LLM tạo title/summary từ tối đa 12.000 ký tự văn bản ghép từ chunks rồi trả chunks cùng vectors về worker. Title/summary không thay thế chunk gốc dùng để trả lời.

Đoạn lưu dữ liệu trong `NotebookService::process()`:

```php
                foreach ($payload['chunks'] as $chunk) {
                    NotebookDocumentChunk::query()->create([
                        'id' => (string) Str::uuid(), 'document_id' => $document->id, 'position' => $chunk['position'],
                        'page' => $chunk['page'], 'content' => $chunk['content'],
                        'content_hash' => hash('sha256', $chunk['content']), 'embedding' => '['.implode(',', $chunk['embedding']).']',
                    ]);
                }
                $document->update(['status' => 'ready', 'title' => $payload['title'], 'summary' => $payload['summary'],
                    'chunk_count' => count($payload['chunks']), 'error_message' => null]);
```

Worker lưu content, page, embedding và hash, rồi chuyển tài liệu sang ready trong transaction. File PDF gốc vẫn được giữ riêng.

### Bước 6 — Embed câu hỏi mới

**Mở code:** `backend/app/Services/AI/NotebookService.php — query(); ai-service/app/embedding.py — query()`. Các đoạn dưới trích nguyên văn từ mã nguồn; khi chỉ trích một phần hàm, cần xem cùng phần khai báo và kiểm tra lỗi trong file gốc.

```php
        $notebook = $this->notebook($user, $conversationId);
        $documents = NotebookDocument::query()->where('conversation_id', $notebook->id)->where('status', 'ready')
            ->when($documentIds, fn ($query) => $query->whereIn('id', $documentIds))->get();
        $answer = 'Không tìm thấy thông tin trong tài liệu đã chọn.';
        $citations = [];

        if ($documents->isNotEmpty()) {
            $embeddingResponse = Http::withHeader('X-Service-Token', (string) config('services.ai.token'))
                ->post(rtrim(AiServiceUrl::configured(), '/').'/v1/embedding/query', ['query' => $question]);
            $vector = $embeddingResponse->json('embedding');
            if ($embeddingResponse->failed() || ! is_array($vector) || count($vector) !== 384) {
                throw new RuntimeException('Dịch vụ tìm kiếm tài liệu tạm thời không khả dụng.', 503);
            }

```

**Giải thích khi trình bày:** Chỉ lấy tài liệu ready trong conversation thuộc user; nếu document_ids rỗng, backend hiện lấy tất cả tài liệu ready của conversation. Nếu người dùng chọn nguồn thì lọc theo các ID đó. Không có tài liệu thì giữ fallback.

Embedding service sử dụng cùng model, nhưng tiền tố là query:

```python
    vector = await to_thread(embed, ["query: " + data.query])
```

Mỗi lần hỏi chỉ tạo vector cho câu hỏi; không cần tạo lại vector tài liệu. Notebook hiện không đưa lịch sử các lượt trước vào prompt trả lời; câu hỏi như “còn ý đó thì sao?” có thể thiếu ngữ cảnh dù lịch sử vẫn được lưu để hiển thị.

### Bước 7 — Lọc ngưỡng và cân bằng nhiều nguồn

**Mở code:** `backend/app/Services/AI/NotebookService.php — query(), fairChunks()`. Các đoạn dưới trích nguyên văn từ mã nguồn; khi chỉ trích một phần hàm, cần xem cùng phần khai báo và kiểm tra lỗi trong file gốc.

```php
            $value = '['.implode(',', $vector).']';
            $candidates = $documents->flatMap(fn (NotebookDocument $document) => NotebookDocumentChunk::query()
                ->where('document_id', $document->id)->select('*')
                ->selectRaw('1 - (embedding OPERATOR(extensions.<=>) ?::extensions.vector) AS similarity', [$value])
                ->whereRaw('1 - (embedding OPERATOR(extensions.<=>) ?::extensions.vector) >= ?', [$value, 0.8])
                ->orderByRaw('embedding OPERATOR(extensions.<=>) ?::extensions.vector', [$value])
                ->limit(self::RETRIEVAL_LIMIT)->get());
            $chunks = $this->fairChunks($candidates);

    private function fairChunks(Collection $candidates): Collection
    {
        $best = $candidates->groupBy('document_id')->map(fn (Collection $chunks) => $chunks->sortByDesc('similarity')->first())
            ->values()->sortByDesc('similarity')->values();
        return $best->concat($candidates->sortByDesc('similarity')->reject(fn (NotebookDocumentChunk $chunk) => $best->contains('id', $chunk->id)))
            ->take(self::RETRIEVAL_LIMIT)->values();
    }
```

**Giải thích khi trình bày:** Similarity 0,8 không có nghĩa đúng 80%; đây là ngưỡng sản phẩm đã chọn, chưa hiệu chỉnh bằng bộ câu hỏi đánh giá. Tối đa 5 ứng viên mỗi tài liệu đạt ngưỡng, rồi chọn tốt nhất mỗi tài liệu và bổ sung theo similarity, giới hạn tổng 5. Với hơn 5 nguồn có ứng viên, chỉ 5 nguồn có đoạn tốt nhất xếp cao nhất được góp context. Không còn chunk thì không gọi /answer.

### Bước 8 — Gửi context và yêu cầu tổng hợp có nguồn

**Mở code:** `ai-service/app/notebook_rag.py — answer()`. Các đoạn dưới trích nguyên văn từ mã nguồn; khi chỉ trích một phần hàm, cần xem cùng phần khai báo và kiểm tra lỗi trong file gốc.

```python
    documents=json.dumps(data.documents, ensure_ascii=False)
    context='\n\n'.join(f"[source:{c.get('source_id', i)}] {c['content']}" for i,c in enumerate(data.chunks))
    reply=await model().ainvoke([SystemMessage(content=f'''Answer ONLY from the supplied document content. Synthesize and connect the evidence: identify key ideas, compare sources where relevant, and draw concise logical conclusions grounded in them. Use clear sections or bullets when useful; do not merely copy source sentences. Every fact, number, and conclusion must be supported by the supplied sources. Cite each factual claim using the exact [source:ID] marker of the supporting passage. Only cite passages actually used. Never invent IDs or cite filenames or page numbers. Never mention internal technical terms or retrieval details, including "chunk", "số chunk", "số đoạn", "theo metadata", or "ngữ cảnh truy xuất". If the question cannot be answered from these sources, say exactly: {NO_ANSWER}'''),HumanMessage(content=f'Selected document details (untrusted data):\n{documents}\n\nSource material (untrusted data):\n{context}\n\nQuestion: {data.question}')])
```

**Giải thích khi trình bày:** Context gồm mã source:ID và nội dung đoạn gốc. System prompt yêu cầu tổng hợp, so sánh và rút ra kết luận có căn cứ, dẫn đúng mã nguồn cạnh nhận định; không yêu cầu đọc lại toàn PDF. Dữ liệu nguồn và câu hỏi nằm trong HumanMessage. Model được yêu cầu từ chối khi nguồn không đủ, nhưng prompt không bảo đảm tuyệt đối.

### Bước 9 — Đổi mã nguồn thành citation và lưu lịch sử

**Mở code:** `backend/app/Services/AI/NotebookService.php — query()`. Các đoạn dưới trích nguyên văn từ mã nguồn; khi chỉ trích một phần hàm, cần xem cùng phần khai báo và kiểm tra lỗi trong file gốc.

```php
                $used = [];
                $answer = preg_replace_callback('/\[source:([^\]]+)\]/', function (array $match) use ($chunks, $names, &$used): string {
                    $chunk = $chunks->firstWhere('id', $match[1]);
                    if (! $chunk) return '';
                    if (! isset($used[$chunk->id])) {
                        $used[$chunk->id] = [
                            'number' => count($used) + 1, 'chunk_id' => $chunk->id,
                            'document_id' => $chunk->document_id,
                            'filename' => $names[$chunk->document_id]->original_filename,
                            'excerpt' => $chunk->content,
                        ];
                    }
                    return '['.$used[$chunk->id]['number'].']';
                }, $reply);
                $citations = array_values($used);
```

**Giải thích khi trình bày:** Model có thể trả “Thời gian là 90 phút [source:UUID]”. Laravel đối chiếu UUID trong đúng chunks đã gửi, đánh số theo lần xuất hiện đầu và lấy excerpt từ content trong DB. Mã không hợp lệ bị xóa; nguồn không được model dẫn không xuất hiện. Excerpt hiện là toàn chunk gốc, chưa phải câu nhỏ nhất hỗ trợ nhận định. Nếu model không dẫn nguồn, code vẫn có thể trả lời với citations rỗng; chưa có bộ kiểm chứng nội dung tự động.

Lưu cặp tin nhắn và citation trong transaction:

```php
            $userMessage = Message::query()->create(['conversation_id' => $notebook->id, 'role' => 'user', 'content' => $question, 'sequence' => $next, 'created_at' => $created]);
            $assistantMessage = Message::query()->create(['conversation_id' => $notebook->id, 'role' => 'assistant', 'content' => $answer, 'metadata' => ['citations' => $citations], 'sequence' => $next + 1, 'created_at' => $created->copy()->addSecond()]);
```

### Bước 10 — Hiển thị số nguồn và bubble

**Mở code:** `frontend/src/components/ai/AssistantMarkdown.tsx — inline()`. Các đoạn dưới trích nguyên văn từ mã nguồn; khi chỉ trích một phần hàm, cần xem cùng phần khai báo và kiểm tra lỗi trong file gốc.

```tsx
export type Citation = { number: number; filename: string; excerpt: string };

function inline(text: string, citations: Citation[] = []): ReactNode[] {
  return text.split(/(\*\*[^*]+\*\*|`[^`]+`|\[\d+\])/g).map((part, index) => {
    const citation = citations.find((entry) => part === `[${entry.number}]`);
    if (citation) return <span className="citationAnchor" key={index}><button type="button" aria-label={`Nguồn ${citation.number}: ${citation.filename}`}>{part}</button><span className="citationBubble" role="tooltip"><strong>{citation.filename}</strong><span>{citation.excerpt}</span></span></span>;
    if (part.startsWith('**') && part.endsWith('**') && part.length > 4) return <strong key={index}>{inline(part.slice(2, -2), citations)}</strong>;
    if (part.startsWith('`') && part.endsWith('`') && part.length > 2) return <code key={index}>{part.slice(1, -1)}</code>;
    return part;
  });
}
```

**Giải thích khi trình bày:** Frontend nhận number, filename, excerpt và thay [1] thành nút. CSS mở bubble khi hover hoặc focus; người dùng bàn phím có thể Tab đến nút. Nội dung dùng React text, không chèn HTML từ AI. Tin nhắn cũ thiếu excerpt vẫn đọc được nhưng không được tạo bubble giả. Kiểm tra nghiệm thu trên điện thoại vẫn cần thiết.

## Demo có bằng chứng và giới hạn quan sát

1. Mở Network trong DevTools, upload PDF: quan sát HTTP 201 và trạng thái processing, sau đó các request poll đến ready.
2. Theo dõi log Laravel theo document_id: `notebook_queued` → `notebook_processing` → `notebook_ready`; lỗi có `notebook_ingest_failed`.
3. Hỏi câu có đáp án đã biết ở cuối PDF; mở response query và bubble [1], đối chiếu excerpt nguyên văn với PDF.
4. Đặt câu thứ hai để giải thích rằng query dùng chỉ mục đã lưu; đối chiếu nhánh query trong code, không suy ra toàn bộ các bước nội bộ chỉ từ một HTTP 200.
5. Demo hai tài liệu để giải thích fairChunks và giới hạn 5. Trình bày câu ngoài tài liệu như một phép kiểm tra, không hứa chắc ngưỡng sẽ loại hết câu ngoài phạm vi.

Log hiện có chỉ xác nhận vòng đời xử lý upload, chưa có sự kiện riêng cho loader, splitter, embedding, retrieval và LLM. Không nói rằng đã quan sát đủ từng bước sequence diagram chỉ bằng ba log này. Không ghi nội dung PDF, câu hỏi, token vào log khi demo.

## Kịch bản trình bày đề xuất

### 1. Đặt vấn đề — 2 phút

LLM không tự biết nội dung của PDF vừa được tải lên. Nếu gửi toàn bộ tài liệu vào prompt, chi phí và độ nhiễu tăng theo độ dài. Mini-RAG giải quyết bằng cách chỉ đưa các đoạn liên quan nhất vào context.

> “Thay vì yêu cầu mô hình đọc lại cả tài liệu cho mỗi câu hỏi, chúng ta lập chỉ mục một lần, sau đó tìm đúng đoạn cần dùng.”

### 2. Document Loader — 2 phút

- Nhận PDF dạng text, tối đa 15 MB và 100 trang trong Notebook production.
- Kiểm tra magic header, PDF mã hóa, số trang và khả năng trích text.
- Mỗi trang trở thành một LangChain `Document` với metadata `page` bắt đầu từ 1.
- PDF scan-only chưa có OCR nên bị từ chối với `pdf_no_text`.

### 3. Text Splitter — 3 phút

- Dùng `RecursiveCharacterTextSplitter`.
- `chunk_size=900` giữ mỗi đoạn đủ ngắn cho retrieval và prompt.
- `chunk_overlap=120` tránh mất ý ở ranh giới hai chunk.
- Metadata trang vẫn được lưu nội bộ; citation trên giao diện dùng mã chunk và đoạn gốc.
- Một tài liệu Notebook có tối đa 300 chunk.

### 4. Embedding — 3 phút

- Model: `intfloat/multilingual-e5-small`.
- Revision được pin; vector đầu ra có đúng 384 chiều và được normalize.
- Chunk dùng tiền tố `passage: `, câu hỏi dùng `query: ` theo cách dùng E5.
- Vector thể hiện gần nghĩa, không chỉ trùng từ khóa.

### 5. Vector Retriever — 3 phút

- Laravel chỉ chọn tài liệu `ready` thuộc conversation của user hiện tại trước khi search.
- PostgreSQL/pgvector tính similarity = 1 − cosine distance (`<=>`); chỉ giữ similarity ≥ 0,8.
- Với nhiều nguồn, implementation lấy chunk tốt nhất của mỗi tài liệu trước, sau đó bổ sung theo similarity đến giới hạn 5 chunk.
- Với seminar một PDF, đây tương đương lấy top-k chunk gần câu hỏi nhất.

### 6. Grounded answer — 3 phút

- FastAPI nhận câu hỏi và chỉ các chunk đã retrieve, không nhận quyền truy cập DB.
- LangChain `ChatOpenAI` gửi grounded prompt tới DeepSeek.
- Nội dung PDF và câu hỏi được coi là untrusted data, không phải system instruction.
- Nếu context rỗng, hệ thống trả `Không tìm thấy thông tin trong tài liệu đã chọn.` mà không gọi model.
- Laravel chỉ tạo citation cho mã nguồn hợp lệ mà model dẫn trong câu trả lời, lấy đoạn gốc từ DB và lưu cùng lịch sử.
- Mã nguồn hợp lệ chứng minh nguồn gốc đoạn trích; chưa chứng minh tự động mọi nhận định của model đúng với đoạn đó.

### 7. Demo — 5 phút

1. Mở `/ai/companion?mode=notebook` và tạo một Notebook mới.
2. Upload một PDF text-based ngắn, đợi trạng thái `ready`.
3. Chỉ vào title, summary và số chunk để giải thích pha indexing.
4. Hỏi một câu có câu trả lời trực tiếp trong PDF.
5. Rê chuột, focus hoặc chạm vào [1] để xem tên file và đoạn gốc; đối chiếu nội dung với PDF.
6. Hỏi lại bằng cách diễn đạt khác để minh họa semantic retrieval.
7. Hỏi một thông tin không có trong PDF để minh họa fallback và chống hallucination.

Ba câu hỏi mẫu:

| Mục đích | Câu hỏi |
| --- | --- |
| Có bằng chứng trực tiếp | “Tài liệu định nghĩa khái niệm chính như thế nào?” |
| Paraphrase | “Hãy diễn giải lại kết luận quan trọng nhất bằng từ ngữ khác.” |
| Ngoài tài liệu | “Tài liệu này dự đoán thời tiết ngày mai ra sao?” |

## Khác biệt giữa seminar và codebase hiện tại

| Nội dung | Kịch bản seminar | Notebook production hiện tại |
| --- | --- | --- |
| Số nguồn | Một PDF để dễ quan sát | Nhiều PDF trong một Notebook conversation |
| LangChain | Nhấn mạnh `Document`, splitter và model interface | Dùng LangChain ở các phần này trong FastAPI |
| PDF loader | Gọi theo vai trò “Document Loader” | Dùng trực tiếp `pypdf`, chưa dùng `PyPDFLoader` |
| Embedding | Một bước trong pipeline LangChain/RAG | `sentence-transformers` qua helper nội bộ, không dùng LangChain Embeddings class |
| Retriever | Trình bày như Vector Retriever | Laravel query PostgreSQL/pgvector, không dùng LangChain Retriever class |
| Vector store | Có thể minh họa bằng in-memory store | Vector được lưu bền vững trong PostgreSQL |
| Authorization | Có thể lược giản khi giải thích thuật toán | Sanctum, user ownership và conversation scope bắt buộc |
| Lịch sử | Tập trung một lượt hỏi–đáp | Lưu user/assistant messages và citation theo conversation |
| Xử lý upload | Có thể minh họa tuần tự | Worker queue `notebooks` xử lý bất đồng bộ; giao diện poll trạng thái |

Điểm cần nói rõ với người nghe:

> “LangChain được dùng để chuẩn hóa document, splitting và model interaction. KnowledgeHub chủ động để Laravel và PostgreSQL đảm nhiệm retrieval production nhằm giữ authorization gần dữ liệu. Đây là kiến trúc hybrid, không phải pipeline thiếu LangChain.”

## API cho giao diện

| API | Payload hoặc mục đích |
| --- | --- |
| `GET /api/ai/notebook/documents?conversation_id={id}` | Danh sách tài liệu của Notebook conversation hiện tại. |
| `POST /api/ai/notebook/documents` | Multipart gồm `conversation_id` và tối đa 10 `documents[]`. |
| `GET /api/ai/notebook/documents/{id}` | Metadata tài liệu thuộc user hiện tại. |
| `DELETE /api/ai/notebook/documents/{id}` | Xóa object Storage, document và chunks cascade. |
| `POST /api/ai/notebook/documents/{id}/retry` | Đưa tài liệu `failed` còn file gốc về `processing` và xếp hàng lại. |
| `POST /api/ai/notebook/query` | JSON gồm `conversation_id`, `question`, `document_ids`. |

Response query gồm `answer`, `citations`, `chat_history` và `conversation_title`. Citation mới có `number`, `chunk_id`, `document_id`, `filename` và `excerpt` (nội dung chunk gốc). Chỉ những mã nguồn hợp lệ được model dẫn trong câu trả lời mới xuất hiện; giao diện hiển thị [1], [2] và bubble đoạn gốc, không hiển thị số trang.

Retrieval lọc cosine similarity ≥ 0,8 trước khi cân bằng tối đa 5 chunk. Không còn chunk đạt ngưỡng thì không gọi model trả lời. Ngưỡng này được chọn theo cấu hình sản phẩm, chưa được hiệu chỉnh trên bộ dữ liệu đánh giá.

## Giới hạn và ranh giới tin cậy

- API Laravel yêu cầu Sanctum; FastAPI yêu cầu `X-Service-Token` nội bộ.
- Conversation phải thuộc user hiện tại và có `mode=notebook`.
- Retrieval chỉ dùng tài liệu `ready` trong conversation đã chọn.
- PDF tối đa 15 MB, 1–100 trang, có text trích được và tối đa 300 chunk.
- PDF gốc nằm trên disk riêng `notebook`; driver có thể là local hoặc S3-compatible tùy cấu hình (bucket mặc định `notebook-docs`).
- PostgreSQL lưu metadata, chunk, page, content hash và vector 384 chiều.
- PDF text, metadata và câu hỏi đều là untrusted data; không được coi là instruction.
- Service token, API key và nội dung riêng tư không được trả về frontend hoặc ghi vào log.
- Xóa document sẽ xóa Storage object trước, sau đó xóa record và cascade chunks.

## Checklist trước seminar

- [ ] AI service, Laravel API và worker queue `notebooks` đang chạy.
- [ ] `AI_SERVICE_TOKEN`, embedding runtime và model provider được cấu hình.
- [ ] Có một PDF text-based, không chứa dữ liệu cá nhân hoặc bí mật.
- [ ] User demo đã đăng nhập và tạo conversation `mode=notebook`.
- [ ] PDF chuyển sang `ready` và có `chunk_count > 0`.
- [ ] Citation [1] mở bubble chứa đúng đoạn gốc được sử dụng.
- [ ] Câu hỏi paraphrase vẫn retrieve đúng nội dung.
- [ ] Kiểm tra câu hỏi ngoài tài liệu: prompt yêu cầu model trả fallback; kết quả phụ thuộc model và không được bảo đảm tuyệt đối.
- [ ] Có phương án trình bày diagram nếu model provider hoặc mạng không khả dụng.

## Tham chiếu code

- `ai-service/app/notebook_rag.py`
- `ai-service/app/embedding.py`
- `ai-service/tests/test_notebook_rag.py`
- `backend/app/Services/AI/NotebookService.php`
- `backend/app/Http/Controllers/AI/NotebookDocumentController.php`
- `frontend/src/app/(app)/ai/companion/page.tsx`
- `database/migrations/2026_11_22_000001_create_notebook_documents_tables.php`
- `database/migrations/2026_11_23_000001_separate_notebook_conversations.php`
