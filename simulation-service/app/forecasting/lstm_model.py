"""LSTM model - WindowGenerator pattern from TF docs, fallback MLP.
Context7 refs: WindowGenerator, multi_lstm Dense+Reshape, compile_and_fit early_stopping.
"""
from __future__ import annotations
import warnings
from typing import Dict, List, Tuple, Optional, Any
import numpy as np

HAS_TF = False
try:
    import tensorflow as tf
    HAS_TF = True
except ImportError:
    HAS_TF = False

from sklearn.neural_network import MLPRegressor
from sklearn.preprocessing import StandardScaler


def check_tf():
    if not HAS_TF:
        raise ImportError("tensorflow not installed")


class WindowGenerator:
    """Adapted from TF time_series tutorial."""
    def __init__(self, input_width, label_width, shift, train_df=None, val_df=None, test_df=None, label_columns=None):
        # Store raw data as numpy arrays if dataframes, else assume already arrays
        self.train_df = train_df
        self.val_df = val_df
        self.test_df = test_df
        self.label_columns = label_columns

        self.input_width = input_width
        self.label_width = label_width
        self.shift = shift
        self.total_window_size = input_width + shift
        self.input_slice = slice(0, input_width)
        self.input_indices = np.arange(self.total_window_size)[self.input_slice]
        self.label_start = self.total_window_size - self.label_width
        self.labels_slice = slice(self.label_start, None)
        self.label_indices = np.arange(self.total_window_size)[self.labels_slice]

    def __repr__(self):
        return "\n".join([
            f"Total window size: {self.total_window_size}",
            f"Input indices: {self.input_indices}",
            f"Label indices: {self.label_indices}",
            f"Label columns: {self.label_columns}",
        ])

    def _to_array(self, data):
        if hasattr(data, "values"):
            return np.array(data, dtype=np.float32)
        return np.array(data, dtype=np.float32).reshape(-1, 1) if np.asarray(data).ndim == 1 else np.array(data, dtype=np.float32)

    def make_dataset(self, data, shuffle=True, batch_size=32):
        check_tf()
        data_arr = self._to_array(data)
        # data shape (N, features)
        ds = tf.keras.utils.timeseries_dataset_from_array(
            data=data_arr,
            targets=None,
            sequence_length=self.total_window_size,
            sequence_stride=1,
            shuffle=shuffle,
            batch_size=batch_size,
        )
        ds = ds.map(self.split_window)
        return ds

    def split_window(self, features):
        check_tf()
        inputs = features[:, self.input_slice, :]
        labels = features[:, self.labels_slice, :]
        # if label_columns filtering needed but for univariate keep all
        if self.label_columns is not None:
            # assume single feature case; for simplicity keep last dim filtered if needed
            pass
        # set static shapes
        inputs.set_shape([None, self.input_width, None])
        labels.set_shape([None, self.label_width, None])
        return inputs, labels

    @property
    def train(self):
        return self.make_dataset(self.train_df)

    @property
    def val(self):
        return self.make_dataset(self.val_df, shuffle=False)

    @property
    def test(self):
        return self.make_dataset(self.test_df, shuffle=False)


def build_lstm(input_width: int, num_features: int = 1, out_steps: int = 7, n_layers: int = 2, units: List[int] = None, dropout: float = 0.0):
    check_tf()
    if units is None:
        units = [64, 32][:n_layers]
        while len(units) < n_layers:
            units.append(32)

    model = tf.keras.Sequential()
    for i in range(n_layers):
        return_seq = i < n_layers - 1
        # first layer needs input shape via first LSTM's expectations handled by dataset
        if i == 0:
            model.add(tf.keras.layers.LSTM(units[i], return_sequences=return_seq, dropout=dropout))
        else:
            model.add(tf.keras.layers.LSTM(units[i], return_sequences=return_seq, dropout=dropout))

    # TF docs pattern: Dense(out_steps*features, kernel_initializer zeros) + Reshape
    model.add(tf.keras.layers.Dense(out_steps * num_features, kernel_initializer=tf.initializers.zeros()))
    model.add(tf.keras.layers.Reshape([out_steps, num_features]))
    return model


