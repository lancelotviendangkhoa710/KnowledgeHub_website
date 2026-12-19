import io
import json
import unittest
from unittest.mock import AsyncMock, patch

import httpx
from fastapi import HTTPException
from fastapi.testclient import TestClient
from pypdf import PdfWriter
from pypdf.generic import DecodedStreamObject, DictionaryObject, NameObject

from app import main


def sample_pdf(with_text=True, pages=1):
    """Create a real small PDF; a blank page models a scanned/no-text CV."""
    writer = PdfWriter()
    for _ in range(pages):
        page = writer.add_blank_page(width=400, height=300)
        if with_text:
            font = DictionaryObject({
                NameObject("/Type"): NameObject("/Font"),
                NameObject("/Subtype"): NameObject("/Type1"),
                NameObject("/BaseFont"): NameObject("/Helvetica"),
            })
            font_ref = writer._add_object(font)
            page[NameObject("/Resources")] = DictionaryObject({
                NameObject("/Font"): DictionaryObject({NameObject("/F1"): font_ref}),
            })
            stream = DecodedStreamObject()
            stream.set_data(b"BT /F1 12 Tf 30 250 Td (Python and SQL projects) Tj ET")
            page[NameObject("/Contents")] = writer._add_object(stream)
    result = io.BytesIO()
    writer.write(result)
    return result.getvalue()


PROFILE = {
    "goal": "Become a data engineer", "level": "beginner", "weeks": 12,
    "hours_per_week": 8, "constraints": [], "skills": ["SQL", "Python"],
}


class FormIntentTests(unittest.IsolatedAsyncioTestCase):
    def test_job_requirements_are_optional(self):
        request = main.FormIntentInput(
            career_goal="Data Engineer", current_level="Beginner", weeks=12, hours_per_week=8,
        )
        self.assertIsNone(request.target_job_requirements)

    def test_provider_target_skills_alias_is_normalized(self):
        output = main.FormIntentOutput.model_validate({
            "profile": {**{key: value for key, value in PROFILE.items() if key != "skills"},
                        "target_skills": PROFILE["skills"]},
        })
        self.assertEqual(PROFILE["skills"], output.profile.skills)

    def setUp(self):
        self.env = patch.dict("os.environ", {"AI_SERVICE_TOKEN": "internal", "DEEPSEEK_API_KEY": "provider"})
        self.env.start()

    def tearDown(self):
        self.env.stop()

    def request(self):
        return main.FormIntentInput(
            career_goal="Become a data engineer", current_level="I know basic SQL and am new to data engineering",
            target_job_requirements="Must know SQL and Python", weeks=12,
            hours_per_week=8, completed_courses=["SQL basics"],
        )

    async def test_form_sends_job_requirements(self):
        output = main.FormIntentOutput(profile=PROFILE)
        with patch.object(main, "_structured_completion", new=AsyncMock(return_value=output)) as completion:
            result = await main.roadmap_form_intent(self.request(), "internal")
        self.assertEqual(PROFILE["skills"], result["profile"]["skills"])
        self.assertIn("Must know SQL", str(completion.call_args.args[1]))
        self.assertIn("SQL basics", str(completion.call_args.args[1]))

    async def test_provider_cannot_change_user_level_or_study_time(self):
        output = main.FormIntentOutput(profile={**PROFILE, "weeks": 24})
        with patch.object(main, "_structured_completion", new=AsyncMock(return_value=output)):
            with self.assertRaises(HTTPException) as error:
                await main.roadmap_form_intent(self.request(), "internal")
        self.assertEqual(502, error.exception.status_code)

    async def test_provider_configuration_error_is_safe(self):
        with patch.dict("os.environ", {"DEEPSEEK_API_KEY": ""}):
            with self.assertRaises(HTTPException) as error:
                await main.roadmap_form_intent(self.request(), "internal")
        self.assertEqual(503, error.exception.status_code)
        self.assertEqual("provider_configuration", error.exception.detail["code"])


if __name__ == "__main__":
    unittest.main()
