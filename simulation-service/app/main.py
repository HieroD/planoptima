from __future__ import annotations

import uuid
import json
from pathlib import Path
from fastapi import FastAPI, HTTPException, UploadFile, File, Query
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
import pandas as pd

from app.schemas.line import GrandConfig, TrainResponse, PlanRequest, PlanResponse
from app.schemas.forecast import (
    TrainRequest as ForecastTrainRequest,
    PredictRequest as ForecastPredictRequest,
    ToTargetRequest as ForecastToTargetRequest,
    PreprocessReport,
    TrainResponseForecast,
    ForecastsResponse,
    ToTargetResponse,
    DemandSeriesResponse,
)
from app.services import line_service
from app.services import forecast_service
from app.forecasting.preprocessor import (
    parse_csv_buffer,
    reconstruct_calendar,
    handle_missing,
    split_temporal,
    normalize_train_only,
    compute_pi_day,
)
from app.forecasting.service import (
    get_forecast_dir,
    train_forecast,
    predict_forecast,
    to_target as forecast_to_target,
)
from app.optimization.ga import optimize
from app.simulation.generator import all_feasible_staffings

app = FastAPI(title="Planoptima sim-service", version="0.3.0-forecast")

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

    # Handle forecast source for target_yield
    target_yield = req.target_yield
    if target_yield is None:
        # try forecast derived Q*
        if req.target_source == "forecast":
            try:
                # Use forecast to_target conversion
                to_res = forecast_service.to_target(
                    line_id, S=req.S, I=req.I, batch=req.batch, alpha=req.alpha, horizon=req.forecast_horizon or 7, weekly=True
                )
                target_yield = to_res["Q_star_batch"] if to_res["Q_star_batch"] > 0 else to_res["Q_star_deterministic"]
            except Exception as e:
                raise HTTPException(status_code=400, detail=f"Forecast target failed: {e}, upload and train forecast first")
        else:
            raise HTTPException(status_code=400, detail="target_yield required for manual source")

    # Fast path: use cached ANN predictions for GA speed
    ann_cache = line_service.load_ann_cache(line_id)
    staff_cache_path = line_service.DATA_DIR / line_id / "staffings.json"
    if ann_cache is not None and staff_cache_path.exists():
        yp_arr, tp_arr, cp_arr = ann_cache
        staffs_json = json.loads(staff_cache_path.read_text())

        def ann_predict_cached(xl, xm):
            for idx, s in enumerate(staffs_json):
                if s["xl"] == list(xl) and s["xm"] == list(xm):
                    return float(yp_arr[idx]), float(tp_arr[idx]), float(cp_arr[idx])
            return line_service.predict_for_staffing(line_id, xl, xm)

        pred_fn = ann_predict_cached
    else:

        def pred_fn(xl, xm):
            return line_service.predict_for_staffing(line_id, xl, xm)

    try:
        ga_res = optimize(cfg, target_yield, ann_predict_fn=pred_fn, seed=0, pop_size=200, ngen=40)
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"GA failed: {e}")

    xl = list(ga_res["xl"])
    xm = list(ga_res["xm"])

    best_row = line_service.simulate_best_U1_for_target(line_id, xl, xm, target_yield)
    if best_row is None:
        raise HTTPException(status_code=500, detail="No feasible U1")

    gap = int(best_row.yield_ - target_yield)

    result = PlanResponse(
        line_id=line_id,
        target_yield=target_yield,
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
    line_service.save_latest_plan(line_id, result.model_dump())
    return result


@app.get("/lines/{line_id}/plan/latest")
def get_latest_plan(line_id: str):
    try:
        line_service.load_config(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=404, detail="Line not found")
    plan = line_service.load_latest_plan(line_id)
    if plan is None:
        raise HTTPException(status_code=404, detail="No plan yet")
    return plan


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


# ========== Forecasting Endpoints ==========

@app.post("/lines/{line_id}/demand/upload")
async def upload_demand(line_id: str, file: UploadFile = File(...)):
    try:
        line_service.load_config(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=404, detail="Line not found")
    try:
        content = await file.read()
        df_raw = parse_csv_buffer(content)
    except Exception as e:
        raise HTTPException(status_code=400, detail=f"CSV parse failed: {e}")

    if len(df_raw) < 5:
        raise HTTPException(status_code=400, detail=f"Need at least 5 rows, got {len(df_raw)}")

    try:
        df_cal, cal_info = reconstruct_calendar(df_raw)
        df_clean, n_imputed = handle_missing(df_cal)
        splits = split_temporal(df_clean, train_ratio=0.6, val_ratio=0.2)
        _, scaler, norm_info = normalize_train_only(splits)
        pi_day = compute_pi_day(splits["train"])
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"Preprocess failed: {e}")

    fdir = get_forecast_dir(line_id)
    # save raw and cleaned
    df_raw.to_csv(fdir / "dataset_raw.csv", index=False)
    df_clean.to_csv(fdir / "dataset_cleaned.csv", index=False)
    (fdir / "normalizer.json").write_text(json.dumps(norm_info, indent=2))
    (fdir / "pi_day.json").write_text(json.dumps(pi_day, indent=2))

    warnings_list = []
    if len(df_clean) < 50:
        warnings_list.append(f"Short series N={len(df_clean)} <50, LSTM may overfit, use simple ARIMA")
    if cal_info["n_missing"] > len(df_clean) * 0.2:
        warnings_list.append(f"High missing rate {cal_info['n_missing']}/{len(df_clean)}")

    report = PreprocessReport(
        line_id=line_id,
        n_original=cal_info["n_original"],
        n_after_calendar=cal_info["n_after_calendar"],
        n_missing=cal_info["n_missing"],
        n_zero=int(df_cal["is_zero"].sum()) if "is_zero" in df_cal.columns else 0,
        n_imputed=n_imputed,
        date_range_start=cal_info["start"],
        date_range_end=cal_info["end"],
        pi_day=pi_day,
        min_n_ok=len(df_clean) >= 50,
        warnings=warnings_list,
        train_split={"train": len(splits["train"]), "val": len(splits["val"]), "test": len(splits["test"])},
    )
    return report