def compile_and_fit(model, window: WindowGenerator, patience: int = 10, max_epochs: int = 100, lr: float = 0.02):
    check_tf()
    early_stopping = tf.keras.callbacks.EarlyStopping(monitor="val_loss", patience=patience, mode="min")
    model.compile(loss=tf.keras.losses.MeanAbsoluteError(), optimizer=tf.keras.optimizers.Adam(learning_rate=lr), metrics=[tf.keras.metrics.MeanAbsoluteError(), tf.keras.metrics.RootMeanSquaredError()])
    history = model.fit(window.train, epochs=max_epochs, validation_data=window.val, callbacks=[early_stopping], verbose=0)
    return history


def build_mlp_windowed(input_width: int, out_steps: int = 7, hidden_layer_sizes=(100, 100), seed=0):
    """Fallback when TF not available: sklearn MLP that predicts out_steps from flattened input window."""
    # We will train outside this builder; return MLP
    mlp = MLPRegressor(hidden_layer_sizes=hidden_layer_sizes, activation="relu", solver="adam", max_iter=200, random_state=seed)
    return mlp


def create_sliding_windows(series: np.ndarray, input_width: int, label_width: int, shift: int = None):
    """Create X,y for sklearn fallback. Direct multistep."""
    if shift is None:
        shift = label_width
    series = np.asarray(series, dtype=float).flatten()
    total = input_width + shift
    N = len(series) - total + 1
    if N <= 0:
        return np.empty((0, input_width)), np.empty((0, label_width))
    X = np.zeros((N, input_width))
    y = np.zeros((N, label_width))
    for i in range(N):
        X[i] = series[i : i + input_width]
        y[i] = series[i + input_width : i + input_width + label_width]
    return X, y


def train_mlp_fallback(train_series, val_series, input_width=14, out_steps=7, seed=0):
    X_train, y_train = create_sliding_windows(train_series, input_width, out_steps)
    X_val, y_val = create_sliding_windows(val_series, input_width, out_steps)
    if len(X_train) == 0:
        raise ValueError("Not enough data for windowed MLP")
    # For multi-output, need multi-output wrapper or train one MLP per step? Use MultiOutputRegressor or single MLP with multi output
    # sklearn MLP supports multi-output natively if y is 2D
    mlp = MLPRegressor(hidden_layer_sizes=(100, 100), activation="relu", solver="adam", max_iter=300, random_state=seed)
    with warnings.catch_warnings():
        warnings.simplefilter("ignore")
        mlp.fit(X_train, y_train)
    # val loss
    pred_val = mlp.predict(X_val) if len(X_val) > 0 else np.array([])
    return mlp, {"X_train_shape": X_train.shape, "X_val_shape": X_val.shape, "pred_val_shape": pred_val.shape if hasattr(pred_val, "shape") else ()}


def predict_mlp_fallback(model, last_window: np.ndarray, steps: int):
    """Predict next steps from last_window 1D."""
    last_window = np.asarray(last_window, dtype=float).flatten()
    # model expects input_width
    input_width = model.n_features_in_
    # if last_window longer, take last input_width
    if len(last_window) > input_width:
        last_window = last_window[-input_width:]
    elif len(last_window) < input_width:
        # pad with mean? Use zeros? Simple pad with last value
        pad = np.full(input_width - len(last_window), float(np.mean(last_window)) if len(last_window) > 0 else 0.0)
        last_window = np.concatenate([pad, last_window])
    X = last_window.reshape(1, -1)
    pred = model.predict(X)
    # pred shape (1, out_steps) or (out_steps,)
    pred = np.asarray(pred).flatten()
    # if steps different from out_steps, trim or if steps > out_steps need iterative? For now return first steps
    if len(pred) >= steps:
        return pred[:steps]
    else:
        # need iterative extension (repeat last prediction)
        # simple repeat
        repeats = steps - len(pred)
        return np.concatenate([pred, np.full(repeats, pred[-1] if len(pred) > 0 else 0.0)])
