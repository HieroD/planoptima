"""Forecasting service orchestration."""
from __future__ import annotations
import json
import joblib
from pathlib import Path
from typing import Dict, List, Optional, Tuple
import numpy as np
import pandas as pd
import warnings

from app.services import line_service
from app.forecasting.preprocessor import (
    parse_csv_file,
    parse_csv_buffer,
    reconstruct_calendar,
    handle_missing,
    split_temporal,
    normalize_train_only,
    inverse_scale,
    compute_pi_day,
)
from app.forecasting.arima_model import (
    determine_d,
    grid_search_arima,
    fit_best,
    forecast as arima_forecast,
    residual_diagnostics,
    adf_test,
    kpss_test,
)
from app.forecasting.lstm_model import (
    WindowGenerator,
    build_lstm,
    compile_and_fit,
    HAS_TF,
    create_sliding_windows,
    train_mlp_fallback,
    predict_mlp_fallback,
)
from app.forecasting.metrics import mae, rmse, mape_conditional, wape, mase, coverage_metric
from app.forecasting.ensemble import evaluate_ensemble, combine, inverse_error_weights, min_variance_weights
from app.forecasting.converter import compute_e_alpha, to_target_deterministic, to_target_risk, disaggregate_weekly_to_daily


def get_forecast_dir(line_id: str) -> Path:
    base = line_service.DATA_DIR / line_id / "forecast"
    base.mkdir(parents=True, exist_ok=True)
    return base


def build_demand_series(
    df_clean: pd.DataFrame,
    forecasts: Optional[Dict],
    weeks: int = 12,
    line_id: str = "",
) -> Dict:
    """Build the dashboard's read-only daily actual + saved-forecast series.

    Does not retrain. Actuals are the last ``weeks * 7`` daily rows; the forecast
    tail is whatever horizon is already saved in ``forecasts.json``.
    """
    weeks = max(1, int(weeks))
    df = df_clean.copy()
    df["date"] = pd.to_datetime(df["date"])
    df = df.sort_values("date").drop_duplicates(subset=["date"], keep="last")
    df = df.tail(weeks * 7)

    actual_dates = [d.strftime("%Y-%m-%d") for d in df["date"]]
    actual_values = [float(v) for v in df["demand"]]

    forecast_values: List[float] = []
    forecast_dates: List[str] = []
    e_alpha = 0.0
    if forecasts:
        e_alpha = float(forecasts.get("e_alpha", 0.0) or 0.0)
        y_values = forecasts.get("y_ensemble") or []
        raw_dates = forecasts.get("dates") or []
        existing = set(actual_dates)
        for date_str, value in zip(raw_dates, y_values):
            if date_str in existing:
                continue
            forecast_dates.append(str(date_str))
            forecast_values.append(float(value))

    has_forecast = bool(forecast_values)
    dates = actual_dates + forecast_dates
    actual = actual_values + [None] * len(forecast_dates)
    forecast = [None] * len(actual_values) + (forecast_values if has_forecast else [])
    lower = [None] * len(actual_values) + (
        [float(max(0.0, value - e_alpha)) for value in forecast_values] if has_forecast else []
    )
    upper = [None] * len(actual_values) + (
        [float(value + e_alpha) for value in forecast_values] if has_forecast else []
    )

    return {
        "line_id": line_id,
        "weeks": weeks,
        "dataset_exists": True,
        "forecast_exists": has_forecast,
        "forecast_horizon": len(forecast_values),
        "e_alpha": e_alpha,
        "dates": dates,
        "actual": actual,
        "forecast": forecast,
        "lower": lower,
        "upper": upper,
    }


def save_dataset_artifacts(line_id: str, df_clean: pd.DataFrame, scaler, pi_day: Dict, residual_val=None):
    fdir = get_forecast_dir(line_id)
    df_clean.to_csv(fdir / "dataset_cleaned.csv", index=False)
    # normalizer
    import sklearn
    normalizer = {
        "mu": float(scaler.mean_[0]),
        "sigma": float(scaler.scale_[0]),
        "mean_": float(scaler.mean_[0]),
        "scale_": float(scaler.scale_[0]),
        "n_features_in": int(getattr(scaler, "n_features_in_", 1)),
    }
    (fdir / "normalizer.json").write_text(json.dumps(normalizer, indent=2))
    (fdir / "pi_day.json").write_text(json.dumps(pi_day, indent=2))
    if residual_val is not None:
        np.save(fdir / "residual_val.npy", np.asarray(residual_val))


