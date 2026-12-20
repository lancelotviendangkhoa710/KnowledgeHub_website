"""Security and validation tests for internal agent workflows; no external calls."""

import os
import logging
import unittest
from unittest.mock import AsyncMock, patch

from fastapi.testclient import TestClient

from app.agent_workflows import (
    AdminCandidate, _admin_validate,
)
from app.main import app


class AgentEndpointsTest(unittest.TestCase):
    def setUp(self):
        self.client = TestClient(app)
        self.env = patch.dict(os.environ, {
            "AI_SERVICE_TOKEN": "test-service-token", "AI_AGENTS_ENABLED": "true",
            "DEEPSEEK_API_KEY": "test-provider-key", "YOUTUBE_API_KEY": "test-youtube-key",
        })
        self.env.start()

    def tearDown(self):
        self.env.stop()
        self.client.close()

    def test_service_token_and_flag_gate_each_agent_route(self):
        inputs = {
            "/v1/agents/admin/plan": {"instruction": "ban this user"},
            "/v1/agents/course/discover": {"topic": "Python", "goal": "Build apps", "level": "beginner", "language": "vi"},
            "/v1/agents/course/page": {"playlist_id": "PLabcdefghijk"},
            "/v1/agents/course/summarize-batch": {"topic": "Python", "goal": "Build apps", "level": "beginner",
                                                   "language": "vi", "videos": [{"video_id": "abcdefghijk", "title": "Basics"}]},
            "/v1/agents/course/reduce": {"language": "vi", "summaries": ["First topic", "Second topic"]},
            "/v1/agents/course/finalize": {"topic": "Python", "goal": "Build apps", "level": "beginner",
                                            "language": "vi", "playlist_title": "Python", "summaries": ["First topic"]},
        }
        for route, data in inputs.items():
            with self.subTest(route=route):
                self.assertEqual(self.client.post(route, json=data).status_code, 401)
                with patch.dict(os.environ, {"AI_AGENTS_ENABLED": "false"}):
                    response = self.client.post(route, json=data,
                                                headers={"X-Service-Token": "test-service-token"})
                    self.assertEqual(response.status_code, 503)
                    self.assertEqual(response.json()["detail"]["code"], "agent_disabled")

    def test_request_id_is_correlated_and_invalid_header_is_replaced(self):
        known_id = "123e4567-e89b-42d3-a456-426614174000"
        result = {"result": {"action": "change_user_status", "value": "inactive",
                             "summary": "Change user status to inactive"}}
        with patch("app.agent_workflows.admin_graph.ainvoke", new_callable=AsyncMock, return_value=result):
            with self.assertLogs("knowledgehub.ai.agents", level="INFO") as captured:
                response = self.client.post("/v1/agents/admin/plan", json={"instruction": "Deactivate user"},
                                            headers={"X-Service-Token": "test-service-token", "X-Request-ID": known_id})
            self.assertEqual(response.status_code, 200)
            self.assertTrue(any(f"request_id={known_id}" in line for line in captured.output))
            with self.assertLogs("knowledgehub.ai.agents", level="INFO") as captured:
                response = self.client.post("/v1/agents/admin/plan", json={"instruction": "Deactivate user"},
                                            headers={"X-Service-Token": "test-service-token", "X-Request-ID": "invalid-id"})
            self.assertEqual(response.status_code, 200)
            self.assertFalse(any("request_id=invalid-id" in line for line in captured.output))

    def test_admin_action_value_pair_must_match(self):
        with self.assertRaises(ValueError):
            _admin_validate({"instruction": "change status", "candidate":
                             AdminCandidate(action="change_user_status", value="admin").model_dump()})

    def test_admin_rejects_invented_tool_name(self):
        with self.assertRaises(ValueError):
            AdminCandidate.model_validate({"action": "execute_sql", "value": "admin"})

    def test_agent_endpoints_do_not_have_user_credentials(self):
        from app.agent_workflows import router
        routes = {route.path for route in router.routes}
        self.assertEqual(routes, {"/v1/agents/admin/plan"})
        self.assertEqual(self.client.post("/v1/agents/course", json={"topic": "Python"}).status_code, 404)

    def test_httpx_info_does_not_log_youtube_api_key_in_url(self):
        self.assertGreaterEqual(logging.getLogger("httpx").level, logging.WARNING)


if __name__ == "__main__":
    unittest.main()
