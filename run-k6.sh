#!/usr/bin/env bash
# run-k6.sh - สคริปต์สำหรับรัน k6 Performance Tests (PERF-001 ถึง PERF-007 ตาม V1.19.0)
# อ้างอิง: 2569-12-25_PTC_V1_19_0.xlsx
#
# ตัวอย่างการใช้งาน:
#   ./run-k6.sh 001
#   ./run-k6.sh 003 004
#   ENABLE_BROWSER_PROBE=true ./run-k6.sh 004
#   BASE_URL=http://dekdee2.informatics.buu.ac.th:9171 PAYMOCK_URL=http://dekdee2.informatics.buu.ac.th:9170 CONCERT_ID=14 ZONE_ID=40 ./run-k6.sh all

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

export PATH="$HOME/.local/bin:$PATH"

BASE_URL="${BASE_URL:-http://dekdee2.informatics.buu.ac.th:9171}"
if [[ -z "${PAYMOCK_URL:-}" ]]; then
  if [[ "$BASE_URL" == *"dekdee2.informatics.buu.ac.th"* ]]; then
    PAYMOCK_URL="http://dekdee2.informatics.buu.ac.th:9170"
  else
    PAYMOCK_URL="http://127.0.0.1:8081"
  fi
fi
CONCERT_ID="${CONCERT_ID:-14}"
ZONE_ID="${ZONE_ID:-40}"
RUN_NO="${RUN_NO:-1}"
K6_SESSIONS_FILE="${K6_SESSIONS_FILE:-k6-sessions.json}"
ZONE_SEATS_FILE="${ZONE_SEATS_FILE:-k6-zone-seats.json}"
ENABLE_BROWSER_PROBE="${ENABLE_BROWSER_PROBE:-false}"
REFRESH_SESSIONS=false
CASES=()

while [[ $# -gt 0 ]]; do
  case "$1" in
    --refresh-sessions)
      REFRESH_SESSIONS=true
      shift
      ;;
    --browser)
      ENABLE_BROWSER_PROBE=true
      shift
      ;;
    ready|all)
      CASES+=("001" "002" "003" "004" "005" "006" "007")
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
  CASES=("001")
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

MIN_SEATS_PER_ZONE_1040=1040
PERF005_MIN_ZONES=2
PERF005_MIN_TOTAL_SEATS=$((PERF005_MIN_ZONES * MIN_SEATS_PER_ZONE_1040))
PERF006_MIN_ZONES=5
PERF006_MIN_TOTAL_SEATS=$((PERF006_MIN_ZONES * MIN_SEATS_PER_ZONE_1040))

read -r SEAT_LABELS SEATED_ZONE_NAME ZONE_POOL_SUMMARY < <(python3 - "$BASE_URL" "$CONCERT_ID" "$ZONE_ID" "$ZONE_SEATS_FILE" "$MIN_SEATS_PER_ZONE_1040" <<'PY'
import json, re, sys, urllib.request
base, cid, pref_zid, out_file, min_zone_seats = sys.argv[1].rstrip('/'), int(sys.argv[2]), int(sys.argv[3]), sys.argv[4], int(sys.argv[5])
try:
    html = urllib.request.urlopen(f"{base}/booking?concert_id={cid}", timeout=10).read().decode("utf-8", "ignore")
except Exception:
    print("  0:0:0:0:0:0")
    sys.exit(0)
m = re.search(r"const dbZones = (\[.*?\]);", html)
if not m:
    print("  0:0:0:0:0:0")
    sys.exit(0)
zones = json.loads(m.group(1))
pools = []
for z in zones:
    if z.get("zone_type") == "STANDING":
        continue
    all_seats = [f"{r}{c}" for r in z.get("rows", []) for c in z.get("columns", [])]
    unavail = set(z.get("occupied", []) + z.get("pending", []))
    avail = [s for s in all_seats if s not in unavail]
    if avail:
        pools.append({"zoneId": int(z["zone_id"]), "zoneName": str(z.get("name", "")), "seats": avail})
pools.sort(key=lambda p: (-len(p["seats"]), 0 if p["zoneId"] == pref_zid else 1))
with open(out_file, "w", encoding="utf-8") as f:
    json.dump(pools, f, ensure_ascii=False)
first_seats = ",".join(pools[0]["seats"]) if pools else ""
first_name = pools[0]["zoneName"].replace(" ", "_") if pools else ""
total_seats = sum(len(p["seats"]) for p in pools)
first_count = len(pools[0]["seats"]) if pools else 0
z200 = sum(1 for p in pools if len(p["seats"]) >= 200)
z800 = sum(1 for p in pools if len(p["seats"]) >= 800)
z1040 = sum(1 for p in pools if len(p["seats"]) >= min_zone_seats)
print(f"{first_seats} {first_name} {len(pools)}:{first_count}:{total_seats}:{z200}:{z800}:{z1040}")
PY
)