def train_forecast(line_id: str, horizon: int = 7, pmax: int = 3, qmax: int = 3, lstm_window: int = 14, n_layers: int = 2, train_split: float = 0.6, seed: int = 0):
    # Load cleaned dataset? Expect dataset_cleaned exists from upload, else need to re-create
    fdir = get_forecast_dir(line_id)
    cleaned_path = fdir / "dataset_cleaned.csv"
    if not cleaned_path.exists():
        raise FileNotFoundError("No cleaned dataset, upload CSV first via /demand/upload")

    df_clean = pd.read_csv(cleaned_path, parse_dates=["date"])
    # split
    splits = split_temporal(df_clean, train_ratio=train_split, val_ratio=0.2)
    df_train = splits["train"]
    df_val = splits["val"]
    df_test = splits["test"]

    scaled, scaler, norm_info = normalize_train_only(splits)
    train_series = df_train["demand"].values.astype(float)
    val_series = df_val["demand"].values.astype(float)
    test_series = df_test["demand"].values.astype(float)
    train_scaled = scaled["train"]
    val_scaled = scaled["val"]
    test_scaled = scaled["test"]

    # pi_day from train
    pi_day = compute_pi_day(df_train)

    # ARIMA
    with warnings.catch_warnings():
        warnings.simplefilter("ignore")
        d = determine_d(train_series, max_d=1)
        best_order, grid_df = grid_search_arima(train_series, d=d, pmax=pmax, qmax=qmax)
        arima_res = fit_best(train_series, best_order)
        # forecast val horizon and full horizon
        fc_val = arima_forecast(arima_res, steps=len(val_series))
        y_arima_val = fc_val["mean"][: len(val_series)]
        fc_h = arima_forecast(arima_res, steps=horizon)
        y_arima_h = fc_h["mean"][:horizon]
        arima_diag = residual_diagnostics(arima_res)
        try:
            adf = adf_test(train_series)
            kpss_c = kpss_test(train_series, regression="c")
        except Exception as e:
            adf = {"error": str(e)}
            kpss_c = {"error": str(e)}

    # save arima
    joblib.dump(arima_res, fdir / "arima_model.pkl")
    (fdir / "arima_order.json").write_text(json.dumps({"p": best_order[0], "d": best_order[1], "q": best_order[2], "grid": grid_df.to_dict(orient="records")}, indent=2))
    (fdir / "arima_metrics.json").write_text(json.dumps({"diag": arima_diag, "adf": adf, "kpss": kpss_c}, indent=2))

    # LSTM or MLP fallback
    lstm_history = {}
    y_lstm_val = None
    y_lstm_h = None
    window_config = {"input_width": lstm_window, "label_width": horizon, "shift": horizon}

    if HAS_TF:
        try:
            import tensorflow as tf
            # need to prepare dataframes with demand column normalized for TF window
            # WindowGenerator expects df with columns, we provide scaled series as DataFrames
            train_df_scaled = pd.DataFrame({"demand": train_scaled})
            val_df_scaled = pd.DataFrame({"demand": val_scaled})
            test_df_scaled = pd.DataFrame({"demand": test_scaled})
            wg = WindowGenerator(input_width=lstm_window, label_width=horizon, shift=horizon, train_df=train_df_scaled, val_df=val_df_scaled, test_df=test_df_scaled, label_columns=["demand"])
            model = build_lstm(input_width=lstm_window, num_features=1, out_steps=horizon, n_layers=n_layers)
            hist = compile_and_fit(model, wg, patience=10, max_epochs=100, lr=0.02)
            lstm_history = {"loss": [float(x) for x in hist.history.get("loss", [])], "val_loss": [float(x) for x in hist.history.get("val_loss", [])]}

            # predict val: we need to predict val length? For simplicity, forecast val via recursive direct? Use val dataset to get predictions
            # For val evaluation: use last window of train to predict len(val) steps? But TF window predicts horizon steps at a time.
            # We'll evaluate by predicting next horizon from train tail, then compare to first horizon of val.
            # For full val MAE, we can predict using sliding.
            # Simpler: use X_val windows to predict
            try:
                # get predictions for val set (multi-step) - evaluate on val dataset directly?
                # For metrics we want one-step horizon alignment: predict val set via model predictions on val windows?
                # We'll create predictions for val using make_dataset and aggregate mean error
                # Quick path: take val_df_scaled and predict next horizon from train tail + iterative? Let's do direct: predict from last train window
                last_train = train_scaled[-lstm_window:]
                # create dummy dataset to predict one step
                # Instead use model to predict val by iterating?
                # We'll predict val via sliding windows for evaluation: create windows for val
                X_val_windows, y_val_windows = create_sliding_windows(val_scaled, lstm_window, horizon)
                # But TF model expects 3D input
                if len(X_val_windows) > 0:
                    X_val_3d = X_val_windows.reshape(-1, lstm_window, 1)
                    pred_val_3d = model.predict(X_val_3d, verbose=0)
                    # pred shape (N, horizon, 1) -> take first sample's mean? For eval use first horizon errors averaged
                    # For ensemble we need y_lstm_val same length as val_series for MAE: we can take first horizon prediction per window? Simpler use first window's prediction
                    # Use mean over N? Let's take first window prediction
                    y_lstm_val_scaled = pred_val_3d[0, :, 0] if pred_val_3d.ndim == 3 else pred_val_3d[0]
                    # Ensure length matches val len? Truncate to min(len(val), horizon)
                    # For metrics, compare first horizon of val
                    y_lstm_val = inverse_scale(y_lstm_val_scaled[: len(val_series)], scaler)
                else:
                    y_lstm_val = inverse_scale(np.zeros(len(val_series)), scaler)
            except Exception as e:
                y_lstm_val = inverse_scale(np.zeros(len(val_series)), scaler)
                lstm_history["error_val_pred"] = str(e)

            # Horizon forecast from tail of all data? Use concatenated scaled train+val+test tail
            all_scaled = np.concatenate([train_scaled, val_scaled, test_scaled])
            last_window = all_scaled[-lstm_window:]
            # predict
            last_window_3d = last_window.reshape(1, lstm_window, 1)
            pred_h_3d = model.predict(last_window_3d, verbose=0)
            y_lstm_h_scaled = pred_h_3d[0, :, 0] if pred_h_3d.ndim == 3 else pred_h_3d[0]
            y_lstm_h = inverse_scale(y_lstm_h_scaled[:horizon], scaler)

            # save model
            model.save(fdir / "lstm_model.keras")
            (fdir / "lstm_history.json").write_text(json.dumps(lstm_history, indent=2))
            (fdir / "window_config.json").write_text(json.dumps(window_config, indent=2))

        except Exception as e:
            # fallback to MLP
            lstm_history["tf_error"] = str(e)
            mlp, mlp_info = train_mlp_fallback(train_scaled, val_scaled, input_width=lstm_window, out_steps=horizon, seed=seed)
            joblib.dump(mlp, fdir / "lstm_model_fallback.pkl")
            y_lstm_val_scaled = predict_mlp_fallback(mlp, train_scaled[-lstm_window:], len(val_series))
            y_lstm_val = inverse_scale(y_lstm_val_scaled[: len(val_series)], scaler)
            all_scaled = np.concatenate([train_scaled, val_scaled, test_scaled])
            y_lstm_h_scaled = predict_mlp_fallback(mlp, all_scaled[-lstm_window:], horizon)
            y_lstm_h = inverse_scale(y_lstm_h_scaled[:horizon], scaler)
            (fdir / "lstm_history.json").write_text(json.dumps({"fallback": "mlp", "info": mlp_info, "tf_error": lstm_history.get("tf_error")}, indent=2))
            (fdir / "window_config.json").write_text(json.dumps(window_config, indent=2))
    else:
        # MLP fallback
        mlp, mlp_info = train_mlp_fallback(train_scaled, val_scaled, input_width=lstm_window, out_steps=horizon, seed=seed)
        joblib.dump(mlp, fdir / "lstm_model_fallback.pkl")
        y_lstm_val_scaled = predict_mlp_fallback(mlp, train_scaled[-lstm_window:], len(val_series))
        y_lstm_val = inverse_scale(y_lstm_val_scaled[: len(val_series)], scaler)
        all_scaled = np.concatenate([train_scaled, val_scaled, test_scaled])
        y_lstm_h_scaled = predict_mlp_fallback(mlp, all_scaled[-lstm_window:], horizon)
        y_lstm_h = inverse_scale(y_lstm_h_scaled[:horizon], scaler)
        (fdir / "lstm_history.json").write_text(json.dumps({"fallback": "mlp", "info": mlp_info}, indent=2))
        (fdir / "window_config.json").write_text(json.dumps(window_config, indent=2))

    # Ensure y_arima_val and y_lstm_val length = len(val_series) for metrics
    def pad_or_trim(arr, target_len):
        arr = np.asarray(arr, dtype=float).flatten()
        if len(arr) == 0:
            return np.zeros(target_len)
        if len(arr) < target_len:
            # repeat last
            return np.concatenate([arr, np.full(target_len - len(arr), arr[-1])])
        return arr[:target_len]

    y_arima_val = pad_or_trim(y_arima_val, len(val_series))
    y_lstm_val = pad_or_trim(y_lstm_val, len(val_series))

    # Metrics ARIMA vs val, LSTM vs val
    def compute_all_metrics(y_true, y_pred, y_train):
        from app.forecasting.metrics import mae, rmse, mape_conditional, wape, mase
        mape_val, mape_cov, _ = mape_conditional(y_true, y_pred)
        return {
            "mae": mae(y_true, y_pred),
            "rmse": rmse(y_true, y_pred),
            "mape_conditional": mape_val,
            "mape_coverage": mape_cov,
            "wape": wape(y_true, y_pred),
            "mase": mase(y_true, y_pred, y_train, s=7),
        }

    metrics_arima = compute_all_metrics(val_series, y_arima_val, train_series)
    metrics_lstm = compute_all_metrics(val_series, y_lstm_val, train_series)

    # Ensemble evaluation
    eval_res = evaluate_ensemble(y_arima_val, y_lstm_val, val_series)
    wA = eval_res["wA"]
    wL = eval_res["wL"]
    # ensemble val
    y_ens_val = combine(y_arima_val, y_lstm_val, wA, wL)
    metrics_ens = compute_all_metrics(val_series, y_ens_val, train_series)

    # Residual for e_alpha
    resid_ens_val = val_series - y_ens_val
    e_alpha = compute_e_alpha(resid_ens_val, alpha=0.9)

    # Horizon ensemble
    y_ens_h = combine(y_arima_h, y_lstm_h, wA, wL)

    # Save artifacts
    (fdir / "ensemble_weights.json").write_text(json.dumps({
        "wA": wA, "wL": wL, "method": eval_res["method"], "varA": eval_res["varA"], "varL": eval_res["varL"], "cov": eval_res["cov"],
        "E_A": eval_res["E_A"], "E_L": eval_res["E_L"], "mae_equal": eval_res["mae_equal"], "mae_inverse": eval_res["mae_inverse"], "mae_minvar": eval_res["mae_minvar"]
    }, indent=2))

    all_metrics = {"arima": metrics_arima, "lstm": metrics_lstm, "ensemble": metrics_ens}
    (fdir / "metrics.json").write_text(json.dumps(all_metrics, indent=2))

    # Forecasts
    # dates for horizon from last date +1..horizon
    last_date = pd.to_datetime(df_clean["date"].max())
    future_dates = [(last_date + pd.Timedelta(days=i+1)).strftime("%Y-%m-%d") for i in range(horizon)]

    forecasts = {
        "line_id": line_id,
        "horizon": horizon,
        "dates": future_dates,
        "y_arima": [float(x) for x in y_arima_h],
        "y_lstm": [float(x) for x in y_lstm_h],
        "y_ensemble": [float(x) for x in y_ens_h],
        "e_alpha": float(e_alpha),
    }
    (fdir / "forecasts.json").write_text(json.dumps(forecasts, indent=2))
    np.save(fdir / "residual_val.npy", resid_ens_val)

    # save dataset artifacts again
    save_dataset_artifacts(line_id, df_clean, scaler, pi_day, residual_val=resid_ens_val)

    return {
        "line_id": line_id,
        "horizon": horizon,
        "arima_order": {"p": best_order[0], "d": best_order[1], "q": best_order[2], "AIC": float(arima_res.aic), "BIC": float(arima_res.bic)},
        "metrics": all_metrics,
        "ensemble_weights": {"wA": wA, "wL": wL, "method": eval_res["method"]},
        "forecasts": forecasts,
        "artifacts": {"pi_day": pi_day, "e_alpha": float(e_alpha), "normalizer": {"mu": float(scaler.mean_[0]), "sigma": float(scaler.scale_[0])}},
    }


