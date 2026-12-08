"""Dataset quality checks and import reports for M-CARE corpora."""

from __future__ import annotations

import argparse
import hashlib
import json
import re
from dataclasses import dataclass, field
from datetime import datetime, timezone
from typing import Any

from dataset_downloader import _load_manifest, _save_manifest
from dataset_loader import count_records, iter_dataset
from dataset_preprocessor import (
    ProcessedRecord,
    _extract_texts,
    detect_language,
    preprocess_stats,
)
from dataset_registry import get_by_id

MIN_TEXT_LEN = 10
MAX_TEXT_LEN = 50_000
_BINARY_RE = re.compile(r"[\x00-\x08\x0b\x0c\x0e-\x1f]")


@dataclass
class ValidationIssue:
    record_hash: str
    issue_type: str
    detail: str


@dataclass
class ValidationReport:
    dataset_id: str
    total_checked: int = 0
    passed: int = 0
    failed: int = 0
    duplicates: int = 0
    empty_records: int = 0
    corrupted_records: int = 0
    issues: list[ValidationIssue] = field(default_factory=list)

    def add_issue(self, record_hash: str, issue_type: str, detail: str) -> None:
        self.issues.append(ValidationIssue(record_hash, issue_type, detail))
        if issue_type == "duplicate":
            self.duplicates += 1
        elif issue_type == "empty":
            self.empty_records += 1
        elif issue_type in {"binary_content", "replacement_character"}:
            self.corrupted_records += 1

    def summary(self) -> dict[str, Any]:
        return {
            "dataset_id": self.dataset_id,
            "total_checked": self.total_checked,
            "passed": self.passed,
            "failed": self.failed,
            "duplicates": self.duplicates,
            "empty_records": self.empty_records,
            "corrupted_records": self.corrupted_records,
            "issue_types": _count_issue_types(self.issues),
        }


def _count_issue_types(issues: list[ValidationIssue]) -> dict[str, int]:
    counts: dict[str, int] = {}
    for issue in issues:
        counts[issue.issue_type] = counts.get(issue.issue_type, 0) + 1
    return counts


def _raw_text(value: Any) -> str:
    if isinstance(value, dict):
        return " ".join(_raw_text(part) for part in value.values())
    if isinstance(value, (list, tuple)):
        return " ".join(_raw_text(part) for part in value)
    return value if isinstance(value, str) else ""


def _check_record(
    record: ProcessedRecord,
    raw: dict[str, Any],
    declared_language: str,
    report: ValidationReport,
) -> bool:
    valid = True
    combined = (record.text_en + " " + record.text_rw).strip()

    if len(combined) < MIN_TEXT_LEN:
        report.add_issue(record.source_hash, "too_short", f"Text length {len(combined)} < {MIN_TEXT_LEN}")
        valid = False
    if len(combined) > MAX_TEXT_LEN:
        report.add_issue(record.source_hash, "too_long", f"Text length {len(combined)} > {MAX_TEXT_LEN}")
        valid = False

    raw_combined = " ".join(_raw_text(value) for value in raw.values())
    if _BINARY_RE.search(raw_combined):
        report.add_issue(record.source_hash, "binary_content", "Record contains control characters")
        valid = False
    if "\ufffd" in raw_combined:
        report.add_issue(record.source_hash, "replacement_character", "Record contains invalid UTF-8 replacement characters")
        valid = False

    if declared_language == "en+rw":
        if not record.text_en.strip() or not record.text_rw.strip():
            report.add_issue(record.source_hash, "unaligned_pair", "Parallel record is missing one language side")
            valid = False
        else:
            for expected, text in (("en", record.text_en), ("rw", record.text_rw)):
                detected = detect_language(text)
                if detected not in {"unknown", expected}:
                    report.add_issue(
                        record.source_hash,
                        "language_mismatch",
                        f"Expected {expected} in parallel side, detected {detected}",
                    )
                    valid = False
    elif declared_language in {"en", "rw"}:
        text = record.text_en if declared_language == "en" else record.text_rw
        detected = detect_language(text)
        if detected not in {"unknown", declared_language}:
            report.add_issue(
                record.source_hash,
                "language_mismatch",
                f"Expected {declared_language}, detected {detected}",
            )
            valid = False
    return valid


def validate_dataset(dataset_id: str, max_records: int | None = None) -> ValidationReport:
    """Validate raw records, including rows that preprocessing would discard."""
    entry = get_by_id(dataset_id)
    if entry is None:
        raise ValueError(f"Unknown dataset ID: {dataset_id}")

    report = ValidationReport(dataset_id=dataset_id)
    seen: set[str] = set()
    declared_language = str(entry["language"])

    for index, raw in enumerate(iter_dataset(dataset_id)):
        if max_records is not None and index >= max_records:
            break
        report.total_checked += 1
        text_en, text_rw = _extract_texts(raw, entry)
        combined = (text_en + " " + text_rw).strip()
        digest = hashlib.sha256(combined.casefold().encode("utf-8")).hexdigest()

        if not combined:
            report.add_issue(digest, "empty", "Record contains no extractable text")
            report.failed += 1
            continue
        if digest in seen:
            report.add_issue(digest, "duplicate", "Normalized text duplicates an earlier record")
            report.failed += 1
            continue
        seen.add(digest)

        record = ProcessedRecord(
            dataset_id=dataset_id,
            pipeline=str(entry["pipeline"]),
            language=declared_language,
            text_en=text_en,
            text_rw=text_rw,
            source_hash=digest,
            raw=raw,
        )
        issues_before = len(report.issues)
        if _check_record(record, raw, declared_language, report):
            report.passed += 1
        if len(report.issues) > issues_before:
            report.failed += 1

    return report


def validate_all(dataset_ids: list[str], max_records: int | None = 5000) -> list[dict[str, Any]]:
    results: list[dict[str, Any]] = []
    for dataset_id in dataset_ids:
        try:
            results.append(validate_dataset(dataset_id, max_records=max_records).summary())
        except (OSError, ValueError, RuntimeError) as exc:
            results.append({"dataset_id": dataset_id, "error": str(exc)})
    return results


def _validate_and_record(dataset_id: str, max_records: int | None) -> dict[str, Any]:
    report = validate_dataset(dataset_id, max_records=max_records)
    manifest = _load_manifest()
    if dataset_id in manifest:
        manifest[dataset_id]["validation_summary"] = report.summary()
        manifest[dataset_id]["processed_record_count"] = preprocess_stats(dataset_id)["processed_records"]
        manifest[dataset_id]["record_count"] = count_records(dataset_id)
        manifest[dataset_id]["validated_at"] = datetime.now(timezone.utc).isoformat()
        _save_manifest(manifest)
    return report.summary()


def _cli() -> None:
    from dataset_registry import get_all_ids

    parser = argparse.ArgumentParser(description="Validate downloaded M-CARE datasets")
    parser.add_argument("--id", action="append", dest="dataset_ids", help="Dataset ID (repeatable)")
    parser.add_argument("--max-records", type=int, default=None, help="Limit validation to the first N records")
    args = parser.parse_args()
    if args.max_records is not None and args.max_records < 1:
        parser.error("--max-records must be positive")
    manifest = _load_manifest()
    dataset_ids = args.dataset_ids or [
        dataset_id for dataset_id in get_all_ids()
        if manifest.get(dataset_id, {}).get("download_status") in {"completed", "manual"}
    ]
    results = [_validate_and_record(dataset_id, args.max_records) for dataset_id in dataset_ids]
    print(json.dumps(results, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    _cli()
