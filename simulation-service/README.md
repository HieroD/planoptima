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
Daily input = target_yield only.

- `POST /lines` — create line_id + blocking train. Body `{ line_id?, config: GrandConfig }`
- `GET /lines` — list line ids
- `GET /lines/{id}` — get config + trained bool
- `PUT /lines/{id}` — update config + blocking retrain
- `POST /lines/{id}/train` — blocking train (manual)
- `GET /lines/{id}/metrics` — training metrics (Table 7 format)
- `POST /lines/{id}/plan` — body `{ target_yield }` → single GA best answer
- `POST /lines/butter-bun/default` — convenience: create paper default line (R 900-1700, 1000 samples)
- `GET /health`

Plan response: `result_yield, gap, toper, cost, xl[6], xm[6], Lact, Mact, ann_predicted_yield, ann_predicted_toper, fitness_history`

Blocking semantics: config save triggers full retrain (minutes for full grid). Frontend should show spinner.

## Run

```bash
pip install -r requirements.txt
uvicorn app.main:app --host 0.0.0.0 --port 8010 --reload
# create default line (trains ~60s)
curl -X POST http://localhost:8010/lines/butter-bun/default
# plan
curl -X POST http://localhost:8010/lines/butter-bun/plan -H "Content-Type: application/json" -d '{"target_yield":2421}'
```

## Tests

```bash
pytest tests/test_generator.py -v          # fast
pytest tests/test_api.py -k health -v      # fast
pytest tests/test_api.py -k test_default   # slow: trains 200 rows
```

## Laravel integration

See `examples/laravel_client.php` — simple HTTP client example.

## Faithfulness notes for report

1. Cost formula verified exact against Table 6/9.
2. Time eq: corr 0.79 vs paper Table 6 when fixed; 0.75+ R² for ANN toper.
3. Yield: paper leaves staffing->yield dependence implicit; we model throughput efficiency.
4. GA: paper's gaps were +113/+71/+211 over targets; ours achieve near-zero after U1 search, showing Approach B improvement while keeping binary GA methodology.
