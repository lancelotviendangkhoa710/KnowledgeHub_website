# Notebook retrieval and citation evaluation

At commit `288ac6024760928fa117c22fcfb62768ce6e3c64`, this experiment ran the repository's PDF loader, splitter, E5 embeddings, Laravel `NotebookRetriever`, and `notebook_rag.answer`. The source is the [SQuAD v1.1 development dataset](https://rajpurkar.github.io/SQuAD-explorer/): crowd-authored questions and answer spans on Wikipedia articles, distributed under [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/). Attribution: Pranav Rajpurkar, Jian Zhang, Konstantin Lopyrev and Percy Liang, *SQuAD: 100,000+ Questions for Machine Comprehension* (2016); source paragraphs are derived from Wikipedia articles named in `squad-questions.json`. The extracted passages and questions in these results are adapted from SQuAD and retain its CC BY-SA 4.0 terms.

## Method and results

The first qualifying ASCII paragraph and first qualifying question from each of 40 articles were selected in dataset order, with 60 more qualifying paragraphs as distractors. They were rendered as a 100-page PDF and split into 121 chunks. A gold chunk must be on the original answer page and contain the annotated answer string after case and whitespace normalization. This is an incomplete automatic relevance label: other useful passages may not match the answer string.

| Measurement | Vector only | Hybrid |
| --- | ---: | ---: |
| Answer-bearing chunk at rank 1 | 39/40 | 39/40 |
| Answer-bearing chunk in first 5 | 40/40 | 40/40 |

Both rankings use the actual Laravel retriever and PostgreSQL 16/pgvector, including its neighbor expansion. Hybrid uses the existing fallback of the first five regex tokens as keyword terms; LLM query expansion was not tested. These results do not establish a hybrid improvement.

The AI service's `answer` function was called with the hybrid-selected passages and DeepSeek `deepseek-flash`: 40/40 responses returned a valid cited passage. One assistant reviewer checked each response and marked 40/40 main answers as supported by their cited passage; this is not independent adjudication. Each cited passage also contained the original answer string. Each result had one citation; one English question received a Vietnamese answer. Language adherence was not part of the score. No multi-hop, multi-citation, adversarial or unanswerable cases were included. This small sample is not a production accuracy estimate; it is not a full browser or end-to-end evaluation.

`squad-results.json` records rankings and gold IDs; `squad-citation-outputs.json` contains model answers and cited text; `citation-review.json` contains the single-reviewer labels tied to response hashes. `py score.py` verifies that labels still match the reviewed outputs and reports the results. Model answers may vary, and a new run must be reviewed and labeled again.

## Reproduction

Use a disposable directory as `/bench`, not this committed result directory, so runs do not overwrite evidence. Requires Docker, the repo's PHP image with Laravel vendor dependencies, its AI service image, a cached pinned `intfloat/multilingual-e5-small` model, and PyMuPDF to generate the PDF. The original run used CPU inference on Windows/WSL2. `squad-dev-v1.1.json` must be downloaded from `https://rajpurkar.github.io/SQuAD-explorer/dataset/dev-v1.1.json` and have SHA-256 `95aa6a52d5d6a735563366753ca50492a658031da74f301ac5238b03966972c9`.

1. Copy the four `squad_*.py`/`.php` scripts to the disposable directory; download the dataset there and verify its hash. Run `py squad_prepare.py` there. This creates `squad-corpus.pdf` and `squad-questions.json`.
2. Run `squad_embed.py` inside the AI image with this repository's `ai-service/app` mounted read-only at `/app/app`, the scratch directory at `/bench`, `PYTHONPATH=/app`, and the cached model at `HF_HOME`. Set `HF_HUB_OFFLINE=1` and `TRANSFORMERS_OFFLINE=1` to avoid changing the model revision. This writes `squad-vectors.json`.
3. Create a **new isolated disposable** PostgreSQL 16/pgvector container with database and user `bench`, password `bench`, network alias `benchmark-db`, and a tmpfs data directory. Do not use an existing application or shared DB. Run `squad_retrieval.php` in the PHP image with Laravel vendor mounted read-only at `/deps`, this repository at `/repo` read-only, and scratch at `/bench`. It creates a schema, vector extension and table and writes `squad-results.json`; the DB must be empty. Destroy only this explicitly named disposable container afterwards.
4. Optionally run `squad_citations.py` in the AI image with scratch at `/bench`, app at `/app/app`, `PYTHONPATH=/app`, a private `DEEPSEEK_API_KEY` environment variable, and `AI_SERVICE_TOKEN` set to any local test value. It sends the public questions and retrieved passages to DeepSeek and incurs API charges. Never commit credentials. This writes `squad-citation-outputs.json`.
5. Independently review the new output, make new labels including each answer's SHA-256 and citation IDs, and run `score.py` on that new output and review. Existing labels apply only to the committed outputs.

The source dataset, generated PDF and vector cache are not committed. Results and scripts contain no user documents or application database records.
