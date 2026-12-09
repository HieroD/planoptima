from __future__ import annotations
from typing import List, Literal, Optional, Dict
from pydantic import BaseModel, Field
from datetime import date


class HistoricalRow(BaseModel):
    date: str
    demand: float
    product_id: Optional[str] = None
    is_holiday: Optional[bool] = False


class PreprocessReport(BaseModel):
    line_id: str
    n_original: int
    n_after_calendar: int
    n_missing: int
    n_zero: int
    n_imputed: int
    date_range_start: str
    date_range_end: str
    pi_day: Dict[str, float]
    min_n_ok: bool
    warnings: List[str] = []
    train_split: Dict[str, int] = {}


class TrainRequest(BaseModel):
    horizon: int = Field(default=7, gt=0, le=365, description="Forecast horizon in days")
    pmax: int = Field(default=3, ge=0, le=6)
    qmax: int = Field(default=3, ge=0, le=6)
    lstm_window: int = Field(default=14, ge=2, le=365)
    n_layers: int = Field(default=2, ge=1, le=4)
    seed: int = Field(default=0)
    train_split: float = Field(default=0.6, gt=0, lt=1)


class PredictRequest(BaseModel):
    horizon: int = Field(default=7, gt=0, le=365)


class ToTargetRequest(BaseModel):
    S: float = Field(default=0, ge=0, description="Buffer stock")
    I: float = Field(default=0, ge=0, description="Sellable inventory")
    batch: Optional[int] = Field(default=None, ge=1, description="Batch size b")
    alpha: float = Field(default=0.9, gt=0, lt=1, description="Quantile for e_alpha")
    use_ensemble: bool = True
    weekly: bool = False
    horizon: int = Field(default=7, gt=0, le=365)


class ForecastMetrics(BaseModel):
    mae: Optional[float] = None
    rmse: Optional[float] = None
    mape_conditional: Optional[float] = None
    mape_coverage: Optional[float] = None
    wape: Optional[float] = None
    mase: Optional[float] = None
    coverage: Optional[float] = None


class AllMetrics(BaseModel):
    arima: ForecastMetrics = Field(default_factory=ForecastMetrics)
    lstm: ForecastMetrics = Field(default_factory=ForecastMetrics)
    ensemble: ForecastMetrics = Field(default_factory=ForecastMetrics)


class EnsembleWeights(BaseModel):
    wA: float
    wL: float
    method: str
    varA: Optional[float] = None
    varL: Optional[float] = None
    cov: Optional[float] = None
    E_A: Optional[float] = None
    E_L: Optional[float] = None


class ForecastsResponse(BaseModel):
    line_id: str
    horizon: int
    dates: List[str]
    y_arima: List[float]
    y_lstm: List[float]
    y_ensemble: List[float]
    weights: Optional[EnsembleWeights] = None
    metrics: Optional[AllMetrics] = None
    pi_day: Optional[Dict[str, float]] = None


class DemandSeriesResponse(BaseModel):
    line_id: str
    weeks: int
    dataset_exists: bool
    forecast_exists: bool
    forecast_horizon: int = 0
    e_alpha: float = 0.0
    dates: List[str] = []
    actual: List[Optional[float]] = []
    forecast: List[Optional[float]] = []
    lower: List[Optional[float]] = []
    upper: List[Optional[float]] = []


class ToTargetResponse(BaseModel):
    line_id: str
    Dhat: float
    e_alpha: float
    Q_star_deterministic: int
    Q_star_batch: int
    S: float
    I: float
    batch: Optional[int]
    alpha: float
    daily_breakdown: Optional[List[Dict]] = None
    pi_day: Optional[Dict[str, float]] = None


class TrainResponseForecast(BaseModel):
    line_id: str
    horizon: int
    arima_order: Dict
    metrics: AllMetrics
    ensemble_weights: EnsembleWeights
    forecasts: ForecastsResponse
    artifacts: Dict
