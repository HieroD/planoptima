"""ARIMA model - SARIMAX, ADF/KPSS, grid search AIC/BIC.
Context7 best practice: enforce_invertibility=False, adfuller, kpss.
"""
from __future__ import annotations
import warnings
from typing import Dict, Tuple, List, Optional
import numpy as np
import pandas as pd

try:
    from statsmodels.tsa.stattools import adfuller, kpss, acf, pacf
    from statsmodels.tsa.statespace.sarimax import SARIMAX
    from statsmodels.stats.diagnostic import acorr_ljungbox
    HAS_STATSMODELS = True
except ImportError:
    HAS_STATSMODELS = False


def require_statsmodels():
    if not HAS_STATSMODELS:
        raise ImportError("statsmodels not installed, install requirements.txt")


def adf_test(series: np.ndarray) -> Dict:
    require_statsmodels()
    series = np.asarray(series, dtype=float)
    with warnings.catch_warnings():
        warnings.simplefilter("ignore")
        result = adfuller(series, autolag="AIC")
    return {
        "statistic": float(result[0]),
        "pvalue": float(result[1]),
        "lags": int(result[2]),
        "nobs": int(result[3]),
        "critical": {k: float(v) for k, v in result[4].items()},
    }


def kpss_test(series: np.ndarray, regression="c") -> Dict:
    require_statsmodels()
    series = np.asarray(series, dtype=float)
    with warnings.catch_warnings():
        warnings.simplefilter("ignore")
        try:
            stat, pval, lags, crit = kpss(series, regression=regression, nlags="auto")
            return {
                "statistic": float(stat),
                "pvalue": float(pval),
                "lags": int(lags),
                "critical": {k: float(v) for k, v in crit.items()},
                "regression": regression,
            }
        except Exception as e:
            # kpss can fail on short series
            return {"statistic": 0.0, "pvalue": 1.0, "lags": 0, "critical": {}, "error": str(e), "regression": regression}


def determine_d(series: np.ndarray, max_d: int = 1) -> int:
    """Cross verification ADF p<0.05 and KPSS p>0.05 => stationary d=0 else 1, cap max_d."""
    try:
        adf = adf_test(series)
        kpss_c = kpss_test(series, regression="c")
        adf_stationary = adf["pvalue"] < 0.05
        kpss_stationary = kpss_c["pvalue"] > 0.05
        if adf_stationary and kpss_stationary:
            return 0
        else:
            return min(1, max_d)
    except Exception:
        return min(1, max_d)


def grid_search_arima(train_series: np.ndarray, d: int, pmax: int = 3, qmax: int = 3) -> Tuple[Tuple[int, int, int], pd.DataFrame]:
    require_statsmodels()
    train_series = np.asarray(train_series, dtype=float)
    results = []
    best_aic = np.inf
    best_order = (0, d, 0)

    with warnings.catch_warnings():
        warnings.simplefilter("ignore")
        for p in range(pmax + 1):
            for q in range(qmax + 1):
                if p == 0 and q == 0:
                    continue
                try:
                    mod = SARIMAX(train_series, order=(p, d, q), enforce_invertibility=False, enforce_stationarity=False)
                    res = mod.fit(disp=False)
                    aic = float(res.aic)
                    bic = float(res.bic)
                    results.append({"p": p, "d": d, "q": q, "aic": aic, "bic": bic})
                    if aic < best_aic:
                        best_aic = aic
                        best_order = (p, d, q)
                except Exception:
                    results.append({"p": p, "d": d, "q": q, "aic": np.nan, "bic": np.nan})

    df = pd.DataFrame(results)
    # fallback if all NaN
    if df["aic"].isna().all():
        best_order = (1, d, 1)
    return best_order, df


def fit_best(train_series: np.ndarray, order: Tuple[int, int, int]):
    require_statsmodels()
    train_series = np.asarray(train_series, dtype=float)
    with warnings.catch_warnings():
        warnings.simplefilter("ignore")
        mod = SARIMAX(train_series, order=order, enforce_invertibility=False, enforce_stationarity=False)
        res = mod.fit(disp=False)
    return res


def forecast(res, steps: int):
    """Return mean, se, conf_int."""
    with warnings.catch_warnings():
        warnings.simplefilter("ignore")
        fc = res.get_forecast(steps=steps)
        mean = fc.predicted_mean
        se = fc.se_mean if hasattr(fc, "se_mean") else None
        conf = fc.conf_int(alpha=0.05)
    return {
        "mean": np.asarray(mean, dtype=float),
        "se": np.asarray(se, dtype=float) if se is not None else None,
        "conf_int": conf,
    }


def residual_diagnostics(res) -> Dict:
    require_statsmodels()
    resid = np.asarray(res.resid, dtype=float)
    # drop NaN
    resid_clean = resid[~np.isnan(resid)]
    lb = {}
    try:
        if len(resid_clean) > 10:
            lb_res = acorr_ljungbox(resid_clean, lags=[10], return_df=True)
            lb["lb_stat"] = float(lb_res["lb_stat"].iloc[0])
            lb["lb_pvalue"] = float(lb_res["lb_pvalue"].iloc[0])
    except Exception as e:
        lb["error"] = str(e)
    return {
        "mean": float(np.mean(resid_clean)) if len(resid_clean) > 0 else 0.0,
        "var": float(np.var(resid_clean)) if len(resid_clean) > 0 else 0.0,
        "n": len(resid_clean),
        "ljung_box": lb,
    }
