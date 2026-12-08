"""Ensemble eq 2.20-2.24."""
from __future__ import annotations
import numpy as np
from typing import Dict, Tuple
from .metrics import mae as mae_metric


def inverse_error_weights(errors: Dict[str, float], eps: float = 1e-8) -> Dict[str, float]:
    """wi = (1/Ei + eps)/sum(1/Ej + eps) eq 2.22."""
    # filter None
    filtered = {k: v for k, v in errors.items() if v is not None and v > 0}
    if not filtered:
        n = len(errors)
        if n == 0:
            return {}
        return {k: 1.0 / n for k in errors}
    inv = {k: 1.0 / (v + eps) for k, v in filtered.items()}
    total = sum(inv.values())
    weights = {k: inv[k] / total for k in inv}
    # for keys missing (None error), weight 0
    for k in errors:
        if k not in weights:
            weights[k] = 0.0
    # renormalize to include missing zero? Keep sum 1 for present only; set missing 0
    s = sum(weights.values())
    if s > 0:
        weights = {k: v / s for k, v in weights.items()}
    return weights


def min_variance_weights(residA: np.ndarray, residL: np.ndarray) -> Tuple[float, float, float, float, float]:
    """Eq 2.24 min-var omegaA = clip((varL - cov)/(varA+varL-2cov),0,1). Returns wA,wL,varA,varL,cov."""
    residA = np.asarray(residA, dtype=float).flatten()
    residL = np.asarray(residL, dtype=float).flatten()
    n = min(len(residA), len(residL))
    if n < 2:
        return 0.5, 0.5, 0.0, 0.0, 0.0
    residA = residA[:n]
    residL = residL[:n]
    varA = float(np.var(residA))
    varL = float(np.var(residL))
    cov = float(np.cov(residA, residL, bias=True)[0, 1]) if n > 1 else 0.0
    denom = varA + varL - 2 * cov
    if abs(denom) < 1e-12 or n < 10:
        # unstable fallback equal
        return 0.5, 0.5, varA, varL, cov
    wA = (varL - cov) / denom
    wA = float(np.clip(wA, 0.0, 1.0))
    wL = 1.0 - wA
    return wA, wL, varA, varL, cov


def combine(YA: np.ndarray, YL: np.ndarray, wA: float, wL: float) -> np.ndarray:
    """Eq 2.20 Y_ens = wA*YA + wL*YL."""
    YA = np.asarray(YA, dtype=float)
    YL = np.asarray(YL, dtype=float)
    return wA * YA + wL * YL


def evaluate_ensemble(YA_val, YL_val, Y_true):
    """Try equal, inverse, min-var, pick best by MAE val."""
    YA_val = np.asarray(YA_val, dtype=float)
    YL_val = np.asarray(YL_val, dtype=float)
    Y_true = np.asarray(Y_true, dtype=float)

    mae_A = mae_metric(Y_true, YA_val)
    mae_L = mae_metric(Y_true, YL_val)

    # equal
    Y_eq = combine(YA_val, YL_val, 0.5, 0.5)
    mae_eq = mae_metric(Y_true, Y_eq)

    # inverse
    errors = {"A": mae_A, "L": mae_L}
    inv_w = inverse_error_weights(errors)
    wA_inv = inv_w.get("A", 0.5)
    wL_inv = inv_w.get("L", 0.5)
    Y_inv = combine(YA_val, YL_val, wA_inv, wL_inv)
    mae_inv = mae_metric(Y_true, Y_inv)

    # min-var
    residA = Y_true - YA_val
    residL = Y_true - YL_val
    wA_mv, wL_mv, varA, varL, cov = min_variance_weights(residA, residL)
    Y_mv = combine(YA_val, YL_val, wA_mv, wL_mv)
    mae_mv = mae_metric(Y_true, Y_mv)

    best_method = "equal"
    best_mae = mae_eq
    best_wA, best_wL = 0.5, 0.5

    if mae_inv is not None and (best_mae is None or mae_inv < best_mae):
        best_mae = mae_inv
        best_method = "inverse_error"
        best_wA, best_wL = wA_inv, wL_inv

    if mae_mv is not None and (best_mae is None or mae_mv < best_mae):
        best_mae = mae_mv
        best_method = "min_variance"
        best_wA, best_wL = wA_mv, wL_mv

    # also consider individual if ensemble worse? But ensemble should at least pick equal.
    return {
        "method": best_method,
        "wA": best_wA,
        "wL": best_wL,
        "varA": varA,
        "varL": varL,
        "cov": cov,
        "E_A": mae_A,
        "E_L": mae_L,
        "mae_equal": mae_eq,
        "mae_inverse": mae_inv,
        "mae_minvar": mae_mv,
        "best_mae": best_mae,
    }