def predict_forecast(line_id: str, horizon: int = 7):
    fdir = get_forecast_dir(line_id)
    if not (fdir / "forecasts.json").exists():
        # if not trained at horizon, train? But require train
        raise FileNotFoundError("No forecasts, train first")
    # Load existing forecasts, but if horizon differs, retrain quick? For MVP, if horizon != saved horizon, re-train via train_forecast
    forecasts = json.loads((fdir / "forecasts.json").read_text())
    saved_horizon = forecasts.get("horizon", 0)
    if saved_horizon != horizon:
        # re-train with same other params from window_config if exists
        config = {}
        if (fdir / "window_config.json").exists():
            try:
                wc = json.loads((fdir / "window_config.json").read_text())
                config["lstm_window"] = wc.get("input_width", 14)
            except:
                pass
        result = train_forecast(line_id, horizon=horizon, lstm_window=config.get("lstm_window", 14))
        forecasts = result["forecasts"]
    # Load ensemble weights and metrics
    ensemble_weights = {}
    metrics = {}
    if (fdir / "ensemble_weights.json").exists():
        ensemble_weights = json.loads((fdir / "ensemble_weights.json").read_text())
    if (fdir / "metrics.json").exists():
        metrics = json.loads((fdir / "metrics.json").read_text())
    pi_day = {}
    if (fdir / "pi_day.json").exists():
        pi_day = json.loads((fdir / "pi_day.json").read_text())

    return {
        "line_id": line_id,
        "horizon": horizon,
        "dates": forecasts["dates"][:horizon],
        "y_arima": forecasts["y_arima"][:horizon],
        "y_lstm": forecasts["y_lstm"][:horizon],
        "y_ensemble": forecasts["y_ensemble"][:horizon],
        "weights": ensemble_weights,
        "metrics": metrics,
        "pi_day": pi_day,
        "e_alpha": forecasts.get("e_alpha", 0.0),
    }


