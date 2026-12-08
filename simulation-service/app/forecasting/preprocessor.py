"""Preprocessing - calendar reconstruction, train-only normalization.
Fixes dokumen.md Bab 3.4.1 vs 2.2.2: don't delete missing, reconstruct calendar.
"""
from __future__ import annotations
import warnings
from pathlib import Path
from typing import Dict, Tuple, List, Optional
import pandas as pd
import numpy as np
from sklearn.preprocessing import StandardScaler


def parse_csv_file(file_path: Path) -> pd.DataFrame:
    """Parse CSV with columns date,demand[,product_id,is_holiday]."""
    df = pd.read_csv(file_path)
    return _validate_and_parse_df(df)


def parse_csv_buffer(content: bytes) -> pd.DataFrame:
    import io
    df = pd.read_csv(io.BytesIO(content))
    return _validate_and_parse_df(df)


def _validate_and_parse_df(df: pd.DataFrame) -> pd.DataFrame:
    # Normalize column names lower
    df.columns = [c.strip().lower() for c in df.columns]
    if "date" not in df.columns:
        # try first col as date
        raise ValueError(f"CSV must have 'date' column, got {list(df.columns)}")
    if "demand" not in df.columns and "qty" not in df.columns and "sales" not in df.columns:
        raise ValueError(f"CSV must have 'demand' column, got {list(df.columns)}")
    # map alt names
    if "demand" not in df.columns:
        if "qty" in df.columns:
            df = df.rename(columns={"qty": "demand"})
        elif "sales" in df.columns:
            df = df.rename(columns={"sales": "demand"})

    df["date"] = pd.to_datetime(df["date"], errors="coerce")
    if df["date"].isna().any():
        raise ValueError("Some dates failed to parse")
    df["demand"] = pd.to_numeric(df["demand"], errors="coerce")
    df = df.sort_values("date").reset_index(drop=True)
    # dedup date keep last
    df = df.drop_duplicates(subset=["date"], keep="last")
    return df


def reconstruct_calendar(df: pd.DataFrame, freq: str = "D") -> Tuple[pd.DataFrame, Dict]:
    """Reindex to daily calendar, add flags is_missing, is_zero, is_weekend, is_holiday."""
    if df.empty:
        raise ValueError("Empty df")
    start = df["date"].min()
    end = df["date"].max()
    full_idx = pd.date_range(start, end, freq=freq)
    original_dates = set(df["date"])

    df_idx = df.set_index("date").reindex(full_idx)
    # flags
    df_idx["is_missing"] = df_idx["demand"].isna()
    # preserve original is_holiday if present
    if "is_holiday" not in df_idx.columns:
        df_idx["is_holiday"] = False
    else:
        df_idx["is_holiday"] = df_idx["is_holiday"].fillna(False).astype(bool)

    df_idx["is_zero"] = False
    df_idx["is_weekend"] = df_idx.index.weekday >= 5

    # for non-missing, check zero
    df_idx.loc[~df_idx["is_missing"], "is_zero"] = df_idx.loc[~df_idx["is_missing"], "demand"] == 0

    df_idx = df_idx.reset_index().rename(columns={"index": "date"})
    # keep product_id if exists
    info = {
        "start": str(start.date()),
        "end": str(end.date()),
        "n_original": len(original_dates),
        "n_after_calendar": len(df_idx),
        "n_missing": int(df_idx["is_missing"].sum()),
        "n_zero": int(df_idx["is_zero"].sum()),
    }
    return df_idx, info


def handle_missing(df: pd.DataFrame) -> Tuple[pd.DataFrame, int]:
    """Impute: ffill for ordinary missing, zero for holiday/weekend, keep flag stockout not needed for now.
    Returns df with demand filled, and n_imputed count.
    """
    df = df.copy()
    n_imputed = 0
    # iterative ffill for missing not holiday
    # First, fill holiday/weekend with 0 (if missing)
    mask_holiday_missing = df["is_missing"] & (df["is_holiday"] | df["is_weekend"])
    df.loc[mask_holiday_missing, "demand"] = 0
    n_imputed += int(mask_holiday_missing.sum())

    # Remaining missing: forward fill then backward fill 0
    mask_remaining_missing = df["is_missing"] & (~(df["is_holiday"] | df["is_weekend"]))
    # Need to sort by date already
    df["demand"] = df["demand"].ffill()
    # still NaN at beginning?
    still_missing = df["demand"].isna()
    df.loc[still_missing, "demand"] = 0
    n_imputed += int(mask_remaining_missing.sum())

    df["is_missing"] = False  # after impute we keep original info separately but demand filled
    # ensure float
    df["demand"] = df["demand"].astype(float)
    return df, n_imputed


