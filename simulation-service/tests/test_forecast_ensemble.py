import numpy as np
from app.forecasting.ensemble import inverse_error_weights, min_variance_weights, combine, evaluate_ensemble


def test_inverse_weights_example():
    # illustration MAE 8 vs 12 -> wA 0.6
    errors = {"A": 8.0, "L": 12.0}
    w = inverse_error_weights(errors)
    assert abs(w["A"] - 0.6) < 1e-6
    assert abs(w["L"] - 0.4) < 1e-6


def test_min_var_clip():
    residA = np.array([1, 2, 3, 4, 5, 6, 7, 8, 9, 10], dtype=float)
    residL = np.array([1, 2, 3, 4, 5, 6, 7, 8, 9, 10], dtype=float)  # perfectly correlated
    wA, wL, varA, varL, cov = min_variance_weights(residA, residL)
    # high cov -> benefit small, but clipped [0,1]
    assert 0.0 <= wA <= 1.0
    assert 0.0 <= wL <= 1.0
    assert abs(wA + wL - 1.0) < 1e-9


def test_combine():
    YA = np.array([620.0])
    YL = np.array([700.0])
    Y = combine(YA, YL, 0.6, 0.4)
    assert abs(Y[0] - 652.0) < 1e-6


def test_evaluate_best():
    Y_true = np.array([10, 12, 11, 13], dtype=float)
    YA = np.array([10.5, 11.8, 11.2, 12.9], dtype=float)  # closer
    YL = np.array([12, 14, 13, 15], dtype=float)  # worse
    res = evaluate_ensemble(YA, YL, Y_true)
    assert res["method"] in ("equal", "inverse_error", "min_variance")
    assert 0.0 <= res["wA"] <= 1.0
