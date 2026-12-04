import unittest
from unittest.mock import AsyncMock, patch
from app.notebook_search import search_queries

class NotebookSearchTests(unittest.IsolatedAsyncioTestCase):
    async def test_decomposes_queries_and_preserves_equation_number(self):
        reply=type('Reply',(),{'content':'{"queries":[{"text":"Equation 17 reconstruction","terms":["reconstruction"]},{"text":"Published online date","terms":["Published online"]}]}'})()
        with patch('app.notebook_rag.model') as model:
            model.return_value.bind.return_value.ainvoke=AsyncMock(return_value=reply)
            result=await search_queries('Ngày xuất bản và Eq. (17)?',['Paper'])
        self.assertEqual(3,len(result))
        self.assertIn('(17)',result[0]['terms'])

    async def test_malformed_plan_falls_back_to_original_question(self):
        reply=type('Reply',(),{'content':'not json'})()
        with patch('app.notebook_rag.model') as model:
            model.return_value.bind.return_value.ainvoke=AsyncMock(return_value=reply)
            result=await search_queries('Eq. (17)?')
        self.assertEqual('Eq. (17)?',result[0]['text'])

    async def test_timeout_falls_back_without_failing_embedding(self):
        with patch('app.notebook_rag.model') as model:
            model.return_value.bind.return_value.ainvoke=AsyncMock(side_effect=TimeoutError)
            result=await search_queries('Question?')
        self.assertEqual('Question?',result[0]['text'])
