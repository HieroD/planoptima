from types import SimpleNamespace

from fastapi.testclient import TestClient

from app.main import app
from app.schemas.line import GrandConfig
from app.services import forecast_service, line_service

client = TestClient(app)


def test_plan_from_forecast_uses_the_weekly_target(tmp_path, monkeypatch):
    monkeypatch.setattr(line_service, "DATA_DIR", tmp_path)
    line_id = "plan-line"
    line_service.save_config(line_id, GrandConfig.butter_bun_default())

    called = {}

    def fake_to_target(line_id: str, **kwargs):
        called.update(kwargs)
        return {"Q_star_batch": 840, "Q_star_deterministic": 804}

    monkeypatch.setattr(forecast_service, "to_target", fake_to_target)
    monkeypatch.setattr(line_service, "load_model", lambda _line_id: {})
    monkeypatch.setattr(line_service, "load_ann_cache", lambda _line_id: None)
    monkeypatch.setattr(
        "app.main.optimize",
        lambda *args, **kwargs: {
            "xl": [1, 1, 1, 1, 1, 1],
            "xm": [1, 1, 1, 1, 1, 1],
            "ann_y": 850.0,
            "ann_t": 7.0,
            "fitness_history": [],
        },
    )
    monkeypatch.setattr(
        line_service,
        "simulate_best_U1_for_target",
        lambda *args, **kwargs: SimpleNamespace(yield_=850, toper=7.0, cost=1000.0),
    )

    response = client.post(
        f"/lines/{line_id}/plan",
        json={"target_source": "forecast", "S": 0, "I": 50, "batch": 20, "forecast_horizon": 7},
    )

    assert response.status_code == 200, response.text
    assert response.json()["target_yield"] == 840
    assert called["weekly"] is True
    assert called["horizon"] == 7

    latest = client.get(f"/lines/{line_id}/plan/latest")
    assert latest.status_code == 200, latest.text
    assert latest.json()["target_yield"] == 840
    assert latest.json()["created_at"]


def test_latest_plan_404_when_none_exists(tmp_path, monkeypatch):
    monkeypatch.setattr(line_service, "DATA_DIR", tmp_path)
    line_service.save_config("no-plan-line", GrandConfig.butter_bun_default())

    response = client.get("/lines/no-plan-line/plan/latest")

    assert response.status_code == 404
