"""Private 384-dimensional embedding model shared by notebook requests."""

from functools import lru_cache

from fastapi import APIRouter, Header, HTTPException
from pydantic import BaseModel, Field

import hmac
import os

MODEL = "intfloat/multilingual-e5-small"
REVISION = "fd1525a9fd15316a2d503bf26ab031a61d056e98"
DIMENSIONS = 384

router = APIRouter(prefix="/v1/embedding", tags=["embedding"])


@lru_cache(maxsize=1)
def _model():
    from sentence_transformers import SentenceTransformer

    return SentenceTransformer(MODEL, revision=REVISION)


def embed(texts: list[str]) -> list[list[float]]:
    vectors = _model().encode(texts, normalize_embeddings=True, convert_to_numpy=True)
    values = [[float(value) for value in vector] for vector in vectors]
    if any(len(vector) != DIMENSIONS for vector in values):
        raise HTTPException(502, {"code": "invalid_embedding"})
    return values


class QueryInput(BaseModel):
    query: str = Field(min_length=3, max_length=500)
    expand: bool = False
    titles: list[str] = Field(default_factory=list, max_length=50)


@router.post("/query")
async def query(data: QueryInput, x_service_token: str | None = Header(default=None)):
    expected = os.getenv("AI_SERVICE_TOKEN", "")
    if not expected or not x_service_token or not hmac.compare_digest(x_service_token, expected):
        raise HTTPException(401, {"code": "unauthorized"})
    from asyncio import to_thread

    queries = [{'text': data.query, 'terms': []}]
    if data.expand:
        from .notebook_search import search_queries
        queries = await search_queries(data.query, [t[:255] for t in data.titles])
    vectors = await to_thread(embed, ["query: " + q['text'] for q in queries])
    return {"model": MODEL, "revision": REVISION, "embedding": vectors[0],
            "queries": [q | {'embedding': v} for q, v in zip(queries, vectors)]}
