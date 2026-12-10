#!/usr/bin/env bash
set -euo pipefail

# Populate dashboard via curl to FastAPI simulation-service
# Generates dummy demand CSV and runs full pipeline: default line -> upload -> train -> to-target -> plans
#
# Based on dokumen.md 2.10.2 illustration (Dhat 652, e_alpha 90, batch 20 -> Q* 700 eq2.38)
# and curl_examples.sh existing pattern.
#
# Usage:
#   ./scripts/populate-dashboard.sh
#   SIM_SERVICE_URL=http://localhost:8010 ./scripts/populate-dashboard.sh
#   ./scripts/populate-dashboard.sh --days 90 --skip-train

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BASE_URL="${SIM_SERVICE_URL:-http://localhost:8010}"
LINE_ID="${SIM_LINE_ID:-butter-bun}"
DAYS=90
SKIP_TRAIN=false
TMP_CSV="/tmp/demand-${DAYS}d.csv"
TIMEOUT_TRAIN=180

while [[ $# -gt 0 ]]; do
  case "$1" in
    --days) DAYS="$2"; TMP_CSV="/tmp/demand-${DAYS}d.csv"; shift 2;;
    --skip-train) SKIP_TRAIN=true; shift;;
    --url) BASE_URL="$2"; shift 2;;
    --help) echo "Usage: $0 [--days 90] [--skip-train] [--url http://localhost:8010]"; exit 0;;
    *) echo "Unknown arg: $1"; exit 1;;
  esac
done

log() { echo -e "\033[1;34m[populate]\033[0m $*"; }
ok() { echo -e "\033[1;32m[ok]\033[0m $*"; }
warn() { echo -e "\033[1;33m[warn]\033[0m $*"; }
fail() { echo -e "\033[1;31m[fail]\033[0m $*" >&2; exit 1; }

# 1. Health check
log "Checking FastAPI health at $BASE_URL/health ..."
HEALTH=$(curl -s --connect-timeout 3 --max-time 5 "$BASE_URL/health" || true)
if echo "$HEALTH" | grep -q '"status":"ok"' || echo "$HEALTH" | grep -q '"status": "ok"'; then
  ok "FastAPI reachable: $HEALTH"
else
  fail "FastAPI not reachable at $BASE_URL. Start with: cd simulation-service && uv run --python 3.12 uvicorn app.main:app --host 0.0.0.0 --port 8010 --reload . Got: $HEALTH"
fi

# 2. Generate CSV
log "Generating dummy demand CSV ($DAYS days) -> $TMP_CSV ..."
python3 "$SCRIPT_DIR/generate_demand_csv.py" --days "$DAYS" --zeros 3 --output "$TMP_CSV"
ROW_COUNT=$(($(wc -l < "$TMP_CSV") - 1))
ok "CSV ready: $ROW_COUNT rows"

# 3. Create default butter-bun line (blocking train ~60s, idempotent per main.py)
log "Creating default line $LINE_ID (blocking train ~60s, may already exist) ..."
CREATE_RESP=$(curl -s --connect-timeout 5 --max-time 300 -X POST "$BASE_URL/lines/$LINE_ID/default" || true)
if echo "$CREATE_RESP" | grep -q "$LINE_ID" || echo "$CREATE_RESP" | grep -q "train"; then
  ok "Default line ensured: $(echo "$CREATE_RESP" | head -c 200)"
else
  warn "Default line response: $CREATE_RESP (continuing, may already exist)"
fi

# 4. Upload demand
log "Uploading demand CSV to /lines/$LINE_ID/demand/upload ..."
UPLOAD_RESP=$(curl -s --connect-timeout 5 --max-time 30 -X POST "$BASE_URL/lines/$LINE_ID/demand/upload" -F "file=@$TMP_CSV")
echo "$UPLOAD_RESP" | python3 -m json.tool 2>/dev/null | head -40 || echo "$UPLOAD_RESP" | head -c 500
if echo "$UPLOAD_RESP" | grep -q "n_original"; then
  ok "Demand upload OK"
else
  fail "Demand upload failed: $UPLOAD_RESP"
fi

# 5. Train forecast (blocking 30-60s, fast params pmax1 qmax1 window7 like curl_examples.sh)
if [ "$SKIP_TRAIN" = true ]; then
  warn "Skipping forecast train (--skip-train)"
else
  log "Training forecast horizon=7 pmax=1 qmax=1 window=7 (blocking ~30-60s) ..."
  TRAIN_RESP=$(curl -s --connect-timeout 5 --max-time $TIMEOUT_TRAIN -X POST "$BASE_URL/lines/$LINE_ID/forecast/train" -H "Content-Type: application/json" -d '{"horizon":7,"pmax":1,"qmax":1,"lstm_window":7}')
  echo "$TRAIN_RESP" | python3 -m json.tool 2>/dev/null | head -80 || echo "$TRAIN_RESP" | head -c 1000
  if echo "$TRAIN_RESP" | grep -q "ensemble_weights\|metrics"; then
    ok "Forecast train OK - ensemble_weights present"
  else
    warn "Forecast train response: $TRAIN_RESP"
  fi
fi

