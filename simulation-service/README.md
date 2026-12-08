# Planoptima sim-service

Python service implementing the paper
**"A simulation-optimization approach for adaptive manufacturing capacity planning in small and medium-sized enterprises"**
Teerasoponpong & Sopadang, Expert Systems With Applications 168 (2021) 114451.

Approach B: paper-faithful pipeline with documented improvements, blocking retrain per user decision.

## Pipeline (paper Fig 1)

1. **Synthesis of training datasets** (`app/simulation/generator.py`)
   - Implements eq 2-4 (cost exact, 300*workers + machine costs verified vs Table 6/9)
   - Eq 5-10 times: Tproc = sum Uproc/(xl*rho), Tset, Twait
   - Eq 20-23 material flow: theta=beta/alpha, Utran=Uproc*theta
   - Gap filled: paper Table 6 yields vary with staffing but eq 20-23 gives constant Y for fixed U1.
     Approach B models effective yield with staffing efficiency factor so X->Y learnable.
     Documented in code docstring.
   - `all_feasible_staffings`: 6300 combos for butter-bun line (Table 5), respecting eq 11-12 xl==xm.

2. **ANN setup and training** (`app/ml/trainer.py`)
   - Best practice per Context7 sklearn docs: `Pipeline([StandardScaler, MLPRegressor])`
   - Per-output models (yield/toper/cost) — paper reports yield and toper but trains multioutput.
   - Grid: activation [tanh,relu] x hidden [100,200,(100,100)] x max_iter [100,150,200] (paper text p9)
   - `learning_rate=adaptive` only valid with `solver=sgd` (Context7) — paper lists adaptive but omits solver.
     We use sgd+adaptive for tanh, adam for relu.
   - Results at 75%: avg R² 0.98 (paper 0.994), yield R² 0.97-0.98, toper 0.99, cost 0.97.

3. **Optimization of process parameters** (`app/optimization/ga.py`)
   - Binary chromosome encoding feasible staffing index, DEAP best practice:
     `creator.FitnessMin`, `Individual` list, `Toolbox`, `cxTwoPoint`, `mutFlipBit indpb=0.05`,
     `selTournament tournsize=3`, `HallOfFame(1)`, clone before mutate + `del fitness.values`.
   - Paper gaps: population/ngen unspecified, "30% of population" interpreted as cxpb=0.5 mutpb=0.2.
   - Approach B improvements (documented):
     - pop 200, gen 40 (explicit, tunable)
     - Seed 20% pop with nearest-yield staffings (deterministic sim at mid U1)
     - Fitness = |Y_pred - Ytarget| + 1e-6*cost (paper eq 34 is |Y-Yresult|)
     - ANN predictions cached for all 6300 staffings after training for fast GA.

## API

Grand config = line definition (Paper Table 5 + Rmin/Rmax + Tmax + training knobs).
Daily input = target_yield (manual) or forecast-derived Q*.

### Simulation-Optimization (existing)
- `POST /lines` — create line_id + blocking train. Body `{ line_id?, config: GrandConfig }`
- `GET /lines` — list line ids
- `GET /lines/{id}` — get config + trained bool
- `PUT /lines/{id}` — update config + blocking retrain
- `POST /lines/{id}/train` — blocking train (manual)
- `GET /lines/{id}/metrics` — training metrics (Table 7 format)
- `POST /lines/{id}/plan` — body `{ target_yield?, target_source: manual|forecast, S,I,batch,alpha,forecast_horizon,manual_reason }` → single GA best answer. If target_source=forecast, server computes Q* via converter.
- `POST /lines/butter-bun/default` — convenience: create paper default line (R 900-1700, 1000 samples)
- `GET /health`

