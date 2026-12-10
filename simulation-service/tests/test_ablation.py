import json
import subprocess
import sys
from datetime import date
from pathlib import Path

import pytest

from examples.ablation import equal_weight_mae, load_artifacts, render_report

ROOT = Path(__file__).resolve().parent.parent


def _write_fixture(tmp_path, metrics=None, weights=None, dataset="date,demand\n2025-01-01,100\n2025-01-02,0\n", line_metrics=None, plan=None):
    (tmp_path / "forecast").mkdir(parents=True, exist_ok=True)
    if metrics is not None:
        (tmp_path / "forecast" / "metrics.json").write_text(json.dumps(metrics))
    if weights is not None:
        (tmp_path / "forecast" / "ensemble_weights.json").write_text(json.dumps(weights))
    if dataset is not None:
        (tmp_path / "forecast" / "dataset_cleaned.csv").write_text(dataset)
    if line_metrics is not None:
        (tmp_path / "metrics.json").write_text(json.dumps(line_metrics))
    if plan is not None:
        (tmp_path / "plan_latest.json").write_text(json.dumps(plan))
    return tmp_path


_FULL_METRICS = {
    "arima": {"mae": 8.0, "rmse": 10.0, "mape_conditional": 9.27, "mape_coverage": 80.0, "wape": 10.87, "mase": 0.9},
    "lstm": {"mae": 12.0, "rmse": 13.0, "mape_conditional": 12.0, "mape_coverage": 100.0, "wape": 14.0, "mase": 1.1},
    "ensemble": {"mae": 7.0, "rmse": 9.0, "mape_conditional": 8.0, "mape_coverage": 100.0, "wape": 9.0, "mase": 0.8},
}
_FULL_WEIGHTS = {"wA": 0.6, "wL": 0.4, "method": "inverse_error", "mae_equal": 9.0, "mae_inverse": 7.0, "mae_minvar": 7.5}


def test_render_report_includes_models_and_thresholds(tmp_path):
    (tmp_path / "forecast").mkdir()
    (tmp_path / "forecast" / "metrics.json").write_text(json.dumps({
        "arima": {"mae": 8.0, "rmse": 10.0, "mape_conditional": 9.27, "mape_coverage": 80.0, "wape": 10.87, "mase": 0.9},
        "lstm": {"mae": 12.0, "rmse": 13.0, "mape_conditional": 12.0, "mape_coverage": 100.0, "wape": 14.0, "mase": 1.1},
        "ensemble": {"mae": 7.0, "rmse": 9.0, "mape_conditional": 8.0, "mape_coverage": 100.0, "wape": 9.0, "mase": 0.8},
    }))
    (tmp_path / "forecast" / "ensemble_weights.json").write_text(json.dumps(
        {"wA": 0.6, "wL": 0.4, "method": "inverse_error", "mae_equal": 9.0, "mae_inverse": 7.0, "mae_minvar": 7.5}))
    (tmp_path / "forecast" / "dataset_cleaned.csv").write_text("date,demand\n2025-01-01,100\n2025-01-02,0\n")

    report = render_report(load_artifacts(tmp_path), date(2026, 12, 10))

    assert "ARIMA" in report and "9.27" in report and "mae_inverse" not in report  # rendered as table rows, raw keys absent
    assert "inverse_error" in report


def test_missing_metrics_raises_clear_error(tmp_path):
    with pytest.raises(FileNotFoundError, match="train forecast first"):
        load_artifacts(tmp_path)


def test_equal_weight_mae():
    assert equal_weight_mae({"mae_equal": 9.0}) == 9.0
    assert equal_weight_mae({"wA": 0.6}) is None
    assert equal_weight_mae({"mae_equal": None}) is None
    assert equal_weight_mae({}) is None


def test_header_has_date_line_dataset_and_command(tmp_path):
    _write_fixture(tmp_path, metrics=_FULL_METRICS, weights=_FULL_WEIGHTS)
    report = render_report(load_artifacts(tmp_path), date(2026, 12, 10))
    assert "2026-12-10" in report
    assert tmp_path.name in report
    assert "2025-01-01" in report and "2025-01-02" in report
    assert "2" in report  # dataset N
    assert "examples/ablation.py --line" in report


def test_older_weights_missing_mae_keys_unavailable(tmp_path):
    _write_fixture(tmp_path, metrics=_FULL_METRICS, weights={"wA": 0.5, "wL": 0.5, "method": "equal"})
    report = render_report(load_artifacts(tmp_path), date(2026, 12, 10))
    assert "unavailable" in report
    assert "mae_equal" not in report and "mae_minvar" not in report


def test_missing_metric_keys_render_dash(tmp_path):
    _write_fixture(tmp_path, metrics={"arima": {"mae": 8.0}}, weights=_FULL_WEIGHTS)
    report = render_report(load_artifacts(tmp_path), date(2026, 12, 10))
    assert "—" in report
    assert "LSTM" in report and "Ensemble" in report


def test_all_zero_demand_renders_dash_no_divzero(tmp_path):
    metrics = {"arima": {"mae": 0.0, "rmse": 0.0, "mape_conditional": None, "mape_coverage": 0.0, "wape": None, "mase": None}}
    _write_fixture(tmp_path, metrics=metrics, weights=_FULL_WEIGHTS,
                   dataset="date,demand\n2025-01-01,0\n2025-01-02,0\n")
    report = render_report(load_artifacts(tmp_path), date(2026, 12, 10))
    assert "—" in report


def test_ga_section_absent_artifacts(tmp_path):
    _write_fixture(tmp_path, metrics=_FULL_METRICS, weights=_FULL_WEIGHTS)
    report = render_report(load_artifacts(tmp_path), date(2026, 12, 10))
    assert "model belum dilatih" in report
    assert "belum ada rencana" in report


def test_ga_section_with_r2_and_plan(tmp_path):
    _write_fixture(tmp_path, metrics=_FULL_METRICS, weights=_FULL_WEIGHTS,
                   line_metrics={"avg_r2": 0.85}, plan={"gap": -5, "cost": 8840.0, "toper": 27.15})
    report = render_report(load_artifacts(tmp_path), date(2026, 12, 10))
    assert "0.85" in report
    assert "-5.00" in report and "8840.00" in report and "27.15" in report
    assert "belum ada rencana" not in report


def test_cli_missing_artifacts_exits_nonzero():
    proc = subprocess.run(
        [sys.executable, "examples/ablation.py", "--line", "no-such-line-ablation-test"],
        cwd=ROOT, capture_output=True, text=True, timeout=60,
    )
    assert proc.returncode != 0
    assert "train forecast first" in proc.stderr
