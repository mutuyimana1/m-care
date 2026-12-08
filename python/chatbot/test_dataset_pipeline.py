import asyncio
import csv
import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import AsyncMock, patch

import dataset_downloader
import dataset_loader
import dataset_registry
import dataset_validator
from dataset_preprocessor import detect_language, preprocess_dataset
from dataset_validator import validate_dataset

try:
    import rag_service
except ImportError as rag_import_error:
    rag_service = None
    RAG_IMPORT_ERROR = str(rag_import_error)
else:
    RAG_IMPORT_ERROR = ""


class DatasetPipelineTests(unittest.TestCase):
    def setUp(self) -> None:
        self.temporary_directory = tempfile.TemporaryDirectory()
        self.root = Path(self.temporary_directory.name)
        self.original_loader_directory = dataset_loader.DATASETS_DIR
        dataset_loader.DATASETS_DIR = self.root
        self.entries = [
            {
                "id": "test_parallel",
                "name": "Test parallel fixture",
                "source": "manual",
                "language": "en+rw",
                "pipeline": "parallel",
                "format": "tsv",
                "license": "test",
                "license_url": "",
                "attribution": "Synthetic test fixture",
                "header": False,
                "columns": ["text_rw", "text_en"],
                "rw_col": "text_rw",
                "en_col": "text_en",
                "text_columns": ["text_rw", "text_en"],
            },
            {
                "id": "test_english",
                "name": "Test English fixture",
                "source": "manual",
                "language": "en",
                "pipeline": "english",
                "format": "jsonl",
                "license": "test",
                "license_url": "",
                "attribution": "Synthetic test fixture",
                "text_columns": ["text"],
            },
        ]
        dataset_registry.REGISTRY.extend(self.entries)
        (self.root / "test_parallel").mkdir()
        (self.root / "test_english").mkdir()

    def tearDown(self) -> None:
        for entry in self.entries:
            dataset_registry.REGISTRY.remove(entry)
        dataset_loader.DATASETS_DIR = self.original_loader_directory
        self.temporary_directory.cleanup()

    def test_supported_text_formats(self) -> None:
        root = self.root / "formats"
        root.mkdir()
        csv_path = root / "records.csv"
        csv_path.write_text("text,label\nA complete sentence,ok\n", encoding="utf-8")
        self.assertEqual(list(dataset_loader._iter_csv(csv_path))[0]["text"], "A complete sentence")

        tsv_path = root / "records.tsv"
        tsv_path.write_text("rw\tEnglish sentence here\n", encoding="utf-8")
        self.assertEqual(
            list(dataset_loader._iter_csv(tsv_path, delimiter="\t", has_header=False, columns=["rw", "en"]))[0]["en"],
            "English sentence here",
        )

        json_path = root / "records.json"
        json_path.write_text(json.dumps({"records": [{"text": "A JSON sentence."}]}), encoding="utf-8")
        self.assertEqual(list(dataset_loader._iter_json(json_path))[0]["text"], "A JSON sentence.")

        jsonl_path = root / "records.jsonl"
        jsonl_path.write_text('{"text":"A JSONL sentence."}\n', encoding="utf-8")
        self.assertEqual(list(dataset_loader._iter_jsonl(jsonl_path))[0]["text"], "A JSONL sentence.")

    def test_parallel_alignment_duplicate_and_corruption_validation(self) -> None:
        fixture = self.root / "test_parallel" / "records.tsv"
        rows = [
            ["Ndumva umutwe urababaza cyane", "I am pregnant and have severe pain."],
            ["Ndumva umutwe urababaza cyane", "I am pregnant and have severe pain."],
            ["", ""],
            ["Ndumva umutwe urababaza cyane", ""],
            ["Ndumva umutwe\ufffd urababaza cyane", "I am pregnant and have severe pain."],
            ["Ndumva umutwe and cyane", "I am pregnant and have severe pain."],
            ["Ndumva umutwe\x00 cyane", "I am pregnant and have severe pain."],
            ["Ndumva umutwe " + ("cyane " * 8_400), "I am pregnant and have severe pain."],
        ]
        with fixture.open("w", encoding="utf-8", newline="") as handle:
            csv.writer(handle, delimiter="\t").writerows(rows)

        report = validate_dataset("test_parallel")
        self.assertEqual(report.total_checked, 8)
        self.assertEqual(report.passed, 1)
        self.assertEqual(report.failed, 7)
        self.assertEqual(report.duplicates, 1)
        self.assertEqual(report.empty_records, 1)
        self.assertEqual(report.corrupted_records, 2)
        self.assertEqual(report.summary()["issue_types"]["unaligned_pair"], 1)
        self.assertEqual(report.summary()["issue_types"]["language_mismatch"], 1)
        self.assertEqual(report.summary()["issue_types"]["binary_content"], 1)
        self.assertEqual(report.summary()["issue_types"]["too_long"], 1)
        self.assertEqual(len(list(preprocess_dataset("test_parallel"))), 1)

    def test_language_detection_and_jsonl_dataset_loading(self) -> None:
        english = "I have a pregnancy care plan with my health worker"
        kinyarwanda = "Ndumva umutwe undya cyane kandi ndafite ububabare"
        self.assertEqual(detect_language(english), "en")
        self.assertEqual(detect_language(kinyarwanda), "rw")

        fixture = self.root / "test_english" / "records.jsonl"
        fixture.write_text(json.dumps({"text": english}) + "\n", encoding="utf-8")
        self.assertEqual(next(dataset_loader.iter_dataset("test_english"))["text"], english)

    def test_invalid_jsonl_is_reported(self) -> None:
        path = self.root / "test_english" / "broken.jsonl"
        path.write_text('{"text":"valid"}\n{broken}\n', encoding="utf-8")
        with self.assertRaisesRegex(ValueError, "line 2"):
            list(dataset_loader._iter_jsonl(path))

    def test_downloader_uses_authorization_token(self) -> None:
        token = "unit" + "_test"
        self.assertEqual(
            dataset_downloader._request_headers(token)["Authorization"],
            f"Bearer {token}",
        )

    @unittest.skipIf(rag_service is None, f"RAG runtime dependencies unavailable: {RAG_IMPORT_ERROR}")
    def test_rag_retrieves_only_approved_same_language_knowledge(self) -> None:
        documents = [
            {
                "title": "Antenatal care",
                "source": "WHO",
                "body": "Antenatal care contacts support maternal health.",
                "language": "en",
                "review_status": "approved",
            },
            {
                "title": "Unreviewed copy",
                "source": "unknown",
                "body": "Antenatal care contacts support maternal health.",
                "language": "en",
                "review_status": "pending",
            },
            {
                "title": "Isuzuma ryo kwa muganga",
                "source": "Rwanda",
                "body": "Isuzuma ryo kwa muganga rifasha umubyeyi.",
                "language": "rw",
                "review_status": "approved",
            },
        ]
        with patch.object(rag_service, "_get_chroma", return_value=None), patch.object(
            rag_service, "_semantic_scores", return_value=None
        ):
            results = rag_service.retrieve("antenatal care contacts", "en", approved_knowledge=documents)

        self.assertEqual(len(results), 1)
        self.assertEqual(results[0]["title"], "Antenatal care")

    @unittest.skipIf(rag_service is None, f"RAG runtime dependencies unavailable: {RAG_IMPORT_ERROR}")
    def test_chat_generates_freeform_reply_without_approved_context(self) -> None:
        with patch.object(rag_service, "retrieve", return_value=[]), patch.object(
            rag_service,
            "_llm_generate",
            new_callable=AsyncMock,
            side_effect=["A generated English greeting.", "Igisubizo cyakozwe na AI."],
        ) as generate:
            english = asyncio.run(
                rag_service.chat(
                    rag_service.ChatRequest(question="Hello, can you help me?", language_hint="en")
                )
            )
            kinyarwanda = asyncio.run(
                rag_service.chat(
                    rag_service.ChatRequest(
                        question="Muraho, mwamfasha?", language_hint="rw"
                    )
                )
            )

        self.assertEqual(english.language, "en")
        self.assertEqual(english.reply, "A generated English greeting.")
        self.assertEqual(kinyarwanda.language, "rw")
        self.assertEqual(kinyarwanda.reply, "Igisubizo cyakozwe na AI.")
        self.assertTrue(english.llm_used)
        self.assertTrue(kinyarwanda.llm_used)
        self.assertEqual(english.retrieved_count, 0)
        self.assertEqual(kinyarwanda.retrieved_count, 0)
        self.assertEqual(generate.await_count, 2)

    @unittest.skipIf(rag_service is None, f"RAG runtime dependencies unavailable: {RAG_IMPORT_ERROR}")
    def test_chat_reports_unavailable_generation_instead_of_canned_answer(self) -> None:
        with patch.object(rag_service, "retrieve", return_value=[]), patch.object(
            rag_service, "_llm_generate", new_callable=AsyncMock, return_value=None
        ):
            with self.assertRaises(rag_service.HTTPException) as raised:
                asyncio.run(
                    rag_service.chat(
                        rag_service.ChatRequest(question="Hello", language_hint="en")
                    )
                )

        self.assertEqual(raised.exception.status_code, 503)


if __name__ == "__main__":
    unittest.main()