# 6. Predict + to-target (Q* illustration Dhat 652 e_alpha 90 S0 I50 batch20 -> Q*700 eq2.38)
log "Fetching forecast predict + to-target Q* ..."
PREDICT_RESP=$(curl -s --connect-timeout 5 --max-time 30 -X POST "$BASE_URL/lines/$LINE_ID/forecast/predict" -H "Content-Type: application/json" -d '{"horizon":7}' || true)
echo "$PREDICT_RESP" | python3 -m json.tool 2>/dev/null | head -30 || echo "$PREDICT_RESP" | head -c 500

TOTARGET_RESP=$(curl -s --connect-timeout 5 --max-time 30 -X POST "$BASE_URL/lines/$LINE_ID/forecast/to-target" -H "Content-Type: application/json" -d '{"S":0,"I":50,"batch":20,"alpha":0.9,"weekly":true,"horizon":7}' || true)
echo "$TOTARGET_RESP" | python3 -m json.tool 2>/dev/null | head -40 || echo "$TOTARGET_RESP" | head -c 500
if echo "$TOTARGET_RESP" | grep -q "Q_star_batch"; then
  ok "To-target OK: $(echo "$TOTARGET_RESP" | grep -o '"Q_star_batch":[0-9]*' | head -1)"
fi

# 7. Plans
log "Creating plans from forecast + manual overrides ..."

plan_request() {
  local payload="$1"
  local label="$2"
  local resp
  resp=$(curl -s --connect-timeout 5 --max-time 60 -X POST "$BASE_URL/lines/$LINE_ID/plan" -H "Content-Type: application/json" -d "$payload" || true)
  # Extract key fields with python if jq not available
  if echo "$resp" | grep -q "target_yield"; then
    echo "$resp" | python3 -c "import sys,json; d=json.load(sys.stdin); print(f\"$label -> target={d.get('target_yield')} result={d.get('result_yield')} gap={d.get('gap')} Lact={d.get('Lact')} Mact={d.get('Mact')} toper={d.get('toper')} cost={d.get('cost')}\")" 2>/dev/null || echo "$label OK: $(echo "$resp" | head -c 200)"
  else
    warn "$label failed: $resp"
  fi
}

# Forecast-derived plans (auto Q*)
plan_request '{"target_source":"forecast","S":0,"I":50,"batch":20,"alpha":0.9,"forecast_horizon":7}' "Plan forecast S0 I50 b20"

# Manual overrides from dokumen Table 3.6 + 3.6.2 examples
plan_request '{"target_yield":2421,"target_source":"manual","manual_reason":"Target rata-rata paper"}' "Plan manual 2421 avg"
plan_request '{"target_yield":2054,"target_source":"manual","manual_reason":"Ytarget min Table 3.6"}' "Plan manual 2054 min"
plan_request '{"target_yield":3148,"target_source":"manual","manual_reason":"Ytarget max Table 3.6"}' "Plan manual 3148 max"
plan_request '{"target_yield":1500,"target_source":"manual","manual_reason":"Pesanan borongan Lebaran - manual override 3.6.2"}' "Plan manual borongan 1500"
plan_request '{"target_yield":800,"target_source":"manual","manual_reason":"Kontrak catering 500 box"}' "Plan manual catering 800"

# 8. Final verification
log "Final verification: GET /demand/series?weeks=12 and /plan/latest ..."
SERIES_RESP=$(curl -s "$BASE_URL/lines/$LINE_ID/demand/series?weeks=12" || true)
if echo "$SERIES_RESP" | grep -q "dataset_exists"; then
  echo "$SERIES_RESP" | python3 -m json.tool 2>/dev/null | head -50 || echo "$SERIES_RESP" | head -c 500
  if echo "$SERIES_RESP" | grep -q '"dataset_exists":true' || echo "$SERIES_RESP" | grep -q '"dataset_exists": true'; then
    ok "Demand series exists"
  fi
fi

LATEST_PLAN=$(curl -s "$BASE_URL/lines/$LINE_ID/plan/latest" || true)
if echo "$LATEST_PLAN" | grep -q "target_yield"; then
  ok "Latest plan exists: $(echo "$LATEST_PLAN" | python3 -c "import sys,json; d=json.load(sys.stdin); print(f\"target={d.get('target_yield')} result={d.get('result_yield')} gap={d.get('gap')}\")" 2>/dev/null || echo "$LATEST_PLAN" | head -c 200)"
else
  warn "No latest plan yet: $LATEST_PLAN"
fi

echo ""
ok "Populate complete!"
echo ""
echo "  Dashboard should now show:"
echo "    - KPI Prediksi Permintaan (sum ensemble), Target Produksi Q* batch ~700, Estimasi Biaya, Waktu Operasi"
echo "    - Tren Permintaan & Prediksi chart with actual + forecast band"
echo "    - Rekomendasi Produksi Terakhir LAYAK with pekerja/mesin counts"
echo ""
echo "  Next for Laravel DB riwayat (future feature pages):"
echo "    php artisan db:seed --class=DummyDataSeeder"
echo "    php artisan migrate:fresh --seed && php artisan db:seed --class=DummyDataSeeder  # full fresh"
echo ""
echo "  Dashboard: http://localhost:8000/dashboard"
