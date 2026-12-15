#!/usr/bin/env bash
# สคริปต์รัน k6 ครบทั้ง 8 เคส (PERF-002 ถึง PERF-009) บน macOS / Linux
# วิธีใช้: chmod +x run-all.sh && ./run-all.sh https://staging.example.com 1

BASE_URL="${1:-https://staging.example.com}"
RUN_NO="${2:-1}"
CASES=("002" "003" "004" "005" "006" "007" "008" "009")

mkdir -p reports

echo "========================================"
echo "เริ่มรัน k6 Performance Tests (Run #${RUN_NO})"
echo "Target URL: ${BASE_URL}"
echo "========================================"

for id in "${CASES[@]}"; do
  CASE_NAME="PERF-${id}"
  SCRIPT_FILE="perf${id}.js"
  HTML_REPORT="reports/report_${CASE_NAME}_run${RUN_NO}.html"
  SUMMARY_JSON="reports/summary_${CASE_NAME}_run${RUN_NO}.json"
  RAW_JSON="reports/raw_${CASE_NAME}_run${RUN_NO}.json"

  echo ""
  echo ">>> กำลังรัน ${CASE_NAME} (${SCRIPT_FILE}) ..."

  BASE_URL="${BASE_URL}" \
  K6_WEB_DASHBOARD=true \
  K6_WEB_DASHBOARD_EXPORT="${HTML_REPORT}" \
  k6 run \
    --summary-export="${SUMMARY_JSON}" \
    --out json="${RAW_JSON}" \
    "${SCRIPT_FILE}"

  echo "จบการรัน ${CASE_NAME} -> ${HTML_REPORT}"
done

echo ""
echo "เสร็จสิ้นการรันทั้งหมด! ไฟล์รายงานทั้งหมดอยู่ในโฟลเดอร์ reports/"
