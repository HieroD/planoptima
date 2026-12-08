import numpy as np
import pytest

try:
    import tensorflow as tf
    HAS_TF = True
except ImportError:
    HAS_TF = False

from app.forecasting.lstm_model import WindowGenerator, build_lstm, compile_and_fit, train_mlp_fallback, predict_mlp_fallback


@pytest.mark.skipif(not HAS_TF, reason="TF not installed")
def test_tf_window_generator_and_lstm():
    # synthetic sine 100 pts
    x = np.sin(np.linspace(0, 20, 100)).astype(np.float32)
    train = x[:60]
    val = x[60:80]
    test = x[80:]

    # need DataFrames for WindowGenerator
    import pandas as pd
    train_df = pd.DataFrame({"demand": train})
    val_df = pd.DataFrame({"demand": val})
    test_df = pd.DataFrame({"demand": test})

    wg = WindowGenerator(input_width=14, label_width=7, shift=7, train_df=train_df, val_df=val_df, test_df=test_df, label_columns=["demand"])
    model = build_lstm(input_width=14, num_features=1, out_steps=7, n_layers=2)
    hist = compile_and_fit(model, wg, patience=2, max_epochs=5, lr=0.02)
    assert "loss" in hist.history

    # predict
    ds = wg.val
    # take one batch predict
    for inputs, labels in ds.take(1):
        pred = model.predict(inputs, verbose=0)
        assert pred.shape[1] == 7


def test_mlp_fallback():
    # fallback should work without TF
    np.random.seed(0)
    series = np.sin(np.linspace(0, 10, 100)) * 10 + 100
    train = series[:60]
    val = series[60:80]
    mlp, info = train_mlp_fallback(train, val, input_width=14, out_steps=7, seed=0)
    assert mlp.n_features_in_ == 14
    pred = predict_mlp_fallback(mlp, train[-14:], steps=7)
    assert len(pred) == 7