@app.post("/lines/{line_id}/forecast/train")
def train_forecast_endpoint(line_id: str, req: ForecastTrainRequest):
    try:
        line_service.load_config(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=404, detail="Line not found")
    fdir = get_forecast_dir(line_id)
    if not (fdir / "dataset_cleaned.csv").exists():
        raise HTTPException(status_code=400, detail="No cleaned dataset, upload CSV first via POST /demand/upload")
    try:
        result = train_forecast(
            line_id,
            horizon=req.horizon,
            pmax=req.pmax,
            qmax=req.qmax,
            lstm_window=req.lstm_window,
            n_layers=req.n_layers,
            train_split=req.train_split,
            seed=req.seed,
        )
    except FileNotFoundError as e:
        raise HTTPException(status_code=400, detail=str(e))
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"Forecast training failed: {e}")
    return result


@app.post("/lines/{line_id}/forecast/predict")
def predict_forecast_endpoint(line_id: str, req: ForecastPredictRequest):
    try:
        line_service.load_config(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=404, detail="Line not found")
    try:
        result = predict_forecast(line_id, horizon=req.horizon)
    except FileNotFoundError as e:
        raise HTTPException(status_code=400, detail=str(e))
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"Predict failed: {e}")
    return result


@app.post("/lines/{line_id}/forecast/to-target")
def to_target_endpoint(line_id: str, req: ForecastToTargetRequest):
    try:
        line_service.load_config(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=404, detail="Line not found")
    try:
        result = forecast_to_target(
            line_id, S=req.S, I=req.I, batch=req.batch, alpha=req.alpha, use_ensemble=req.use_ensemble, horizon=req.horizon, weekly=req.weekly
        )
    except FileNotFoundError as e:
        raise HTTPException(status_code=400, detail=str(e))
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"To-target failed: {e}")
    return result


@app.get("/lines/{line_id}/forecast/metrics")
def get_forecast_metrics(line_id: str):
    fdir = get_forecast_dir(line_id)
    if not (fdir / "metrics.json").exists():
        raise HTTPException(status_code=404, detail="No forecast metrics, train first")
    try:
        data = json.loads((fdir / "metrics.json").read_text())
        if (fdir / "ensemble_weights.json").exists():
            data["ensemble_weights"] = json.loads((fdir / "ensemble_weights.json").read_text())
        if (fdir / "forecasts.json").exists():
            data["forecasts"] = json.loads((fdir / "forecasts.json").read_text())
        return data
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"Read metrics failed: {e}")


@app.get("/lines/{line_id}/demand/series", response_model=DemandSeriesResponse)
def get_demand_series(line_id: str, weeks: int = Query(12, ge=1, le=52)):
    """Read-only dashboard series: last N weeks of actuals + saved forecast tail.

    Never trains. Missing dataset/forecast are reported through flags, not errors.
    """
    try:
        line_service.load_config(line_id)
    except FileNotFoundError:
        raise HTTPException(status_code=404, detail="Line not found")

    fdir = line_service.DATA_DIR / line_id / "forecast"
    cleaned_path = fdir / "dataset_cleaned.csv"
    if not cleaned_path.exists():
        return DemandSeriesResponse(line_id=line_id, weeks=weeks, dataset_exists=False, forecast_exists=False)

    df_clean = pd.read_csv(cleaned_path, parse_dates=["date"])
    forecasts = None
    forecasts_path = fdir / "forecasts.json"
    if forecasts_path.exists():
        forecasts = json.loads(forecasts_path.read_text())

    data = forecast_service.build_demand_series(df_clean, forecasts, weeks=weeks, line_id=line_id)
    return DemandSeriesResponse(**data)


@app.get("/lines/{line_id}/forecast/history")
def get_forecast_history(line_id: str):
    fdir = get_forecast_dir(line_id)
    if not fdir.exists():
        raise HTTPException(status_code=404, detail="No forecast dir")
    files = list(fdir.glob("*.json"))
    return {"line_id": line_id, "files": [f.name for f in files], "forecast_exists": (fdir / "forecasts.json").exists()}
