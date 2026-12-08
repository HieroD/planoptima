import numpy as np
import pytest
from app.forecasting.arima_model import determine_d, grid_search_arima, fit_best, forecast

pytestmark = pytest.mark.skipif(False, reason="always run if statsmodels installed")


def test_determine_d_stationary():
    # stationary series: constant + small noise
    np.random.seed(0)
    series = np.random.normal(10, 0.5, size=30)
    d = determine_d(series)
    assert d in (0, 1)


def test_grid_search_bounds():
    np.random.seed(1)
    # trending series to need d=1
    series = np.cumsum(np.random.normal(0, 1, size=40)) + 10
    best_order, df = grid_search_arima(series, d=1, pmax=2, qmax=2)
    assert best_order[1] == 1
    assert best_order[0] <= 2
    assert best_order[2] <= 2
    assert len(df) == 8  # (0..2,0..2) minus (0,0)


def test_forecast_shape():
    series = np.random.normal(100, 5, size=30)
    order = (1, 0, 1)
    res = fit_best(series, order)
    fc = forecast(res, steps=7)
    assert len(fc["mean"]) == 7
