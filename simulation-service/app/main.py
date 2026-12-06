from __future__ import annotations

import uuid
import json
from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel

from app.schemas.line import GrandConfig, TrainResponse, PlanRequest, PlanResponse
from app.services import line_service
from app.optimization.ga import optimize
from app.simulation.generator import all_feasible_staffings

app = FastAPI(title="Planoptima sim-service", version="0.2.2")

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


@app.get("/health")
def health():
    return {"status": "ok", "lines": line_service.list_lines()}


class CreateLineRequest(BaseModel):
    line_id: str | None = None
    config: GrandConfig


@app.post("/lines")
def create_line(req: CreateLineRequest):
    line_id = (req.line_id or req.config.name or str(uuid.uuid4())[:8]).strip().replace(" ", "-")
    line_service.save_config(line_id, req.config)
    try:
        train_resp = line_service.train_line(line_id)
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"Training failed: {e}")
    return {"line_id": line_id, "train": train_resp}


@app.get("/lines")
def list_lines():
    return {"lines": line_service.list_lines()}


@app.get("/lines/{line_id}")
def get_line(line_id: str):
    try:
        cfg = line_service.load_config(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=404, detail="Line not found")
    has_model = (line_service.DATA_DIR / line_id / "model.joblib").exists()
    return {"line_id": line_id, "config": cfg, "trained": has_model}


@app.put("/lines/{line_id}")
def update_line(line_id: str, cfg: GrandConfig):
    line_service.save_config(line_id, cfg)
    try:
        train_resp = line_service.train_line(line_id)
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"Training failed after update: {e}")
    return {"line_id": line_id, "train": train_resp}


@app.post("/lines/{line_id}/train", response_model=TrainResponse)
def train_line(line_id: str):
    try:
        line_service.load_config(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=404, detail="Line not found")
    try:
        resp = line_service.train_line(line_id)
    except Exception as e:
        raise HTTPException(status_code=500, detail=str(e))
    return resp


@app.get("/lines/{line_id}/metrics")
def get_metrics(line_id: str):
    p = line_service.DATA_DIR / line_id / "metrics.json"
    if not p.exists():
        raise HTTPException(status_code=404, detail="No metrics yet, train first")
    return json.loads(p.read_text())


@app.post("/lines/{line_id}/plan", response_model=PlanResponse)
def plan_line(line_id: str, req: PlanRequest):
    try:
        cfg = line_service.load_config(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=404, detail="Line not found")
    try:
        line_service.load_model(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=400, detail="Model not trained, call POST /lines/{id}/train first")

    # Fast path: use cached ANN predictions for GA speed
    ann_cache = line_service.load_ann_cache(line_id)
    staff_cache_path = line_service.DATA_DIR / line_id / "staffings.json"
    if ann_cache is not None and staff_cache_path.exists():
        yp_arr, tp_arr, cp_arr = ann_cache
        staffs_json = json.loads(staff_cache_path.read_text())

        def ann_predict_cached(xl, xm):
            # linear search for demo; for larger lines use dict
            for idx, s in enumerate(staffs_json):
                if s["xl"] == list(xl) and s["xm"] == list(xm):
                    return float(yp_arr[idx]), float(tp_arr[idx]), float(cp_arr[idx])
            # fallback
            return line_service.predict_for_staffing(line_id, xl, xm)

        pred_fn = ann_predict_cached
    else:

        def pred_fn(xl, xm):
            return line_service.predict_for_staffing(line_id, xl, xm)

    try:
        ga_res = optimize(cfg, req.target_yield, ann_predict_fn=pred_fn, seed=0, pop_size=200, ngen=40)
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"GA failed: {e}")

    xl = list(ga_res["xl"])
    xm = list(ga_res["xm"])

    best_row = line_service.simulate_best_U1_for_target(line_id, xl, xm, req.target_yield)
    if best_row is None:
        raise HTTPException(status_code=500, detail="No feasible U1")

    gap = int(best_row.yield_ - req.target_yield)

    return PlanResponse(
        line_id=line_id,
        target_yield=req.target_yield,
        result_yield=int(best_row.yield_),
        gap=gap,
        toper=float(best_row.toper),
        cost=float(best_row.cost),
        xl=xl,
        xm=xm,
        Lact=int(sum(xl)),
        Mact=int(sum(xm)),
        ann_predicted_yield=float(ga_res["ann_y"]),
        ann_predicted_toper=float(ga_res["ann_t"]),
        fitness_history=ga_res.get("fitness_history", []),
    )


@app.post("/lines/butter-bun/default")
def create_default_butter_bun():
    cfg = GrandConfig.butter_bun_default()
    cfg.train_n_samples = 1000
    line_id = "butter-bun"
    line_service.save_config(line_id, cfg)
    try:
        train_resp = line_service.train_line(line_id)
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"Training failed: {e}")
    return {"line_id": line_id, "train": train_resp}


@app.get("/lines/{line_id}/staffings")
def list_staffings(line_id: str):
    try:
        cfg = line_service.load_config(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=404, detail="Line not found")
    staffs = all_feasible_staffings(cfg)
    return {"count": len(staffs), "sample": [{"xl": list(xl), "xm": list(xm)} for xl, xm in staffs[:20]]}
