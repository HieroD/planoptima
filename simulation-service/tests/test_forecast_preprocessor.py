import pandas as pd
import numpy as np
from app.forecasting.preprocessor import (
    reconstruct_calendar,
    handle_missing,
    split_temporal,
    normalize_train_only,
    compute_pi_day,
    inverse_scale,
)
from sklearn.preprocessing import StandardScaler


def test_calendar_reconstruction():
    dates = pd.date_range("2025-01-01", periods=5, freq="2D")
    df = pd.DataFrame({"date": dates, "demand": [10, 20, 30, 40, 50]})
    df_cal, info = reconstruct_calendar(df)
    # 2-day gaps should become daily calendar 9 days? From Jan1 to Jan9 = 9 days inclusive (2D steps: 1,3,5,7,9)
    assert info["n_after_calendar"] == 9
    assert info["n_missing"] == 4  # missing days 2,4,6,8


def test_zero_vs_null():
    dates = pd.date_range("2025-01-01", periods=3, freq="D")
    df = pd.DataFrame({"date": dates, "demand": [10.0, 0.0, 20.0]})
    df_cal, _ = reconstruct_calendar(df)
    # zero detection
    assert df_cal["is_zero"].sum() == 1
    df_clean, n_imputed = handle_missing(df_cal)
    # no missing, so n_imputed 0 still zero preserved
    assert n_imputed == 0
    assert df_clean["demand"].iloc[1] == 0.0


def test_train_only_normalization_leakage():
    dates = pd.date_range("2025-01-01", periods=10, freq="D")
    demands = [10, 12, 11, 13, 100, 10, 11, 12, 11, 12]  # outlier in train if train includes index 4
    df = pd.DataFrame({"date": dates, "demand": demands})
    df_cal, _ = reconstruct_calendar(df)
    df_clean, _ = handle_missing(df_cal)
    splits = split_temporal(df_clean, train_ratio=0.6, val_ratio=0.2)
    scaled, scaler, info = normalize_train_only(splits)
    # scaler mean should be mean of train only, not full
    train_mean = splits["train"]["demand"].mean()
    assert abs(info["mu"] - train_mean) < 1e-6
    full_mean = df_clean["demand"].mean()
    assert abs(info["mu"] - full_mean) > 0.1  # should differ due to test set not having outlier? Actually train has outlier 100
    # inverse
    inv = inverse_scale(np.array([0.0]), scaler)
    assert isinstance(inv, np.ndarray)


def test_pi_day_sum_one():
    dates = pd.date_range("2025-01-01", periods=14, freq="D")
    df = pd.DataFrame({"date": dates, "demand": np.random.randint(5, 20, size=14).astype(float)})
    pi = compute_pi_day(df)
    total = sum(pi.values())
    assert abs(total - 1.0) < 1e-6
    assert len(pi) == 7


def test_constant_series_normalization():
    dates = pd.date_range("2025-01-01", periods=10, freq="D")
    df = pd.DataFrame({"date": dates, "demand": [5.0] * 10})
    splits = split_temporal(df, train_ratio=0.6, val_ratio=0.2)
    scaled, scaler, info = normalize_train_only(splits)
    # sigma 1 guard
    assert info["sigma"] == 1.0
