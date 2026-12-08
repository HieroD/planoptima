#!/bin/bash
set -e
BASE=http://localhost:8010

echo "Health"
curl -s $BASE/health | jq .

echo "Create default butter-bun line (blocking train ~60s)"
curl -s -X POST $BASE/lines/butter-bun/default | jq '.train.avg_r2, .train.splits[2].best_params.per_output.yield.r2'

echo "Plan for paper targets"
for t in 2054 2421 3148; do
  echo "Target $t"
  curl -s -X POST $BASE/lines/butter-bun/plan -H "Content-Type: application/json" -d "{\"target_yield\": $t}" | jq '{target_yield, result_yield, gap, Lact, Mact, cost, xl, xm}'
done

# Forecasting examples
echo "=== Forecasting pipeline ==="
# create demand.csv if not exists
if [ ! -f demand.csv ]; then
cat > /tmp/demand.csv <<CSV
date,demand
2025-01-01,100
2025-01-02,110
2025-01-03,0
2025-01-04,105
2025-01-05,120
2025-01-06,130
2025-01-07,115
2025-01-08,100
2025-01-09,105
2025-01-10,110
2025-01-11,95
2025-01-12,100
2025-01-13,120
2025-01-14,125
2025-01-15,110
2025-01-16,100
2025-01-17,105
2025-01-18,115
2025-01-19,120
2025-01-20,130
2025-01-21,125
2025-01-22,110
2025-01-23,100
2025-01-24,105
2025-01-25,115
2025-01-26,120
2025-01-27,130
2025-01-28,125
2025-01-29,110
2025-01-30,100
2025-01-31,105
2025-02-01,115
2025-02-02,120
2025-02-03,130
2025-02-04,125
2025-02-05,110
2025-02-06,100
2025-02-07,105
2025-02-08,115
2025-02-09,120
2025-02-10,130
2025-02-11,125
2025-02-12,110
2025-02-13,100
2025-02-14,105
2025-02-15,115
2025-02-16,120
2025-02-17,130
2025-02-18,125
2025-02-19,110
2025-02-20,100
2025-02-21,105
2025-02-22,115
2025-02-23,120
2025-02-24,130
2025-02-25,125
2025-02-26,110
2025-02-27,100
2025-02-28,105
2025-03-01,115
2025-03-02,120
CSV
  DEMAND_CSV=/tmp/demand.csv
else
  DEMAND_CSV=demand.csv
fi

echo "Upload demand"
curl -s -X POST $BASE/lines/butter-bun/demand/upload -F "file=@$DEMAND_CSV" | jq .

echo "Train forecast"
curl -s -X POST $BASE/lines/butter-bun/forecast/train -H "Content-Type: application/json" -d '{"horizon":7,"pmax":1,"qmax":1,"lstm_window":7}' | jq '.metrics, .ensemble_weights, .forecasts.y_ensemble'

echo "Predict"
curl -s -X POST $BASE/lines/butter-bun/forecast/predict -H "Content-Type: application/json" -d '{"horizon":7}' | jq .

echo "To-target Q*"
curl -s -X POST $BASE/lines/butter-bun/forecast/to-target -H "Content-Type: application/json" -d '{"S":0,"I":50,"batch":20}' | jq .

echo "Plan from forecast (integrasi 3.6)"
curl -s -X POST $BASE/lines/butter-bun/plan -H "Content-Type: application/json" -d '{"target_source":"forecast","S":0,"I":50,"batch":20,"forecast_horizon":7}' | jq .

echo "Metrics"
curl -s $BASE/lines/butter-bun/forecast/metrics | jq '.arima, .ensemble'
