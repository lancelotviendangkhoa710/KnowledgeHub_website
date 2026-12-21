import hashlib
import json
from pathlib import Path

root = Path(__file__).resolve().parent
retrieval = json.loads((root / 'squad-results.json').read_text(encoding='utf8'))['results']
outputs = json.loads((root / 'squad-citation-outputs.json').read_text(encoding='utf8'))
review = json.loads((root / 'citation-review.json').read_text(encoding='utf8'))['labels']
labels = {row['id']: row['main_answer_supported'] for row in review}
review_by_id = {row['id']: row for row in review}
assert len(labels) == len(review) == len(outputs)
assert {row['id'] for row in outputs} == set(labels)
assert {row['id'] for row in retrieval} == set(labels)
for mode in ('vector', 'hybrid'):
    top1 = sum(row[mode]['ids'][0] in row['gold_chunk_ids'] for row in retrieval)
    top5 = sum(row[mode]['hit5'] for row in retrieval)
    print(f'{mode}: hit@1={top1}/{len(retrieval)}, hit@5={top5}/{len(retrieval)}')
assert all('answer' in row and row['cited_chunk_ids'] for row in outputs)
retrieval_by_id = {row['id']: row for row in retrieval}
for row in outputs:
    annotation = review_by_id[row['id']]
    assert hashlib.sha256(row['answer'].encode()).hexdigest() == annotation['answer_sha256'], 'Answer changed; review it again'
    assert row['cited_chunk_ids'] == annotation['cited_chunk_ids'], 'Citation changed; review it again'
    assert set(row['cited_chunk_ids']) <= set(retrieval_by_id[row['id']]['hybrid']['ids']), 'Citation is outside retrieved context'
print(f"citation: {sum(labels.values())}/{len(labels)} main answers supported (single-reviewer labels)")
print(f"gold answer in cited passage: {sum(row['gold_in_cited_chunk'] for row in outputs)}/{len(outputs)}")
