from __future__ import annotations

import json
from datetime import datetime, timezone
from pathlib import Path
from typing import Tuple, List, Dict
import numpy as np
import joblib

from app.schemas.line import GrandConfig, TrainResponse
from app.simulation.generator import generate_dataset, rows_to_features_targets, simulate_one, all_feasible_staffings
from app.ml.trainer import train_paper_splits

BASE = Path(__file__).resolve().parents[2]
DATA_DIR = BASE / "data"


def _line_dir(line_id: str) -> Path:
    d = DATA_DIR / line_id
    d.mkdir(parents=True, exist_ok=True)
    return d


def save_config(line_id: str, cfg: GrandConfig):
    p = _line_dir(line_id) / "config.json"
    p.write_text(cfg.model_dump_json(indent=2))


def load_config(line_id: str) -> GrandConfig:
    p = _line_dir(line_id) / "config.json"
    if not p.exists():
        raise FileNotFoundError(f"Line {line_id} config not found")
    return GrandConfig.model_validate_json(p.read_text())


def save_latest_plan(line_id: str, plan: dict) -> dict:
    data = {**plan, "created_at": datetime.now(timezone.utc).isoformat()}
    p = _line_dir(line_id) / "plan_latest.json"
    p.write_text(json.dumps(data, indent=2))
    return data


def load_latest_plan(line_id: str) -> dict | None:
    p = _line_dir(line_id) / "plan_latest.json"
    if not p.exists():
        return None
    return json.loads(p.read_text())


def list_lines() -> List[str]:
    if not DATA_DIR.exists():
        return []
    return [d.name for d in DATA_DIR.iterdir() if d.is_dir() and (d / "config.json").exists()]


def train_line(line_id: str, seed: int = 0) -> TrainResponse:
    cfg = load_config(line_id)
    rows = generate_dataset(cfg, n_samples=cfg.train_n_samples, seed=seed)
    X, y = rows_to_features_targets(rows)

    pipelines_dict, split_metrics = train_paper_splits(X, y, splits=cfg.train_splits, seed=seed)

    ld = _line_dir(line_id)
    joblib.dump(pipelines_dict, ld / "model.joblib", compress=3)
    np.savetxt(ld / "training_features.csv", X, delimiter=",", fmt="%.6g")
    np.savetxt(ld / "training_targets.csv", y, delimiter=",", fmt="%.6g")

    # Precompute ANN predictions for all feasible staffings for fast GA
    staffs = all_feasible_staffings(cfg)
    if staffs:
        X_all = np.array([list(xl) + list(xm) for xl, xm in staffs], dtype=float)
        yp = pipelines_dict["yield"].predict(X_all)
        tp = pipelines_dict["toper"].predict(X_all)
        cp = pipelines_dict["cost"].predict(X_all)
        np.savez_compressed(ld / "ann_cache.npz", yp=yp, tp=tp, cp=cp)
        # also save mapping from index to staffing for quick lookup
        with open(ld / "staffings.json", "w") as f:
            json.dump([{"xl": list(xl), "xm": list(xm)} for xl, xm in staffs], f)

    from app.schemas.line import TrainResult

    results = []
    for m in split_metrics:
        per = {o.name: {"mse": o.mse, "mae": o.mae, "r2": o.r2, "best_params": o.best_params} for o in m.per_output}
        results.append(
            TrainResult(
                split=m.split,
                mse=m.mse,
                mae=m.mae,
                r2=m.r2,
                best_params={**m.best_params, "per_output": per},
            )
        )

    avg_mse = float(np.mean([r.mse for r in results])) if results else 0.0
    avg_mae = float(np.mean([r.mae for r in results])) if results else 0.0
    avg_r2 = float(np.mean([r.r2 for r in results])) if results else 0.0

    (ld / "metrics.json").write_text(
        json.dumps({"splits": [r.model_dump() for r in results], "avg_mse": avg_mse, "avg_mae": avg_mae, "avg_r2": avg_r2}, indent=2)
    )

    note = (
        "Approach B: per-output Pipeline(StandardScaler+MLPRegressor). Grid activation [tanh,relu] "
        "x hidden [100,200,(100,100)] x max_iter [100,150,200], learning_rate=adaptive only sgd. "
        "Dataset fixed U1 mid for learnability (paper Table 6 has no U1 column). "
        "GA fitness |Y-Ytarget|+1e-6*cost, binary chromosome, cxTwoPoint/mutFlipBit/selTournament, cached preds."
    )

    return TrainResponse(
        line_id=line_id, n_samples=len(rows), splits=results, avg_mse=avg_mse, avg_mae=avg_mae, avg_r2=avg_r2, note=note
    )


def load_model(line_id: str) -> Dict[str, any]:
    p = _line_dir(line_id) / "model.joblib"
    if not p.exists():
        raise FileNotFoundError(f"Model for line {line_id} not trained yet")
    return joblib.load(p)


def load_ann_cache(line_id: str):
    p = _line_dir(line_id) / "ann_cache.npz"
    if p.exists():
        d = np.load(p)
        return d["yp"], d["tp"], d["cp"]
    return None


def predict_for_staffing(line_id: str, xl: List[int], xm: List[int]) -> Tuple[float, float, float]:
    # Try cache first
    ld = _line_dir(line_id)
    cache_path = ld / "ann_cache.npz"
    staff_path = ld / "staffings.json"
    if cache_path.exists() and staff_path.exists():
        try:
            staffs = json.loads(staff_path.read_text())
            # find idx
            for idx, s in enumerate(staffs):
                if s["xl"] == list(xl) and s["xm"] == list(xm):
                    d = np.load(cache_path)
                    return float(d["yp"][idx]), float(d["tp"][idx]), float(d["cp"][idx])
        except Exception:
            pass
    models = load_model(line_id)
    feats = np.array([list(xl) + list(xm)], dtype=float)
    yp = float(models["yield"].predict(feats)[0])
    tp = float(models["toper"].predict(feats)[0])
    cp = float(models["cost"].predict(feats)[0])
    return yp, tp, cp


def simulate_best_U1_for_target(line_id: str, xl: List[int], xm: List[int], target: int):
    cfg = load_config(line_id)
    lo = max(100, cfg.Rmin // 5 * 5)
    hi = max(lo + 100, cfg.Rmax // 5 * 5)
    best = None
    best_gap = 10**9
    for U1 in range(lo, hi + 1, 5):
        r = simulate_one(cfg, xl, xm, U1)
        g = abs(r.yield_ - target)
        if g < best_gap:
            best_gap = g
            best = r
            if g == 0:
                break
    return best