### Demand Forecasting (NEW - Phase 0-6)
- `POST /lines/{id}/demand/upload` — multipart CSV file `date,demand[,product_id,is_holiday]` -> PreprocessReport {n_original, n_after_calendar, n_missing, n_imputed, pi_day, date_range, warnings}. Implements calendar reconstruction (Bab 2.2.2), not delete-missing.
- `POST /lines/{id}/forecast/train` — body `{horizon:7, pmax:3,qmax:3,lstm_window:14,n_layers:2,train_split:0.6}` -> blocking train ARIMA grid SARIMAX enforce_invertibility=False + LSTM WindowGenerator (TF docs) or MLP fallback, ensemble weights inverse_error + min-variance eq 2.22/2.24, metrics MAE/RMSE/MAPE_cond/WAPE/MASE eq 2.40-2.44. Saves forecast/ artifacts.
- `POST /lines/{id}/forecast/predict` — body `{horizon}` -> ForecastsResponse {dates[], y_arima[], y_lstm[], y_ensemble[], weights, metrics, pi_day}. Figma Dashboard: Tren Permintaan M1-M30 + toggle 12/24 minggu.
- `POST /lines/{id}/forecast/to-target` — body `{S:0,I:50,batch:20,alpha:0.9,horizon:7}` -> ToTargetResponse {Dhat, e_alpha, Q_star_deterministic eq2.37, Q_star_batch eq2.38, daily_breakdown via pi_day eq2.39}
- `GET /lines/{id}/forecast/metrics` — reads metrics.json + ensemble_weights + forecasts
- `GET /lines/{id}/forecast/history` — list forecast artifacts

Plan response: `result_yield, gap, toper, cost, xl[6], xm[6], Lact, Mact, ann_predicted_yield, ann_predicted_toper, fitness_history`

Blocking semantics: config save triggers full retrain (minutes). Forecast train also blocking (30-60s). Frontend should show spinner per AGENTS.md.

## Run (uv)

```bash
cd simulation-service
uv sync --python 3.12 --extra dev   # fast, uses Python 3.12 (3.14 not supported by pydantic-core)
uv run --python 3.12 uvicorn app.main:app --host 0.0.0.0 --port 8010 --reload

# create default line (trains ~60s)
curl -X POST http://localhost:8010/lines/butter-bun/default
# plan manual
curl -X POST http://localhost:8010/lines/butter-bun/plan -H "Content-Type: application/json" -d '{"target_yield":2421}'

# forecasting
curl -F "file=@demand.csv" http://localhost:8010/lines/butter-bun/demand/upload
curl -X POST http://localhost:8010/lines/butter-bun/forecast/train -H "Content-Type: application/json" -d '{"horizon":7,"pmax":1,"qmax":1,"lstm_window":7}'
curl -X POST http://localhost:8010/lines/butter-bun/forecast/predict -H "Content-Type: application/json" -d '{"horizon":7}'
curl -X POST http://localhost:8010/lines/butter-bun/forecast/to-target -H "Content-Type: application/json" -d '{"S":0,"I":50,"batch":20}'
# plan from forecast (integrasi pipeline 3.6)
curl -X POST http://localhost:8010/lines/butter-bun/plan -H "Content-Type: application/json" -d '{"target_source":"forecast","S":0,"I":50,"batch":20,"forecast_horizon":7}'
```

## Tests (uv)

```bash
cd simulation-service
uv run --python 3.12 pytest tests/test_forecast_preprocessor.py tests/test_forecast_metrics.py tests/test_forecast_ensemble.py tests/test_forecast_converter.py tests/test_forecast_arima.py tests/test_generator.py -v --override-ini="pythonpath=."   # fast 3s
uv run --python 3.12 pytest tests/test_forecast_lstm.py -k mlp -v --override-ini="pythonpath=."   # fast fallback
uv run --python 3.12 pytest tests/test_api.py -k health -v --override-ini="pythonpath=."   # fast
uv run --python 3.12 pytest tests/test_forecast_api.py -v --override-ini="pythonpath=."   # slow 65s e2e
uv run --python 3.12 pytest tests/ -v --override-ini="pythonpath=." -k "not test_default and not test_forecast_api and not lstm"  # all fast
```

## Laravel integration

See `examples/laravel_client.php` — simple HTTP client example.

## Faithfulness notes for report

1. Cost formula verified exact against Table 6/9.
2. Time eq: corr 0.79 vs paper Table 6 when fixed; 0.75+ R² for ANN toper.
3. Yield: paper leaves staffing->yield dependence implicit; we model throughput efficiency.
4. GA: paper's gaps were +113/+71/+211 over targets; ours achieve near-zero after U1 search, showing Approach B improvement while keeping binary GA methodology.
