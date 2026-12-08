import numpy as np
from app.forecasting.metrics import mae, rmse, mape_conditional, wape, mase, coverage_metric


def test_mape_conditional_coverage():
    # Table 2.3 example
    actual = np.array([100, 120, 0, 80, 160], dtype=float)
    pred = np.array([90, 110, 10, 90, 150], dtype=float)
    mape_val, coverage, npos = mape_conditional(actual, pred)
    assert abs(mape_val - 9.27) < 0.2  # ~9.27% conditional
    assert coverage == 80.0
    assert npos == 4


def test_wape():
    actual = np.array([100, 120, 0, 80, 160], dtype=float)
    pred = np.array([90, 110, 10, 90, 150], dtype=float)
    w = wape(actual, pred)
    assert abs(w - 10.87) < 0.2


def test_wape_zero_total():
    assert wape(np.array([0, 0]), np.array([0, 0])) is None


def test_mase():
    train = np.array([10, 12, 11, 13, 12, 14, 13], dtype=float)
    true = np.array([15, 14], dtype=float)
    pred = np.array([14, 13], dtype=float)
    m = mase(true, pred, train, s=7)
    # if len train <= s fallback s=1
    assert m is not None
    assert m > 0


def test_coverage():
    actual = np.array([100, 200, 50], dtype=float)
    upper = np.array([110, 190, 60], dtype=float)
    cov = coverage_metric(actual, upper)
    assert abs(cov - 66.666) < 0.1