def to_target(line_id: str, S: float = 0, I: float = 0, batch: int = None, alpha: float = 0.9, use_ensemble: bool = True, horizon: int = 7, weekly: bool = False):
    fdir = get_forecast_dir(line_id)
    forecasts = json.loads((fdir / "forecasts.json").read_text())
    pi_day = json.loads((fdir / "pi_day.json").read_text()) if (fdir / "pi_day.json").exists() else {}
    # e_alpha
    e_alpha_path = fdir / "residual_val.npy"
    if e_alpha_path.exists():
        resid = np.load(e_alpha_path)
        e_alpha = compute_e_alpha(resid, alpha=alpha)
    else:
        e_alpha = float(forecasts.get("e_alpha", 0.0))

    # Dhat = mean ensemble over horizon? For Q* we need single Dhat per period. Use sum over horizon for weekly? But eq 2.37 per period.
    # If weekly=False, Dhat = mean? Use sum? We'll use sum for horizon as total demand horizon, but also first day as deterministic example.
    # For simplicity, Dhat = sum ensemble if horizon >1 else first
    if weekly:
        # Dhat_week = sum ensemble
        Dhat_week = float(np.sum(forecasts["y_ensemble"][:horizon]))
        # then disaggregate
        daily = disaggregate_weekly_to_daily(Dhat_week, pi_day)
        # Q* per day sum?
        # For target total, use weekly total
        Dhat = Dhat_week
    else:
        Dhat = float(np.mean(forecasts["y_ensemble"][:horizon])) if horizon > 0 else 0.0
        # If horizon is total demand period, use sum? We'll use mean for daily target, but also provide sum option? Use sum if horizon >1 for total planning? Choose mean for daily Q*.
        # For backward compat with example 652, use first forecast as Dhat if horizon=1 else mean
        if horizon == 1:
            Dhat = float(forecasts["y_ensemble"][0])

    Q_det = to_target_deterministic(Dhat, S, I)
    Q_batch = to_target_risk(Dhat, e_alpha, I, batch)

    daily_breakdown = None
    if weekly and pi_day:
        # create daily breakdown list with Q per day
        daily_breakdown = []
        for wd_str, dhat_day in daily.items():
            q_day = to_target_risk(dhat_day, e_alpha / 7 if e_alpha else 0, 0, batch)  # approx split e_alpha
            daily_breakdown.append({"weekday": wd_str, "Dhat_day": dhat_day, "Q_star_day": q_day})

    return {
        "line_id": line_id,
        "Dhat": Dhat,
        "e_alpha": e_alpha,
        "Q_star_deterministic": Q_det,
        "Q_star_batch": Q_batch,
        "S": S,
        "I": I,
        "batch": batch,
        "alpha": alpha,
        "daily_breakdown": daily_breakdown,
        "pi_day": pi_day,
    }
