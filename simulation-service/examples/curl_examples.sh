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
