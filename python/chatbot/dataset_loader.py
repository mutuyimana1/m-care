"""Read dataset records without modifying their downloaded source files."""

from __future__ import annotations

import csv
import json
import logging
import os
from pathlib import Path
from typing import Generator, Any

from dataset_registry import get_by_id

BASE_DIR = Path(__file__).parent
DATASETS_DIR = Path(os.environ.get("MCARE_DATASETS_DIR", BASE_DIR / "datasets")).resolve()

log = logging.getLogger(__name__)


def _iter_jsonl(path: Path) -> Generator[dict[str, Any], None, None]:
    with path.open(encoding="utf-8-sig") as fh:
        for line_number, line in enumerate(fh, start=1):
            line = line.strip()
            if not line:
                continue
            try:
                record = json.loads(line)
            except json.JSONDecodeError as exc:
                raise ValueError(f"Invalid JSONL in {path} at line {line_number}: {exc}") from exc
            if not isinstance(record, dict):
                raise ValueError(f"Expected a JSON object in {path} at line {line_number}")
            yield record


def _iter_json(path: Path) -> Generator[dict[str, Any], None, None]:
    data = json.loads(path.read_text(encoding="utf-8-sig"))
    if isinstance(data, list):
        for index, record in enumerate(data):
            if not isinstance(record, dict):
                raise ValueError(f"Expected a JSON object in {path} at record {index + 1}")
            yield record
    elif isinstance(data, dict):
        for key in ("data", "records", "examples", "items"):
            if isinstance(data.get(key), list):
                for index, record in enumerate(data[key]):
                    if not isinstance(record, dict):
                        raise ValueError(f"Expected a JSON object in {path} at {key}[{index}]")
                    yield record
                return
        yield data
    else:
        raise ValueError(f"Expected a JSON object or array in {path}")


def _iter_csv(
    path: Path,
    delimiter: str = ",",
    has_header: bool = True,
    columns: list[str] | None = None,
) -> Generator[dict[str, Any], None, None]:
    with path.open(encoding="utf-8-sig", errors="replace", newline="") as fh:
        if has_header:
            reader = csv.DictReader(fh, delimiter=delimiter)
        else:
            if not columns:
                raise ValueError(f"Column names are required for headerless file {path}")
            reader = csv.DictReader(fh, fieldnames=columns, delimiter=delimiter)
        for row in reader:
            if None in row:
                raise ValueError(f"Unexpected extra columns in {path}")
            yield dict(row)


def _iter_parquet(path: Path) -> Generator[dict[str, Any], None, None]:
    try:
        import pyarrow.parquet as pq
        table = pq.read_table(path)
        for batch in table.to_batches(max_chunksize=1000):
            cols = batch.schema.names
            for i in range(batch.num_rows):
                yield {c: batch.column(c)[i].as_py() for c in cols}
    except ImportError:
        try:
            import pandas as pd
            df = pd.read_parquet(path)
            for _, row in df.iterrows():
                yield row.to_dict()
        except ImportError:
            raise RuntimeError(
                "Reading Parquet requires pyarrow or pandas; install the chatbot requirements."
            ) from None


def iter_dataset(dataset_id: str) -> Generator[dict[str, Any], None, None]:
    """Yield records from one registered dataset, including revisioned downloads."""
    entry = get_by_id(dataset_id)
    if entry is None:
        raise ValueError(f"Unknown dataset ID: {dataset_id}")
    dest = DATASETS_DIR / dataset_id
    manifest_path = DATASETS_DIR / "manifest.json"
    if manifest_path.exists():
        try:
            manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
            relative = manifest.get(dataset_id, {}).get("data_path")
            if relative:
                versioned = (DATASETS_DIR / relative).resolve()
                if versioned.is_relative_to(DATASETS_DIR.resolve()):
                    dest = versioned
        except (json.JSONDecodeError, OSError):
            log.warning("Could not read dataset manifest at %s", manifest_path)

    if not dest.exists():
        raise FileNotFoundError(f"Dataset not downloaded: {dataset_id} (expected {dest})")

    candidates = sorted(
        path for path in dest.rglob("*")
        if path.is_file() and path.suffix.lower() in {".jsonl", ".json", ".csv", ".tsv", ".parquet"}
    )

    if not candidates:
        raise FileNotFoundError(f"No data files found in {dest}")

    for path in candidates:
        suffix = path.suffix.lower()
        log.debug("Loading %s", path)
        if suffix in (".jsonl",):
            yield from _iter_jsonl(path)
        elif suffix == ".json":
            yield from _iter_json(path)
        elif suffix == ".csv":
            yield from _iter_csv(
                path,
                delimiter=",",
                has_header=entry.get("header", True),
                columns=entry.get("columns"),
            )
        elif suffix == ".tsv":
            yield from _iter_csv(
                path,
                delimiter="\t",
                has_header=entry.get("header", True),
                columns=entry.get("columns"),
            )
        elif suffix == ".parquet":
            yield from _iter_parquet(path)


def load_dataset_list(dataset_id: str, max_records: int | None = None) -> list[dict[str, Any]]:
    """Load up to max_records records into a list."""
    records = []
    for i, rec in enumerate(iter_dataset(dataset_id)):
        if max_records is not None and i >= max_records:
            break
        records.append(rec)
    return records


def count_records(dataset_id: str) -> int:
    """Count records in a downloaded dataset without loading all into memory."""
    count = 0
    for _ in iter_dataset(dataset_id):
        count += 1
    return count
