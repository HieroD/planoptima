"""Thin wrapper for forecasting service for import consistency."""
from app.forecasting.service import (
    build_demand_series,
    get_forecast_dir,
    train_forecast,
    predict_forecast,
    to_target,
)
