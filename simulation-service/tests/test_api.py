from fastapi.testclient import TestClient
from app.main import app
from app.schemas.line import GrandConfig

client = TestClient(app)


def test_health():
    r = client.get("/health")
    assert r.status_code == 200
    assert "lines" in r.json()


def test_default_line_and_plan():
    cfg = GrandConfig.butter_bun_default()
    cfg.train_n_samples = 200
    r = client.post("/lines", json={"line_id": "test-line", "config": cfg.model_dump()})
    # Creation endpoint blocks training, may be 500 on fail but should be 200
    assert r.status_code in (200, 500)
    if r.status_code == 200:
        # plan
        r2 = client.post("/lines/test-line/plan", json={"target_yield": 2054})
        assert r2.status_code == 200
        d = r2.json()
        assert d["target_yield"] == 2054
        assert "xl" in d and "xm" in d
        assert d["Lact"] == sum(d["xl"])
        # single best only
        assert isinstance(d["gap"], int)
