"""Metrics eq 2.40-2.47."""
from __future__ import annotations
import numpy as np
from typing import Optional, Tuple


def mae(y_true, y_pred) -> Optional[float]:
    y_true = np.asarray(y_true, dtype=float)
    y_pred = np.asarray(y_pred, dtype=float)
    if len(y_true) == 0:
        return None
    return float(np.mean(np.abs(y_true - y_pred)))


def rmse(y_true, y_pred) -> Optional[float]:
    y_true = np.asarray(y_true, dtype=float)
    y_pred = np.asarray(y_pred, dtype=float)
    if len(y_true) == 0:
        return None
    return float(np.sqrt(np.mean((y_true - y_pred) ** 2)))


def mape_conditional(y_true, y_pred) -> Tuple[Optional[float], float, int]:
    """Eq 2.42 MAPE conditional V+ = Dk>0, return value, coverage %, count."""
    y_true = np.asarray(y_true, dtype=float)
    y_pred = np.asarray(y_pred, dtype=float)
    mask = y_true > 0
    n_total = len(y_true)
    n_pos = int(mask.sum())
    if n_pos == 0:
        return None, 0.0, 0
    mape = float(np.mean(np.abs(y_true[mask] - y_pred[mask]) / y_true[mask]) * 100.0)
    coverage = float(n_pos / n_total * 100.0) if n_total > 0 else 0.0
    return mape, coverage, n_pos


def wape(y_true, y_pred) -> Optional[float]:
    """Eq 2.43 WAPE sum|e|/sum|D|*100, None if total zero."""
    y_true = np.asarray(y_true, dtype=float)
    y_pred = np.asarray(y_pred, dtype=float)
    denom = np.sum(np.abs(y_true))
    if denom < 1e-12:
        return None
    return float(np.sum(np.abs(y_true - y_pred)) / denom * 100.0)


def mase(y_true, y_pred, y_train, s: int = 7) -> Optional[float]:
    """Eq 2.44 MASE seasonal naive baseline."""
    y_true = np.asarray(y_true, dtype=float)
    y_pred = np.asarray(y_pred, dtype=float)
    y_train = np.asarray(y_train, dtype=float)
    if len(y_train) <= s:
        s = 1
    if len(y_train) <= s:
        return None
    naive_errors = np.abs(y_train[s:] - y_train[:-s])
    mean_naive = float(np.mean(naive_errors)) if len(naive_errors) > 0 else 0.0
    if mean_naive < 1e-12:
        # fallback s=1
        if s != 1:
            naive_errors1 = np.abs(y_train[1:] - y_train[:-1])
            mean_naive = float(np.mean(naive_errors1)) if len(naive_errors1) > 0 else 0.0
        if mean_naive < 1e-12:
            return None
    return float(np.mean(np.abs(y_true - y_pred)) / mean_naive)


def coverage_metric(actual, upper_bound) -> Optional[float]:
    """Eq 2.47 Coverage P(Dk <= Dhat+e) *100."""
    actual = np.asarray(actual, dtype=float)
    upper_bound = np.asarray(upper_bound, dtype=float)
    if len(actual) == 0:
        return None
    return float(np.mean(actual <= upper_bound) * 100.0)
