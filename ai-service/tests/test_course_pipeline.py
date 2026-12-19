import os
import unittest
from unittest.mock import patch

import httpx
from pydantic import ValidationError

from app.course_pipeline import SearchCriteria, FinalizeOutput, _rank, playlist_page


class CoursePipelineTest(unittest.IsolatedAsyncioTestCase):
    async def test_playlist_page_preserves_order_and_marks_unavailable_videos(self):
        def handler(request):
            if request.url.path.endswith("/playlistItems"):
                return httpx.Response(200, json={"items": [
                    {"contentDetails": {"videoId": "bbbbbbbbbbb"}},
                    {"contentDetails": {"videoId": "aaaaaaaaaaa"}},
                    {"contentDetails": {"videoId": "ccccccccccc"}},
                ]})
            return httpx.Response(200, json={"items": [
                {"id": "aaaaaaaaaaa", "status": {"privacyStatus": "private", "embeddable": True},
                 "snippet": {"title": "Private", "liveBroadcastContent": "none"}},
                {"id": "ccccccccccc", "status": {"privacyStatus": "public", "embeddable": False},
                 "snippet": {"title": "Cannot embed", "liveBroadcastContent": "none"}},
                {"id": "bbbbbbbbbbb", "status": {"privacyStatus": "public", "embeddable": True},
                 "snippet": {"title": "First", "liveBroadcastContent": "none"}},
            ]})

        with patch.dict(os.environ, {"YOUTUBE_API_KEY": "test-key"}):
            async with httpx.AsyncClient(transport=httpx.MockTransport(handler)) as client:
                page = await playlist_page(client, "PLabcdefghijk")
        self.assertEqual([item["video_id"] for item in page["videos"]],
                         ["bbbbbbbbbbb", "aaaaaaaaaaa", "ccccccccccc"])
        self.assertEqual([item["available"] for item in page["videos"]], [True, False, False])

    async def test_playlist_pages_do_not_stop_at_five_hundred_videos(self):
        def handler(request):
            if request.url.path.endswith("/playlistItems"):
                page = int(request.url.params.get("pageToken", "1"))
                ids = [f"{value:011d}" for value in range((page - 1) * 50 + 1, page * 50 + 1)]
                return httpx.Response(200, json={
                    "items": [{"contentDetails": {"videoId": item}} for item in ids],
                    **({"nextPageToken": str(page + 1)} if page < 12 else {}),
                })
            ids = request.url.params["id"].split(",")
            return httpx.Response(200, json={"items": [{
                "id": item, "status": {"privacyStatus": "public", "embeddable": True},
                "snippet": {"title": f"Lesson {item}", "description": "Learn programming", "liveBroadcastContent": "none"},
                "contentDetails": {"duration": "PT10M"},
            } for item in ids]})

        with patch.dict(os.environ, {"YOUTUBE_API_KEY": "test-key"}):
            async with httpx.AsyncClient(transport=httpx.MockTransport(handler)) as client:
                token = None
                all_videos = []
                while True:
                    page = await playlist_page(client, "PLabcdefghijk", token)
                    all_videos.extend(page["videos"])
                    token = page["next_page_token"]
                    if not token:
                        break
        self.assertEqual(len(all_videos), 600)
        self.assertTrue(all(item["available"] for item in all_videos))
        self.assertEqual(all_videos[-1]["video_id"], "00000000600")

    def test_playlist_rank_uses_explicit_sample_signals(self):
        criteria = SearchCriteria(topic="Python programming", goal="Build Python projects", level="beginner", language="vi")
        sample = {"videos": [{"title": "Python cơ bản", "description": "Build Python projects", "available": True,
                              "language": "vi", "duration_seconds": 600, "published_at": "2026-01-01"}]}
        strong = _rank(criteria, {"title": "Python programming", "description": "beginner", "total_videos": 10}, sample)
        weak = _rank(criteria, {"title": "Cooking", "description": "Recipes", "total_videos": 10},
                     {"videos": [{**sample["videos"][0], "title": "Recipes", "description": "Food", "available": False,
                                  "language": "", "duration_seconds": 0, "published_at": "2015-01-01"}]})
        self.assertGreater(strong["score"], weak["score"])
        self.assertEqual(strong["signals"]["estimated_total_duration_seconds"], 6000)
        self.assertTrue(weak["cautions"])

    def test_finalize_rejects_quiz_with_too_few_questions(self):
        with self.assertRaises(ValidationError):
            FinalizeOutput(title="Python course", summary="A useful Python course", sufficient_evidence=True,
                           questions=[{"prompt": "What is Python?", "options": ["A", "B", "C", "D"],
                                       "correct_index": 0, "explanation": "The answer is A."}] * 4)
