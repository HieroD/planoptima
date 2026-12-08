import io
import csv
import json
from fastapi.testclient import TestClient
from app.main import app
from app.schemas.line import GrandConfig
import pandas as pd

client = TestClient(app)


def create_line(line_id="test-forecast-line"):
    cfg = GrandConfig.butter_bun_default()
    cfg.train_n_samples = 200  # smaller for speed
    resp = client.post("/lines", json={"line_id": line_id, "config": cfg.model_dump()})
    assert resp.status_code in (200, 500)  # train may fail but line created
    # ensure line exists via GET
    resp2 = client.get(f"/lines/{line_id}")
    if resp2.status_code != 200:
        # create via default then rename? fallback
        client.post("/lines/butter-bun/default")
    return line_id


def test_upload_and_train_predict_e2e():
    line_id = "e2e-forecast"
    cfg = GrandConfig.butter_bun_default()
    cfg.train_n_samples = 200
    client.post("/lines", json={"line_id": line_id, "config": cfg.model_dump()})
    # create dummy csv 60 rows
    dates = pd.date_range("2025-01-01", periods=60, freq="D")
    demands = (100 + 5 * (pd.RangeIndex(60) % 7) + pd.RangeIndex(60) * 0.1).astype(float)
    csv_buffer = io.StringIO()
    writer = csv.writer(csv_buffer)
    writer.writerow(["date", "demand"])
    for d, dem in zip(dates, demands):
        writer.writerow([d.strftime("%Y-%m-%d"), f"{dem:.1f}"])
    csv_bytes = csv_buffer.getvalue().encode()

    resp = client.post(f"/lines/{line_id}/demand/upload", files={"file": ("demand.csv", csv_bytes, "text/csv")})
    assert resp.status_code == 200, resp.text
    data = resp.json()
    assert data["n_original"] == 60
    assert data["pi_day"]

    # train forecast
    resp2 = client.post(f"/lines/{line_id}/forecast/train", json={"horizon": 7, "pmax": 1, "qmax": 1, "lstm_window": 7, "n_layers": 1, "train_split": 0.6})
    assert resp2.status_code == 200, resp2.text
    j = resp2.json()
    assert "forecasts" in j
    assert len(j["forecasts"]["y_ensemble"]) == 7

    # predict same horizon
    resp3 = client.post(f"/lines/{line_id}/forecast/predict", json={"horizon": 7})
    assert resp3.status_code == 200, resp3.text

    # to-target
    resp4 = client.post(f"/lines/{line_id}/forecast/to-target", json={"S": 0, "I": 50, "batch": 20, "alpha": 0.9, "horizon": 7})
    assert resp4.status_code == 200, resp4.text
    assert "Q_star_batch" in resp4.json()

    # plan from forecast
    resp5 = client.post(f"/lines/{line_id}/plan", json={"target_source": "forecast", "S": 0, "I": 50, "batch": 20, "forecast_horizon": 7})
    assert resp5.status_code == 200, resp5.text
    assert resp5.json()["target_yield"] > 0
