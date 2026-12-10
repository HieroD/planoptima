"""Read-only ablation report over trained forecast artifacts (issue #18 Task 1).

Reads data/{line_id}/forecast/{metrics,ensemble_weights}.json,
dataset_cleaned.csv, data/{line_id}/metrics.json (ANN avg R2) and
plan_latest.json, and prints a Markdown section to stdout. No retraining,
no DB, no FastAPI calls. Run from simulation-service/:

    uv run --python 3.12 python examples/ablation.py --line butter-bun
"""
from __future__ import annotations

import argparse
import csv
import json
import sys
from datetime import date
from pathlib import Path

MISSING = "—"
MODELS = (("arima", "ARIMA"), ("lstm", "LSTM"), ("ensemble", "Ensemble"))


def _load_json(path: Path):
    return json.loads(path.read_text()) if path.exists() else None


def load_artifacts(line_dir: Path) -> dict:
    """Load forecast artifacts from a line dir; FileNotFoundError if untrained."""
    fdir = line_dir / "forecast"
    metrics_path = fdir / "metrics.json"
    if not metrics_path.exists():
        raise FileNotFoundError(
            f"forecast metrics for line '{line_dir.name}' not found — "
            "train forecast first (POST /forecast/train)"
        )

    dataset = None
    cleaned = fdir / "dataset_cleaned.csv"
    if cleaned.exists():
        with cleaned.open(newline="") as fh:
            dates = [r["date"] for r in csv.DictReader(fh) if r.get("date")]
        if dates:
            dataset = {"n": len(dates), "start": min(dates), "end": max(dates)}

    return {
        "line_id": line_dir.name,
        "metrics": _load_json(metrics_path) or {},
        "ensemble_weights": _load_json(fdir / "ensemble_weights.json") or {},
        "dataset": dataset,
        "ann_metrics": _load_json(line_dir / "metrics.json"),
        "plan_latest": _load_json(line_dir / "plan_latest.json"),
    }


def equal_weight_mae(weights: dict) -> float | None:
    """MAE of the equal-weight ensemble if stored, else None (older artifacts)."""
    value = (weights or {}).get("mae_equal")
    return float(value) if value is not None else None


def _fmt(value, digits: int = 2) -> str:
    return MISSING if value is None else f"{float(value):.{digits}f}"


def _mape_cell(m: dict) -> str:
    mape, cov = m.get("mape_conditional"), m.get("mape_coverage")
    if mape is None:
        return MISSING
    return f"{_fmt(mape)}% ({_fmt(cov)}%)" if cov is not None else f"{_fmt(mape)}%"


def render_report(data: dict, run_date: date) -> str:
    line_id = data.get("line_id", MISSING)
    metrics = data.get("metrics") or {}
    weights = data.get("ensemble_weights") or {}
    dataset = data.get("dataset")

    lines = [
        f"# Ablation {line_id}",
        "",
        f"- Tanggal run: {run_date.isoformat()}",
        f"- Line: {line_id}",
    ]
    if dataset:
        lines.append(f"- Dataset: N={dataset['n']} ({dataset['start']} s.d. {dataset['end']})")
    else:
        lines.append(f"- Dataset: {MISSING}")
    lines.append(f"- Reproduksi: `uv run --python 3.12 python examples/ablation.py --line {line_id}`")
    lines += [
        "",
        "## Metrik per model (set validasi)",
        "",
        "| Model | MAE | RMSE | MAPE kondisional (cakupan) | WAPE | MASE |",
        "|---|---:|---:|---:|---:|---:|",
    ]
    for key, label in MODELS:
        m = metrics.get(key) or {}
        lines.append(
            f"| {label} | {_fmt(m.get('mae'))} | {_fmt(m.get('rmse'))} | {_mape_cell(m)} "
            f"| {_fmt(m.get('wape'))} | {_fmt(m.get('mase'))} |"
        )
    lines += [
        "",
        "> Ambang MAPE: <10% \"sangat tinggi\", 10–20% \"baik\" — selalu dibaca bersama "
        "cakupan MAPE kondisional |V+|/N (contoh Tabel 2.3: 9.27% @ 80%); tanpa cakupan, "
        "angka MAPE tidak berdiri sendiri.",
        "",
        "## Metode ensemble",
        "",
    ]

    eq = equal_weight_mae(weights)
    inv = weights.get("mae_inverse")
    mv = weights.get("mae_minvar")
    if eq is None and inv is None and mv is None:
        lines.append("Perbandingan metode ensemble: unavailable (kunci mae_* tidak ada di artefak).")
    else:
        lines += [
            "| Metode | MAE validasi |",
            "|---|---:|",
            f"| Equal weight (0.5/0.5) | {_fmt(eq)} |",
            f"| Inverse error | {_fmt(inv)} |",
            f"| Min-variance | {_fmt(mv)} |",
        ]
    method = weights.get("method") or MISSING
    lines.append(f"- Metode terpilih: {method} (wA={_fmt(weights.get('wA'))}, wL={_fmt(weights.get('wL'))})")

    lines += ["", "## GA/ANN", ""]
    ann = data.get("ann_metrics") or {}
    avg_r2 = ann.get("avg_r2") if isinstance(ann, dict) else None
    if avg_r2 is None:
        lines.append("- ANN: model belum dilatih (avg R² tidak tersedia).")
    else:
        lines.append(f"- ANN avg R²: {float(avg_r2):.4f}")

    plan = data.get("plan_latest") or {}
    if not plan:
        lines.append("- Rencana produksi terakhir: belum ada rencana.")
    else:
        lines.append(
            f"- Rencana produksi terakhir: gap={_fmt(plan.get('gap'))}, "
            f"cost={_fmt(plan.get('cost'))} (rb Rp), toper={_fmt(plan.get('toper'))}"
        )

    return "\n".join(lines) + "\n"


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Read-only ablation report over trained forecast artifacts.")
    parser.add_argument("--line", required=True, help="line id under data/{line_id}/")
    args = parser.parse_args(argv)

    line_dir = Path(__file__).resolve().parents[1] / "data" / args.line
    try:
        data = load_artifacts(line_dir)
    except FileNotFoundError as exc:
        print(f"error: {exc}", file=sys.stderr)
        return 1
    print(render_report(data, date.today()), end="")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