def split_temporal(df: pd.DataFrame, train_ratio: float = 0.6, val_ratio: float = 0.2):
    """Chronological split no shuffle."""
    n = len(df)
    n_train = max(1, int(n * train_ratio))
    n_val = max(1, int(n * val_ratio))
    # ensure at least 1 test
    if n_train + n_val >= n:
        n_val = max(1, n - n_train - 1)
    n_test = n - n_train - n_val
    if n_test < 1:
        n_test = 1
        n_val = n - n_train - n_test

    train = df.iloc[:n_train].copy().reset_index(drop=True)
    val = df.iloc[n_train : n_train + n_val].copy().reset_index(drop=True)
    test = df.iloc[n_train + n_val :].copy().reset_index(drop=True)
    return {"train": train, "val": val, "test": test}


def normalize_train_only(splits: Dict[str, pd.DataFrame]) -> Tuple[Dict[str, np.ndarray], StandardScaler, Dict]:
    """StandardScaler fit on train demand only eq 2.6. Returns scaled arrays dict + scaler + info."""
    train_vals = splits["train"]["demand"].values.reshape(-1, 1).astype(float)
    if np.std(train_vals) < 1e-8:
        # constant series special handling
        mu = float(np.mean(train_vals))
        sigma = 1.0  # avoid div zero per eq 2.6 note
        scaler = StandardScaler()
        # manually set
        scaler.mean_ = np.array([mu])
        scaler.scale_ = np.array([sigma])
        scaler.var_ = np.array([1.0])
        scaler.n_features_in_ = 1
        # need to set n_samples etc for inverse compatibility
        scaler.n_samples_seen_ = len(train_vals)
    else:
        scaler = StandardScaler()
        scaler.fit(train_vals)

    scaled = {}
    for k, dframe in splits.items():
        vals = dframe["demand"].values.reshape(-1, 1).astype(float)
        s = scaler.transform(vals).flatten()
        scaled[k] = s

    mu = float(scaler.mean_[0])
    sigma = float(scaler.scale_[0])
    info = {"mu": mu, "sigma": sigma, "mean_": mu, "scale_": sigma}
    return scaled, scaler, info


def inverse_scale(arr: np.ndarray, scaler: StandardScaler) -> np.ndarray:
    """Inverse 1D guard."""
    arr = np.asarray(arr)
    original_shape = arr.shape
    if arr.ndim == 0:
        arr = arr.reshape(1, 1)
    elif arr.ndim == 1:
        arr = arr.reshape(-1, 1)
    inv = scaler.inverse_transform(arr)
    if len(original_shape) == 1:
        return inv.flatten()
    if original_shape == ():
        return inv.flatten()[0]
    return inv.reshape(original_shape)


def compute_pi_day(train_df: pd.DataFrame) -> Dict[str, float]:
    """Proportion per weekday from train operational days eq 2.39, sum=1."""
    # exclude holiday flagged as non-operational if is_holiday True and demand 0? Use operational = not (is_holiday and is_weekend?) Actually holiday non-op even if demand 0 we include? Use operational = not is_holiday and not is_weekend? But per spec include only operational.
    # Better: use all train days with demand >0 or not holiday? For simplicity, use all non-holiday days if present else all.
    df = train_df.copy()
    # if is_holiday column exists, exclude holiday from pi_day calc
    if "is_holiday" in df.columns:
        op = df[~df["is_holiday"]]
    else:
        op = df
    if len(op) == 0:
        op = df

    # weekday 0=Mon
    weekday_means = {}
    for wd in range(7):
        wd_data = op[pd.to_datetime(op["date"]).dt.weekday == wd]["demand"]
        weekday_means[wd] = float(wd_data.mean()) if len(wd_data) > 0 else 0.0

    total = sum(weekday_means.values())
    if total < 1e-8:
        # equal distribution
        pi = {str(wd): 1.0 / 7.0 for wd in range(7)}
    else:
        pi = {str(wd): weekday_means[wd] / total for wd in range(7)}
    return pi


def aggregate_weekly(df: pd.DataFrame) -> pd.DataFrame:
    """Aggregate daily to weekly sum for Figma toggle 12/24 minggu."""
    df = df.copy()
    df["date"] = pd.to_datetime(df["date"])
    df = df.set_index("date").resample("W-MON").agg({"demand": "sum"}).reset_index()
    return df
