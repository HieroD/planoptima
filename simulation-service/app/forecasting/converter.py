"""Converter Q* eq 2.37-2.39."""
from __future__ import annotations
import math
import numpy as np
from typing import Dict, List, Optional


def to_target_deterministic(Dhat: float, S: float = 0, I: float = 0) -> int:
    """Q* = ceil(max(0, Dhat+S-I)) eq 2.37."""
    val = Dhat + S - I
    if val < 0:
        val = 0
    return int(math.ceil(val))


def to_target_risk(Dhat: float, e_alpha: float, I: float = 0, batch: Optional[int] = None) -> int:
    """Q* = b*ceil(max(0, Dhat+e - I)/b) eq 2.38."""
    val = Dhat + e_alpha - I
    if val < 0:
        val = 0
    if batch is None or batch <= 1:
        return int(math.ceil(val))
    b = batch
    return int(b * math.ceil(val / b))


def compute_e_alpha(residuals: np.ndarray, alpha: float = 0.9) -> float:
    """Quantile alpha of residuals D - Dhat on validation."""
    residuals = np.asarray(residuals, dtype=float)
    if len(residuals) == 0:
        return 0.0
    return float(np.quantile(residuals, alpha))


def compute_pi_day(train_df) -> Dict[str, float]:
    """Proxy to preprocessor compute_pi_day to keep converter independent."""
    from .preprocessor import compute_pi_day as _cpd
    return _cpd(train_df)


def disaggregate_weekly_to_daily(Dhat_week: float, pi_day: Dict[str, float]) -> Dict[str, float]:
    """Eq 2.39 Dhat_day = pi_day * Dhat_week."""
    result = {}
    for wd_str, prop in pi_day.items():
        try:
            wd = int(wd_str)
        except:
            continue
        result[wd_str] = float(Dhat_week * prop)
    return result