IFS=':' read -r SEATED_ZONE_COUNT ZONE0_SEAT_COUNT TOTAL_SEAT_COUNT ZONES_200_COUNT ZONES_800_COUNT ZONES_1040_COUNT <<<"${ZONE_POOL_SUMMARY:-0:0:0:0:0:0}"

mkdir -p reports reports/screenshots

BROWSER_SCREENSHOT="${BROWSER_SCREENSHOT:-true}"
BROWSER_SCREENSHOT_DIR="${BROWSER_SCREENSHOT_DIR:-reports/screenshots}"
K6_BROWSER_HEADLESS="${K6_BROWSER_HEADLESS:-true}"
if [[ "$ENABLE_BROWSER_PROBE" == "true" && -z "${K6_BROWSER_EXECUTABLE_PATH:-}" ]]; then
  for candidate in \
    "$(command -v chromium 2>/dev/null || true)" \
    "$(command -v chromium-browser 2>/dev/null || true)" \
    "$(command -v google-chrome 2>/dev/null || true)" \
    "/mnt/c/Program Files/Google/Chrome/Application/chrome.exe" \
    "/mnt/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe"; do
    if [[ -n "$candidate" && -x "$candidate" ]]; then
      K6_BROWSER_EXECUTABLE_PATH="$candidate"
      break
    fi
  done
fi

ALLOW_DEPLOYED="false"
if [[ "$BASE_URL" == *"dekdee2.informatics.buu.ac.th"* ]]; then
  ALLOW_DEPLOYED="true"
fi

SESSION_COUNT=0
if [[ -f "$K6_SESSIONS_FILE" ]]; then
  SESSION_COUNT="$(python3 -c "import json,sys; print(len(json.load(open(sys.argv[1]))))" "$K6_SESSIONS_FILE" 2>/dev/null || echo 0)"
fi

echo "========================================"
echo "k6 Runner (Run #${RUN_NO})"
echo "Target       : ${BASE_URL} | PayMock: ${PAYMOCK_URL}"
echo "Concert/Zone : CONCERT_ID=${CONCERT_ID}, ZONE_ID=${ZONE_ID} (Zones: ${SEATED_ZONE_COUNT}, Zone0 seats: ${ZONE0_SEAT_COUNT}, Total seats: ${TOTAL_SEAT_COUNT})"
echo "Sessions     : ${K6_SESSIONS_FILE} (${SESSION_COUNT} sessions)"
echo "Browser Probe: ${ENABLE_BROWSER_PROBE} (${K6_BROWSER_EXECUTABLE_PATH:-auto})"
echo "Cases        : ${CASES[*]}"
echo "========================================"

