import os
import unittest
from unittest.mock import patch, AsyncMock
import httpx
from fastapi import HTTPException
from pydantic import ValidationError
from app.agent_workflows import CourseInput, _playlist_preview, _course_retrieve

class PlaylistSelectionTest(unittest.IsolatedAsyncioTestCase):
    async def test_long_playlist_pagination_and_unavailable_video(self):
        def handler(request):
            path = request.url.path
            if path.endswith('/playlists'):
                return httpx.Response(200, json={"items": [{"status": {"privacyStatus": "public"}, "snippet": {"title": "Course"}, "contentDetails": {"itemCount": 32}}]})
            if path.endswith('/playlistItems'):
                second = request.url.params.get('pageToken') == 'next'
                return httpx.Response(200, json={"items": [{"contentDetails": {"videoId": 'bbbbbbbbbbb' if second else 'aaaaaaaaaaa'}}], **({} if second else {"nextPageToken": "next"})})
            vid = request.url.params['id']
            return httpx.Response(200, json={"items": [{"id": vid, "status": {"privacyStatus": "public", "embeddable": vid == 'aaaaaaaaaaa'}, "snippet": {"title": vid}}]})
        with patch.dict(os.environ, {"YOUTUBE_API_KEY": "mock-key"}):
            async with httpx.AsyncClient(transport=httpx.MockTransport(handler)) as client:
                result = await _playlist_preview(client, 'PL_test')
        self.assertEqual(result['total_videos'], 32)
        self.assertEqual([v['available'] for v in result['videos']], [True, False])
        self.assertFalse(result['truncated'])

    async def test_selection_is_verified_and_restores_playlist_order(self):
        source = {"source_playlist_id": "PL_test", "source_playlist_title": "Course", "videos": [
            {"video_id": v, "title": v, "description": "", "available": True}
            for v in ['aaaaaaaaaaa', 'bbbbbbbbbbb', 'ccccccccccc']]}
        state = {"topic": "Python", "max_videos": 2, "playlist_id": "PL_test", "video_ids": ['ccccccccccc', 'aaaaaaaaaaa']}
        with patch('app.agent_workflows._playlist_preview', new=AsyncMock(return_value=source)):
            result = await _course_retrieve(state)
            self.assertEqual([v['video_id'] for v in result['videos']], ['aaaaaaaaaaa', 'ccccccccccc'])
            state['video_ids'] = ['aaaaaaaaaaa', 'ddddddddddd']
            with self.assertRaises(HTTPException):
                await _course_retrieve(state)
            source['videos'][0]['available'] = False
            state['video_ids'] = ['aaaaaaaaaaa', 'bbbbbbbbbbb']
            with self.assertRaises(HTTPException):
                await _course_retrieve(state)

    def test_invalid_selection_boundary(self):
        for ids in [['aaaaaaaaaaa'], ['aaaaaaaaaaa'] * 2, ['aaaaaaaaaaa', 'bad'], ['aaaaaaaaaaa', 'bbbbbbbbbbb', 'ccccccccccc']]:
            with self.assertRaises(ValidationError):
                CourseInput(topic='Python', max_videos=2, playlist_id='PL_test', video_ids=ids)
        with self.assertRaises(ValidationError):
            CourseInput(topic='Python', playlist_id='PL_test')
