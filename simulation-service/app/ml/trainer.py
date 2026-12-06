from __future__ import annotations

import itertools
import warnings
from dataclasses import dataclass
from typing import List, Tuple, Dict, Any

import numpy as np
from sklearn.pipeline import make_pipeline, Pipeline
from sklearn.preprocessing import StandardScaler
from sklearn.neural_network import MLPRegressor
from sklearn.model_selection import train_test_split
from sklearn.metrics import mean_squared_error, mean_absolute_error, r2_score


@dataclass
class OutputMetrics:
    name: str  # yield / toper / cost
    mse: float
    mae: float
    r2: float
    best_params: dict


@dataclass
class SplitMetrics:
    split: float
    mse: float  # avg over 3 outputs
    mae: float
    r2: float
    best_params: dict
    pipelines: Dict[str, Any]  # yield->Pipeline etc
    per_output: List[OutputMetrics]


def _train_single_output(
    X_tr, X_te, y_tr, y_te, seed: int
) -> Tuple[Pipeline, dict, float, float, float]:
    activations = ["tanh", "relu"]
    hidden_sizes = [(100,), (200,), (100, 100)]
    max_iters = [100, 150, 200]

    best_score = -1e99
    best_pipe = None
    best_params = {}
    best_triplet = (1e99, 1e99, -1e99)

    for act, hs, mi in itertools.product(activations, hidden_sizes, max_iters):
        if act == "tanh":
            solver = "sgd"
            lr = "adaptive"
        else:
            solver = "adam"
            lr = "constant"
        pipe = make_pipeline(
            StandardScaler(),
            MLPRegressor(
                hidden_layer_sizes=hs,
                activation=act,
                solver=solver,
                learning_rate=lr,
                max_iter=mi,
                random_state=seed,
            ),
        )
        with warnings.catch_warnings():
            warnings.simplefilter("ignore")
            pipe.fit(X_tr, y_tr)
        pred = pipe.predict(X_te)
        mse = mean_squared_error(y_te, pred)
        mae = mean_absolute_error(y_te, pred)
        r2 = r2_score(y_te, pred)
        if r2 > best_score:
            best_score = r2
            best_pipe = pipe
            best_params = {
                "activation": act,
                "hidden_layer_sizes": list(hs),
                "max_iter": mi,
                "solver": solver,
                "learning_rate": lr,
            }
            best_triplet = (mse, mae, r2)
    return best_pipe, best_params, best_triplet[0], best_triplet[1], best_triplet[2]


def train_for_split(
    X: np.ndarray,
    y: np.ndarray,  # (N,3)
    train_frac: float,
    seed: int = 0,
) -> SplitMetrics:
    X_train, X_test, y_train, y_test = train_test_split(
        X, y, train_size=train_frac, random_state=seed
    )
    # y columns: 0=yield 1=toper 2=cost
    names = ["yield", "toper", "cost"]
    pipelines: Dict[str, Pipeline] = {}
    per_out: List[OutputMetrics] = []
    best_overall_params = None

    for col_idx, name in enumerate(names):
        pipe, params, mse, mae, r2 = _train_single_output(
            X_train, X_test, y_train[:, col_idx], y_test[:, col_idx], seed=seed
        )
        pipelines[name] = pipe
        per_out.append(OutputMetrics(name=name, mse=float(mse), mae=float(mae), r2=float(r2), best_params=params))
        if name == "yield":
            best_overall_params = params

    # aggregated metrics
    avg_mse = float(np.mean([o.mse for o in per_out]))
    avg_mae = float(np.mean([o.mae for o in per_out]))
    avg_r2 = float(np.mean([o.r2 for o in per_out]))

    return SplitMetrics(
        split=train_frac,
        mse=avg_mse,
        mae=avg_mae,
        r2=avg_r2,
        best_params=best_overall_params or {},
        pipelines=pipelines,
        per_output=per_out,
    )


def train_paper_splits(
    X: np.ndarray,
    y: np.ndarray,
    splits: List[float] | None = None,
    seed: int = 0,
) -> Tuple[Dict[str, Pipeline], List[SplitMetrics]]:
    if splits is None:
        splits = [0.25, 0.5, 0.75]
    results: List[SplitMetrics] = []
    for frac in splits:
        m = train_for_split(X, y, frac, seed=seed)
        results.append(m)

    winning = max(results, key=lambda r: r.r2)
    # Build final pipelines on ALL data using winning hyperparams per output
    final: Dict[str, Pipeline] = {}
    names = ["yield", "toper", "cost"]
    for out_m in winning.per_output:
        hs = tuple(out_m.best_params["hidden_layer_sizes"])
        pipe = make_pipeline(
            StandardScaler(),
            MLPRegressor(
                hidden_layer_sizes=hs,
                activation=out_m.best_params["activation"],
                solver=out_m.best_params["solver"],
                learning_rate=out_m.best_params["learning_rate"],
                max_iter=max(out_m.best_params["max_iter"], 200),
                random_state=seed,
            ),
        )
        col = names.index(out_m.name)
        with warnings.catch_warnings():
            warnings.simplefilter("ignore")
            pipe.fit(X, y[:, col])
        final[out_m.name] = pipe

    return final, results
