#!/usr/bin/env bash
# run-k6.sh - สคริปต์สำหรับรัน k6 Performance Tests (PERF-002 ถึง PERF-009)
#
# ตัวอย่างการใช้งาน:
#   ./run-k6.sh 002
#   ./run-k6.sh 002 004
#   ./run-k6.sh --refresh-sessions 002 004 009
#   BASE_URL=http://10.80.7.17:9171 CONCERT_ID=16 ZONE_ID=50 RUN_NO=2 ./run-k6.sh ready

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

export PATH="$HOME/.local/bin:$PATH"

BASE_URL="${BASE_URL:-http://10.80.7.17:9171}"
CONCERT_ID="${CONCERT_ID:-16}"
ZONE_ID="${ZONE_ID:-50}"
RUN_NO="${RUN_NO:-1}"
K6_SESSIONS_FILE="${K6_SESSIONS_FILE:-k6-sessions.json}"
REFRESH_SESSIONS=false
CASES=()

while [[ $# -gt 0 ]]; do
  case "$1" in
    --refresh-sessions)
      REFRESH_SESSIONS=true
      shift
      ;;
    ready)
      CASES+=("002" "003" "004" "006" "009")
      shift
      ;;
    all)
      CASES+=("002" "003" "004" "005" "006" "007" "008" "009")
      shift
      ;;
    -h|--help)
      sed -n '1,10p' "$0"
      exit 0
      ;;
    *)
      CASES+=("${1#PERF-}")
      shift
      ;;
  esac
done

if [[ ${#CASES[@]} -eq 0 ]]; then
  CASES=("002" "004")
fi

if ! command -v k6 >/dev/null 2>&1; then
  echo "[ERROR] ไม่พบคำสั่ง k6 ใน PATH (ลองตรวจที่ ~/.local/bin/k6)" >&2
  exit 1
fi

if [[ "$REFRESH_SESSIONS" == "true" ]]; then
  echo ">>> กำลังสร้าง sessions ใหม่จาก performance_test_users.md ..."
  python3 generate-sessions-http.py \
    --base-url "$BASE_URL" \
    --accounts-file performance_test_users.md \
    --out "$K6_SESSIONS_FILE"
fi

if [[ -z "${SEAT_LABELS:-}" ]]; then
  SEAT_LABELS="$(python3 - "$BASE_URL" "$CONCERT_ID" "$ZONE_ID" <<'PY'
import json, re, sys, urllib.request
base, cid, zid = sys.argv[1].rstrip('/'), int(sys.argv[2]), int(sys.argv[3])
html = urllib.request.urlopen(f"{base}/booking?concert_id={cid}", timeout=10).read().decode("utf-8", "ignore")
m = re.search(r"const dbZones = (\[.*?\]);", html)
if not m:
    sys.exit(0)
zones = json.loads(m.group(1))
zone = next((z for z in zones if int(z.get("zone_id", 0)) == zid), None)
if not zone:
    sys.exit(0)
all_seats = [f"{r}{c}" for r in zone.get("rows", []) for c in zone.get("columns", [])]
unavail = set(zone.get("occupied", []) + zone.get("pending", []))
avail = [s for s in all_seats if s not in unavail]
print(",".join(avail))
PY
)"
fi

mkdir -p reports

ALLOW_DEPLOYED="false"
if [[ "$BASE_URL" == *"10.80.7.17"* ]]; then
  ALLOW_DEPLOYED="true"
fi

SESSION_COUNT=0
if [[ -f "$K6_SESSIONS_FILE" ]]; then
  SESSION_COUNT="$(python3 -c "import json,sys; print(len(json.load(open(sys.argv[1]))))" "$K6_SESSIONS_FILE" 2>/dev/null || echo 0)"
fi

SEAT_COUNT=0
if [[ -n "$SEAT_LABELS" ]]; then
  SEAT_COUNT="$(awk -F',' '{print NF}' <<<"$SEAT_LABELS")"
fi

echo "========================================"
echo "k6 Runner (Run #${RUN_NO})"
echo "Target     : ${BASE_URL}"
echo "Concert/Zone: CONCERT_ID=${CONCERT_ID}, ZONE_ID=${ZONE_ID} (Available seats: ${SEAT_COUNT})"
echo "Sessions   : ${K6_SESSIONS_FILE} (${SESSION_COUNT} sessions)"
echo "Cases      : ${CASES[*]}"
echo "========================================"

for id in "${CASES[@]}"; do
  CASE_NAME="PERF-${id}"
  SCRIPT_FILE="perf${id}.js"

  if [[ ! -f "$SCRIPT_FILE" ]]; then
    echo "[SKIP] ไม่พบไฟล์ ${SCRIPT_FILE}"
    continue
  fi

  case "$id" in
    004|006)
      if (( SESSION_COUNT < 200 || SEAT_COUNT < 50 )); then
        echo "[SKIP] ${CASE_NAME} ต้องใช้ >= 200 sessions (มี ${SESSION_COUNT}) และ >= 50 seats (มี ${SEAT_COUNT})"
        continue
      fi
      ;;
    005)
      if (( SESSION_COUNT < 400 || SEAT_COUNT < 50 )); then
        echo "[SKIP] ${CASE_NAME} ต้องใช้ >= 400 sessions (มี ${SESSION_COUNT}) และ >= 50 seats (มี ${SEAT_COUNT})"
        continue
      fi
      ;;
    007)
      if (( SESSION_COUNT < 1000 || SEAT_COUNT < 50 )); then
        echo "[SKIP] ${CASE_NAME} ต้องใช้ >= 1000 sessions (มี ${SESSION_COUNT}) และ >= 50 seats (มี ${SEAT_COUNT})"
        continue
      fi
      ;;
    009)
      if (( SESSION_COUNT < 200 || SEAT_COUNT < 200 )); then
        echo "[SKIP] ${CASE_NAME} ต้องใช้ >= 200 sessions (มี ${SESSION_COUNT}) และ >= 200 seats (มี ${SEAT_COUNT})"
        continue
      fi
      ;;
  esac

  HTML_REPORT="reports/report_${CASE_NAME}_run${RUN_NO}.html"
  SUMMARY_JSON="reports/summary_${CASE_NAME}_run${RUN_NO}.json"
  RAW_JSON="reports/raw_${CASE_NAME}_run${RUN_NO}.json"

  echo ""
  echo ">>> กำลังรัน ${CASE_NAME} (${SCRIPT_FILE}) ..."

  set +e
  BASE_URL="${BASE_URL}" \
  CONCERT_ID="${CONCERT_ID}" \
  ZONE_ID="${ZONE_ID}" \
  SEAT_LABELS="${SEAT_LABELS}" \
  K6_SESSIONS_FILE="${K6_SESSIONS_FILE}" \
  K6_ALLOW_HIGH_LOAD="true" \
  K6_ALLOW_DEPLOYED_TARGET="${ALLOW_DEPLOYED}" \
  K6_WEB_DASHBOARD="true" \
  K6_WEB_DASHBOARD_EXPORT="${HTML_REPORT}" \
  k6 run \
    --summary-export="${SUMMARY_JSON}" \
    --out "json=${RAW_JSON}" \
    "${SCRIPT_FILE}"
  EXIT_CODE=$?
  set -e

  if [[ $EXIT_CODE -eq 0 ]]; then
    echo "[PASS] ${CASE_NAME} เสร็จสมบูรณ์ -> ${HTML_REPORT}"
  else
    echo "[WARN/FAIL] ${CASE_NAME} จบการทำงาน (Exit Code: ${EXIT_CODE}) -> ${HTML_REPORT}"
  fi
done
