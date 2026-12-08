"""Download only registered datasets with verified licensing and access."""

from __future__ import annotations

import argparse
import csv
import hashlib
import json
import logging
import os
import shutil
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from typing import Any

BASE_DIR = Path(__file__).parent
DATASETS_DIR = Path(os.environ.get("MCARE_DATASETS_DIR", BASE_DIR / "datasets")).resolve()
MANIFEST_PATH = DATASETS_DIR / "manifest.json"
DATASETS_DIR.mkdir(parents=True, exist_ok=True)

logging.basicConfig(level=logging.INFO, format="%(asctime)s [%(levelname)s] %(message)s")
log = logging.getLogger(__name__)


def _load_manifest() -> dict[str, Any]:
    if not MANIFEST_PATH.exists():
        return {}
    try:
        manifest = json.loads(MANIFEST_PATH.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as exc:
        raise RuntimeError(f"Dataset manifest is unreadable: {MANIFEST_PATH}: {exc}") from exc
    if not isinstance(manifest, dict):
        raise RuntimeError(f"Dataset manifest must contain a JSON object: {MANIFEST_PATH}")
    return manifest


def _save_manifest(manifest: dict[str, Any]) -> None:
    fd, temporary_name = tempfile.mkstemp(prefix=".manifest-", suffix=".json", dir=DATASETS_DIR)
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as handle:
            json.dump(manifest, handle, indent=2, ensure_ascii=False)
            handle.flush()
            os.fsync(handle.fileno())
        os.replace(temporary_name, MANIFEST_PATH)
    finally:
        if os.path.exists(temporary_name):
            os.unlink(temporary_name)


def _api_dataset_info(entry: dict[str, Any], token: str | None) -> dict[str, Any]:
    repo = str(entry["hf_path"])
    url = f"https://huggingface.co/api/datasets/{urllib.parse.quote(repo, safe='/')}/revision/main"
    headers = {"User-Agent": "M-CARE-Dataset-Manager/1.0"}
    if token:
        headers["Authorization"] = "Bearer " + token
    request = urllib.request.Request(url, headers=headers)
    try:
        with urllib.request.urlopen(request, timeout=30) as response:
            info = json.load(response)
    except urllib.error.HTTPError as exc:
        if exc.code in (401, 403):
            raise PermissionError(f"Hugging Face access denied for {repo} (HTTP {exc.code})") from exc
        raise RuntimeError(f"Hugging Face metadata request failed for {repo} (HTTP {exc.code})") from exc
    except (urllib.error.URLError, TimeoutError, json.JSONDecodeError) as exc:
        raise RuntimeError(f"Could not inspect Hugging Face dataset {repo}: {exc}") from exc

    license_value = (info.get("cardData") or {}).get("license")
    if isinstance(license_value, list):
        licenses = {str(value).lower().replace("_", "-") for value in license_value}
    elif license_value:
        licenses = {str(license_value).lower().replace("_", "-")}
    else:
        licenses = set()
    expected = str(entry.get("license", "")).lower().replace("_", "-")
    accepted = {expected, expected.replace("cc-by-", "cc-by-")}
    if expected in {"", "unknown", "unverified"} or not licenses:
        raise PermissionError(f"Dataset license is not verified for {repo}")
    if not licenses.intersection(accepted):
        raise PermissionError(
            f"Registered license {entry['license']} does not match Hugging Face metadata "
            f"{sorted(licenses)} for {repo}"
        )
    return info


def _request_headers(token: str | None) -> dict[str, str]:
    headers = {"User-Agent": "M-CARE-Dataset-Manager/1.0"}
    if token:
        headers["Authorization"] = "Bearer " + token
    return headers


def _download_file(url: str, destination: Path, token: str | None) -> str:
    request = urllib.request.Request(url, headers=_request_headers(token))
    digest = hashlib.sha256()
    with urllib.request.urlopen(request, timeout=120) as response, destination.open("wb") as target:
        while chunk := response.read(1024 * 1024):
            target.write(chunk)
            digest.update(chunk)
    if destination.stat().st_size == 0:
        raise RuntimeError(f"Downloaded file is empty: {url}")
    return digest.hexdigest()


def _count_file_records(path: Path, entry: dict[str, Any]) -> int:
    suffix = path.suffix.lower()
    if suffix in {".csv", ".tsv"}:
        delimiter = "\t" if suffix == ".tsv" else ","
        with path.open(encoding="utf-8-sig", errors="replace", newline="") as handle:
            count = sum(1 for row in csv.reader(handle, delimiter=delimiter) if row)
        return max(0, count - (1 if entry.get("header", True) else 0))
    if suffix == ".jsonl":
        with path.open(encoding="utf-8-sig") as handle:
            return sum(1 for line in handle if line.strip())
    if suffix == ".json":
        value = json.loads(path.read_text(encoding="utf-8-sig"))
        if isinstance(value, list):
            return len(value)
        if isinstance(value, dict):
            for key in ("data", "records", "examples", "items"):
                if isinstance(value.get(key), list):
                    return len(value[key])
            return 1
        raise ValueError(f"Unsupported JSON root in {path}")
    if suffix == ".parquet":
        try:
            import pyarrow.parquet as parquet
        except ImportError as exc:
            raise RuntimeError("Parquet record counting requires pyarrow") from exc
        return int(parquet.ParquetFile(path).metadata.num_rows)
    raise ValueError(f"Unsupported dataset file format: {path.name}")


def _authorized(entry: dict[str, Any], token: str | None) -> bool:
    if not entry.get("access_required"):
        return True
    authorized_ids = {
        item.strip()
        for item in os.environ.get("MCARE_DATASET_AUTHORIZATIONS", "").split(",")
        if item.strip()
    }
    return bool(token and entry["id"] in authorized_ids)


def _download_huggingface(entry: dict[str, Any], revision: str, stage: Path, token: str | None) -> tuple[int, dict[str, str]]:
    files = entry.get("hf_files")
    hashes: dict[str, str] = {}
    total = 0

    if files:
        for filename in files:
            if Path(filename).name != filename or filename.startswith("."):
                raise ValueError(f"Unsafe dataset filename in registry: {filename}")
            url = (
                f"https://huggingface.co/datasets/{entry['hf_path']}/resolve/"
                f"{revision}/{urllib.parse.quote(filename, safe='')}"
            )
            target = stage / filename
            target.parent.mkdir(parents=True, exist_ok=True)
            hashes[filename] = _download_file(url, target, token)
            total += _count_file_records(target, entry)
    else:
        try:
            from datasets import load_dataset
        except ImportError as exc:
            raise RuntimeError(
                "This registry entry uses the Hugging Face datasets loader. "
                "Install python/chatbot/requirements.txt."
            ) from exc
        kwargs: dict[str, Any] = {
            "split": entry.get("hf_split", "train"),
            "revision": revision,
            "trust_remote_code": False,
        }
        if entry.get("hf_config"):
            kwargs["name"] = entry["hf_config"]
        if token:
            kwargs["token"] = token
        dataset = load_dataset(entry["hf_path"], **kwargs)
        target = stage / "data.jsonl"
        with target.open("w", encoding="utf-8") as handle:
            for record in dataset:
                handle.write(json.dumps(record, ensure_ascii=False, default=str) + "\n")
                total += 1
        hashes[target.name] = hashlib.sha256(target.read_bytes()).hexdigest()

    if not hashes or total == 0:
        raise RuntimeError("Dataset download completed without any records")
    return total, hashes


def download_dataset(entry: dict[str, Any], force: bool = False) -> dict[str, Any]:
    """Fetch one pinned Hugging Face revision, preserving previous revisions."""
    manifest = _load_manifest()
    dataset_id = str(entry["id"])
    token = os.environ.get("HF_TOKEN") or os.environ.get("HUGGINGFACE_TOKEN")
    existing = manifest.get(dataset_id, {})

    if entry["source"] == "manual":
        from dataset_loader import count_records

        record = _manifest_record(entry, "manual", note=entry.get("quality_notes", ""))
        try:
            record["record_count"] = count_records(dataset_id)
        except (FileNotFoundError, RuntimeError, ValueError):
            log.exception("Bundled dataset could not be loaded: %s", dataset_id)
            record["download_status"] = "failed"
            record["note"] = "Bundled source could not be loaded; see server log."
        manifest[dataset_id] = record
        _save_manifest(manifest)
        return record

    if not entry.get("download_eligible"):
        status = "access_required" if entry.get("access_required") else "not_eligible"
        record = _manifest_record(entry, status, note=entry.get("quality_notes", "Not approved for automatic download."))
        manifest[dataset_id] = record
        _save_manifest(manifest)
        return record

    if not _authorized(entry, token):
        record = _manifest_record(entry, "access_required", note="Requires HF_TOKEN and explicit authorization in MCARE_DATASET_AUTHORIZATIONS.")
        manifest[dataset_id] = record
        _save_manifest(manifest)
        return record

    try:
        info = _api_dataset_info(entry, token)
    except PermissionError as exc:
        record = _manifest_record(entry, "access_required", note=str(exc))
        manifest[dataset_id] = record
        _save_manifest(manifest)
        return record
    except RuntimeError as exc:
        record = _manifest_record(entry, "failed", note=str(exc))
        manifest[dataset_id] = record
        _save_manifest(manifest)
        return record
    revision = str(info.get("sha", ""))
    if not revision:
        record = _manifest_record(entry, "failed", note="Hugging Face did not return a pinned revision.")
        manifest[dataset_id] = record
        _save_manifest(manifest)
        return record

    data_relative = f"{dataset_id}/{revision}"
    data_directory = DATASETS_DIR / data_relative
    if (
        not force
        and existing.get("download_status") == "completed"
        and existing.get("revision") == revision
        and data_directory.exists()
    ):
        if existing.get("dataset_version") != revision:
            existing["dataset_version"] = revision
            existing["upstream_ref"] = "main"
            manifest[dataset_id] = existing
            _save_manifest(manifest)
        return existing

    stage = Path(tempfile.mkdtemp(prefix=f".{dataset_id}-", dir=DATASETS_DIR))
    try:
        count, hashes = _download_huggingface(entry, revision, stage, token)
        data_directory.parent.mkdir(parents=True, exist_ok=True)
        if data_directory.exists():
            shutil.rmtree(stage)
        else:
            os.replace(stage, data_directory)
        record = _manifest_record(entry, "completed", count=count)
        record.update({
            "revision": revision,
            "upstream_ref": "main",
            "dataset_version": revision,
            "data_path": data_relative,
            "file_sha256": hashes,
            "downloaded_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
            "source_url": f"https://huggingface.co/datasets/{entry['hf_path']}",
            "note": entry.get("quality_notes", ""),
        })
    except Exception as exc:
        shutil.rmtree(stage, ignore_errors=True)
        log.error("Dataset download failed for %s: %s", dataset_id, exc)
        record = _manifest_record(entry, "failed", note=str(exc))

    manifest[dataset_id] = record
    _save_manifest(manifest)
    return record


def _manifest_record(
    entry: dict[str, Any],
    status: str,
    count: int = 0,
    note: str = "",
) -> dict[str, Any]:
    return {
        "dataset_name": entry["name"],
        "download_source": entry.get("hf_path") or "manual",
        "dataset_version": entry.get("hf_revision", "main"),
        "language": entry["language"],
        "pipeline": entry["pipeline"],
        "format": entry["format"],
        "license": entry["license"],
        "license_url": entry.get("license_url", ""),
        "attribution": entry["attribution"],
        "download_status": status,
        "record_count": count,
        "note": note,
    }


def download_all(pipeline: str | None = None, force: bool = False) -> list[dict[str, Any]]:
    from dataset_registry import REGISTRY

    entries = REGISTRY
    if pipeline:
        entries = [entry for entry in entries if entry["pipeline"] == pipeline]
    entries.sort(key=lambda entry: entry.get("priority", 99))
    return [download_dataset(entry, force=force) for entry in entries]


def _cli() -> None:
    from dataset_registry import REGISTRY, get_by_id

    parser = argparse.ArgumentParser(description="M-CARE dataset downloader")
    parser.add_argument("--id", help="Download one registered dataset by ID")
    parser.add_argument("--pipeline", choices=("english", "kinyarwanda", "parallel", "knowledge"))
    parser.add_argument("--force", action="store_true", help="Download a newer/reselected revision")
    parser.add_argument("--list", action="store_true", help="List dataset registry and access status")
    args = parser.parse_args()

    if args.list:
        for entry in REGISTRY:
            print(
                f"{entry['id']}\t{entry['language']}\t{entry['license']}\t"
                f"{'eligible' if entry.get('download_eligible') else 'review/access required'}"
            )
        return
    if args.id:
        entry = get_by_id(args.id)
        if entry is None:
            parser.error(f"Unknown dataset ID: {args.id}")
        print(json.dumps(download_dataset(entry, force=args.force), indent=2, ensure_ascii=False))
        return
    print(json.dumps(download_all(args.pipeline, args.force), indent=2, ensure_ascii=False))


if __name__ == "__main__":
    _cli()
