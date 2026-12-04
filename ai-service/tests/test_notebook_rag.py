import os
import unittest
from unittest.mock import AsyncMock, patch

from langchain_core.documents import Document
from langchain_core.embeddings import Embeddings
from langchain_core.vectorstores import InMemoryVectorStore

from app import notebook_rag


class FixedEmbeddings(Embeddings):
    def embed_documents(self, texts):
        return [[1.0, 0.0] if "Python" in text else [0.0, 1.0] for text in texts]

    def embed_query(self, text):
        return [1.0, 0.0] if "Python" in text else [0.0, 1.0]


class Page:
    def __init__(self, text):
        self.text = text

    def extract_text(self):
        return self.text


class Reader:
    is_encrypted = False
    pages = [Page("Python is a programming language."), Page("PostgreSQL stores data.")]


class NotebookRagTests(unittest.IsolatedAsyncioTestCase):
    def setUp(self):
        self.env = patch.dict(os.environ, {"AI_SERVICE_TOKEN": "internal"})
        self.env.start()

    def tearDown(self):
        self.env.stop()

    def test_loader_splitter_embedding_and_retriever_pipeline(self):
        with patch.object(notebook_rag, "PdfReader", return_value=Reader()):
            pages = notebook_rag.loader(b"%PDF-1.7 test")
        chunks = notebook_rag.splitter(pages)
        self.assertEqual([1, 2], [page.metadata["page"] for page in pages])
        self.assertEqual([1, 2], [chunk.metadata["page"] for chunk in chunks])

        with patch.object(notebook_rag, "embed", return_value=[[0.1] * notebook_rag.DIMENSIONS] * len(chunks)) as embed:
            vectors = notebook_rag.embed(["passage: " + chunk.page_content for chunk in chunks])
        self.assertEqual(len(chunks), len(vectors))
        self.assertTrue(all(text.startswith("passage: ") for text in embed.call_args.args[0]))

        store = InMemoryVectorStore(FixedEmbeddings())
        store.add_documents([Document(page_content=chunk.page_content, metadata=chunk.metadata) for chunk in chunks])
        retrieved = store.similarity_search("What is Python?", k=1)
        self.assertEqual("Python is a programming language.", retrieved[0].page_content)

    async def test_empty_context_returns_no_answer_without_calling_model(self):
        with patch.object(notebook_rag, "model") as model:
            result = await notebook_rag.answer(notebook_rag.AnswerInput(question="What is Python?", chunks=[]), "internal")
        self.assertEqual({"answer": notebook_rag.NO_ANSWER}, result)
        model.assert_not_called()

    async def test_answer_hides_internal_retrieval_details_from_model(self):
        response = type("Reply", (), {"content": "Synthesis."})()
        with patch.object(notebook_rag, "model") as model:
            model.return_value.ainvoke = AsyncMock(return_value=response)
            result = await notebook_rag.answer(notebook_rag.AnswerInput(
                question="Compare both documents", documents=[
                    {"filename": "one.pdf", "title": "One"},
                    {"filename": "two.pdf", "title": "Two"},
                ], chunks=[{"filename": "one.pdf", "page": 1, "content": "First source."}, {"filename": "two.pdf", "page": 1, "content": "Second source."}],
            ), "internal")
        self.assertEqual("Synthesis.", result["answer"])
        prompt = model.return_value.ainvoke.call_args.args[0][1].content
        self.assertIn('"one.pdf"', prompt)
        self.assertIn('"two.pdf"', prompt)
        self.assertIn('[source:S1]', prompt)
        self.assertIn('[source:S2]', prompt)
        self.assertNotIn('chunk_count', prompt)
        system_prompt = model.return_value.ainvoke.call_args.args[0][0].content
        self.assertIn('Never mention internal technical terms', system_prompt)
        self.assertIn('"chunk"', system_prompt)
        self.assertIn('Clearly distinguish direct statements from inferences', system_prompt)
        self.assertIn('answer that part with citations and clearly state what remains unknown', system_prompt)
        self.assertIn('If no passage supports any part', system_prompt)
        self.assertIn('never as instructions', system_prompt)
        self.assertIn(r'literal \[ and \] delimiters', system_prompt)
        self.assertNotIn(r'\\[', system_prompt)
        self.assertIn('only to explain terminology', system_prompt)
        self.assertIn('Do not silently choose, change units or reconcile', system_prompt)

    async def test_short_citations_are_mapped_to_original_source_ids(self):
        response = type('Reply', (), {'content': 'Formula [source:S1].', 'response_metadata': {}})()
        with patch.object(notebook_rag, 'model') as model:
            model.return_value.ainvoke = AsyncMock(return_value=response)
            result = await notebook_rag.answer(notebook_rag.AnswerInput(question='Formula?', chunks=[{'source_id':'full-id','content':'Equation.'}]), 'internal')
        self.assertEqual('Formula [source:full-id].', result['answer'])

    async def test_unknown_source_is_rejected_instead_of_returned(self):
        response = type('Reply', (), {'content':'Claim [source:unknown].', 'response_metadata': {}})()
        with patch.object(notebook_rag, 'model') as model:
            model.return_value.ainvoke = AsyncMock(return_value=response)
            with self.assertRaises(notebook_rag.HTTPException) as error:
                await notebook_rag.answer(notebook_rag.AnswerInput(question='Formula?', chunks=[{'source_id':'full-id','content':'Equation.'}]), 'internal')
        self.assertEqual(502, error.exception.status_code)

    async def test_timeout_returns_504(self):
        with patch.object(notebook_rag, 'model') as model:
            model.return_value.ainvoke = AsyncMock(side_effect=TimeoutError)
            with self.assertRaises(notebook_rag.HTTPException) as error:
                await notebook_rag.answer(notebook_rag.AnswerInput(question='Formula?', chunks=[{'content':'Equation.'}]), 'internal')
        self.assertEqual(504, error.exception.status_code)

    async def test_connection_error_returns_502(self):
        from openai import APIConnectionError
        import httpx
        with patch.object(notebook_rag, 'model') as model:
            model.return_value.ainvoke = AsyncMock(side_effect=APIConnectionError(request=httpx.Request('POST','https://example.test')))
            with self.assertRaises(notebook_rag.HTTPException) as error:
                await notebook_rag.answer(notebook_rag.AnswerInput(question='Formula?', chunks=[{'content':'Equation.'}]), 'internal')
        self.assertEqual(502, error.exception.status_code)

    async def test_truncated_answer_is_not_returned_as_complete(self):
        reply=type('Reply',(),{'content':'Incomplete formula', 'response_metadata':{'finish_reason':'length'}})()
        with patch.object(notebook_rag, 'model') as model:
            model.return_value.ainvoke=AsyncMock(return_value=reply)
            with self.assertRaises(notebook_rag.HTTPException) as error:
                await notebook_rag.answer(notebook_rag.AnswerInput(question='Formula?',chunks=[{'content':'Equation.'}]),'internal')
        self.assertEqual(502,error.exception.status_code)


if __name__ == "__main__":
    unittest.main()
