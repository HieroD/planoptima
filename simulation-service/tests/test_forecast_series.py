import json

import pandas as pd
from fastapi.testclient import TestClient

from app.main import app
from app.services import line_service
from app.services.forecast_service import build_demand_series

client = TestClient(app)


def _dataset(days: int = 200) -> pd.DataFrame:
    dates = pd.date_range("2025-01-01", periods=days, freq="D")
    return pd.DataFrame({"date": dates, "demand": [100.0 + i for i in range(days)]})


def _forecasts() -> dict:
    dates = pd.date_range("2025-07-20", periods=7, freq="D")
    return {
        "line_id": "test-line",
        "horizon": 7,
        "dates": [d.strftime("%Y-%m-%d") for d in dates],
        "y_ensemble": [200.0, 201.0, 202.0, 203.0, 204.0, 205.0, 206.0],
        "e_alpha": 10.0,
    }


def test_series_has_12_weeks_of_actuals_plus_forecast():
    result = build_demand_series(_dataset(), _forecasts(), weeks=12)

    assert result["dataset_exists"] is True
    assert result["forecast_exists"] is True
    assert result["forecast_horizon"] == 7
    assert result["e_alpha"] == 10.0
    assert len(result["dates"]) == 84 + 7
    assert result["dates"][0] == "2025-04-27"
    assert result["dates"][-1] == "2025-07-26"

    assert result["actual"][:84] == [100.0 + i for i in range(116, 200)]
    assert result["actual"][84:] == [None] * 7
    assert result["forecast"][:84] == [None] * 84
    assert result["forecast"][84:] == [200.0, 201.0, 202.0, 203.0, 204.0, 205.0, 206.0]

    assert result["lower"][84:] == [190.0, 191.0, 192.0, 193.0, 194.0, 195.0, 196.0]
    assert result["upper"][84:] == [210.0, 211.0, 212.0, 213.0, 214.0, 215.0, 216.0]


def test_series_uses_24_weeks_when_requested():
    result = build_demand_series(_dataset(), _forecasts(), weeks=24)

    assert len(result["dates"]) == 168 + 7
    assert result["dates"][0] == "2025-02-02"


def test_series_uses_available_history_for_short_dataset():
    result = build_demand_series(_dataset(days=10), _forecasts(), weeks=12)

    assert len(result["dates"]) == 10 + 7
    assert result["actual"][:10] == [100.0 + i for i in range(10)]
    assert result["actual"][10:] == [None] * 7


def test_series_without_forecast_returns_nulls_and_flags():
    result = build_demand_series(_dataset(), None, weeks=12)

    assert result["dataset_exists"] is True
    assert result["forecast_exists"] is False
    assert result["forecast_horizon"] == 0
    assert len(result["dates"]) == 84
    assert result["forecast"] == [None] * 84
    assert result["lower"] == [None] * 84
    assert result["upper"] == [None] * 84


def test_series_band_is_clamped_to_zero():
    forecasts = _forecasts()
    forecasts["y_ensemble"] = [5.0, 0.0, 1.0, 2.0, 3.0, 4.0, 6.0]
    result = build_demand_series(_dataset(), forecasts, weeks=12)

    assert result["lower"][84:] == [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0]


def test_series_endpoint_reads_saved_artifacts(tmp_path, monkeypatch):
    monkeypatch.setattr(line_service, "DATA_DIR", tmp_path)
    line_id = "series-line"
    line_service.save_config(line_id, line_service.GrandConfig.butter_bun_default())
    fdir = tmp_path / line_id / "forecast"
    fdir.mkdir(parents=True)
    _dataset().to_csv(fdir / "dataset_cleaned.csv", index=False)
    (fdir / "forecasts.json").write_text(json.dumps(_forecasts()))

    resp = client.get(f"/lines/{line_id}/demand/series?weeks=12")

    assert resp.status_code == 200
    body = resp.json()
    assert body["line_id"] == line_id
    assert body["weeks"] == 12
    assert body["dataset_exists"] is True
    assert body["forecast_exists"] is True
    assert len(body["dates"]) == 91


def test_series_endpoint_reports_missing_dataset(tmp_path, monkeypatch):
    monkeypatch.setattr(line_service, "DATA_DIR", tmp_path)
    line_id = "empty-series-line"
    line_service.save_config(line_id, line_service.GrandConfig.butter_bun_default())

    resp = client.get(f"/lines/{line_id}/demand/series")

    assert resp.status_code == 200
    body = resp.json()
    assert body["dataset_exists"] is False
    assert body["forecast_exists"] is False
    assert body["dates"] == []


def test_series_endpoint_404_for_unknown_line(tmp_path, monkeypatch):
    monkeypatch.setattr(line_service, "DATA_DIR", tmp_path)

    resp = client.get("/lines/nope/demand/series")

    assert resp.status_code == 404


def test_series_ignores_stale_forecast_dates():
    forecasts = _forecasts()
    forecasts["dates"] = ["2025-07-18", "2025-07-19", "2025-07-20", "2025-07-21", "2025-07-22", "2025-07-23", "2025-07-24"]
    result = build_demand_series(_dataset(), forecasts, weeks=12)

    assert result["forecast_horizon"] == 5
    assert result["dates"][-5:] == ["2025-07-20", "2025-07-21", "2025-07-22", "2025-07-23", "2025-07-24"]