for id in "${CASES[@]}"; do
  CASE_NAME="PERF-${id}"
  SCRIPT_FILE="perf${id}.js"

  if [[ ! -f "$SCRIPT_FILE" ]]; then
    echo "[SKIP] ไม่พบไฟล์ ${SCRIPT_FILE}"
    continue
  fi

  case "$id" in
    001)
      if (( SESSION_COUNT < 200 || ZONES_200_COUNT < 1 || TOTAL_SEAT_COUNT < 1040 )); then
        echo "[SKIP] ${CASE_NAME} ต้องใช้ >= 200 sessions (${SESSION_COUNT}), >= 1 โซนที่มี >= 200 seats (${ZONES_200_COUNT}) และ >= 1,040 seats (${TOTAL_SEAT_COUNT})"
        continue
      fi
      ;;
    002)
      if (( SESSION_COUNT < 3000 || ZONES_200_COUNT < 15 || TOTAL_SEAT_COUNT < 3000 )); then
        echo "[SKIP] ${CASE_NAME} ต้องใช้ >= 3000 sessions (${SESSION_COUNT}), >= 15 โซนที่มี >= 200 seats (${ZONES_200_COUNT}) และ >= 3000 seats (${TOTAL_SEAT_COUNT})"
        continue
      fi
      ;;
    003|004)
      if (( SESSION_COUNT < 200 || ZONES_800_COUNT < 1 || TOTAL_SEAT_COUNT < 1040 )); then
        echo "[SKIP] ${CASE_NAME} ต้องใช้ >= 200 sessions (${SESSION_COUNT}), >= 1 โซนที่มี >= 800 seats (${ZONES_800_COUNT}) และ >= 1,040 seats (${TOTAL_SEAT_COUNT})"
        continue
      fi
      ;;
    005)
      if (( SESSION_COUNT < 400 || ZONES_1040_COUNT < PERF005_MIN_ZONES || TOTAL_SEAT_COUNT < PERF005_MIN_TOTAL_SEATS )); then
        echo "[SKIP] ${CASE_NAME} ต้องใช้ >= 400 sessions (${SESSION_COUNT}), >= ${PERF005_MIN_ZONES} โซนที่มี >= ${MIN_SEATS_PER_ZONE_1040} seats (${ZONES_1040_COUNT}) และ >= ${PERF005_MIN_TOTAL_SEATS} seats (${TOTAL_SEAT_COUNT})"
        continue
      fi
      ;;
    006)
      if (( SESSION_COUNT < 1000 || ZONES_1040_COUNT < PERF006_MIN_ZONES || TOTAL_SEAT_COUNT < PERF006_MIN_TOTAL_SEATS )); then
        echo "[SKIP] ${CASE_NAME} ต้องใช้ >= 1000 sessions (${SESSION_COUNT}), >= ${PERF006_MIN_ZONES} โซนที่มี >= ${MIN_SEATS_PER_ZONE_1040} seats (${ZONES_1040_COUNT}) และ >= ${PERF006_MIN_TOTAL_SEATS} seats (${TOTAL_SEAT_COUNT})"
        continue
      fi
      ;;
    007)
      if (( SESSION_COUNT < 1000 || ZONES_200_COUNT < 5 || TOTAL_SEAT_COUNT < 1040 )); then
        echo "[SKIP] ${CASE_NAME} ต้องใช้ >= 1000 sessions (${SESSION_COUNT}), >= 5 โซนที่มี >= 200 seats (${ZONES_200_COUNT}) และ >= 1,040 seats (${TOTAL_SEAT_COUNT})"
        continue
      fi
      ;;
  esac

  HTML_REPORT="reports/report_${CASE_NAME}_run${RUN_NO}.html"
  SUMMARY_JSON="reports/summary_${CASE_NAME}_run${RUN_NO}.json"
  RAW_JSON="reports/raw_${CASE_NAME}_run${RUN_NO}.json"
  TMP_RAW_JSON="/tmp/raw_${CASE_NAME}_run${RUN_NO}_$$.json"

  echo ""
  echo ">>> กำลังรัน ${CASE_NAME} (${SCRIPT_FILE}) ..."

  set +e
  BASE_URL="${BASE_URL}" \
  PAYMOCK_URL="${PAYMOCK_URL}" \
  CONCERT_ID="${CONCERT_ID}" \
  ZONE_ID="${ZONE_ID}" \
  SEAT_LABELS="${SEAT_LABELS}" \
  ZONE_SEATS_FILE="${ZONE_SEATS_FILE}" \
  SEATED_ZONE_NAME="${SEATED_ZONE_NAME}" \
  K6_SESSIONS_FILE="${K6_SESSIONS_FILE}" \
  ENABLE_BROWSER_PROBE="${ENABLE_BROWSER_PROBE}" \
  K6_BROWSER_EXECUTABLE_PATH="${K6_BROWSER_EXECUTABLE_PATH:-}" \
  K6_BROWSER_HEADLESS="${K6_BROWSER_HEADLESS}" \
  BROWSER_SCREENSHOT="${BROWSER_SCREENSHOT}" \
  BROWSER_SCREENSHOT_DIR="${BROWSER_SCREENSHOT_DIR}" \
  K6_ALLOW_HIGH_LOAD="true" \
  K6_ALLOW_DEPLOYED_TARGET="${ALLOW_DEPLOYED}" \
  K6_WEB_DASHBOARD="true" \
  K6_WEB_DASHBOARD_EXPORT="${HTML_REPORT}" \
  k6 run \
    --summary-export="${SUMMARY_JSON}" \
    --out "json=${TMP_RAW_JSON}" \
    "${SCRIPT_FILE}"
  EXIT_CODE=$?
  set -e
  if [[ -f "${TMP_RAW_JSON}" ]]; then
    mv -f "${TMP_RAW_JSON}" "${RAW_JSON}"
  fi

  if [[ $EXIT_CODE -eq 0 ]]; then
    echo "[PASS] ${CASE_NAME} เสร็จสมบูรณ์ -> ${HTML_REPORT}"
  else
    echo "[WARN/FAIL] ${CASE_NAME} จบการทำงาน (Exit Code: ${EXIT_CODE}) -> ${HTML_REPORT}"
  fi
done
