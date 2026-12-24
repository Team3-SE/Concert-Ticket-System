"""
update_excel_results.py
อ่านผลการทดสอบจากไฟล์ JSON ที่ k6 สร้างขึ้น แล้วเขียนกลับลง
ในเอกสาร Performance_Test_Case_Specification_V1_0_0_renumbered.xlsx

วิธีใช้:
    python update_excel_results.py k6-result-PERF-001.json

หรืออ่านทุกไฟล์ในโฟลเดอร์ปัจจุบันที่ขึ้นต้นด้วย k6-result-:
    python update_excel_results.py
"""

import json
import sys
import glob
import os
from datetime import datetime

try:
    import openpyxl
except ImportError:
    print("ไม่พบไลบรารี openpyxl กรุณาติดตั้งก่อน: pip install openpyxl")
    sys.exit(1)

EXCEL_FILE = os.path.join(
    os.path.dirname(os.path.abspath(__file__)),
    '2569-12-22_PTC_V1_15_0.xlsx',
)
SHEET_NAME = 'Performance Test'

# ตำแหน่งคอลัมน์ใน Excel V1.15.0 (1-based index; แยกคอลัมน์ Test Data / Test Flow แล้ว)
COL_TEST_CASE_ID = 4    # คอลัมน์ D: Test Case ID
COL_ACTUAL_RESULT = 16  # คอลัมน์ P: Actual Result (เดิม)
COL_AVG_RESPONSE = 17   # คอลัมน์ Q: Average Response Time (ms)
COL_P90 = 18            # คอลัมน์ R: p90 (ms)
COL_P95 = 19            # คอลัมน์ S: p95 (ms)
COL_P99 = 20            # คอลัมน์ T: p99 (ms)
COL_THROUGHPUT = 21     # คอลัมน์ U: Throughput (req/s)
COL_ERROR_RATE = 22     # คอลัมน์ V: Error Rate (%)
COL_EXECUTION_TOOL = 23 # คอลัมน์ W: Execution Tool
COL_STATUS = 24         # คอลัมน์ X: Status (เดิม)
COL_TESTER = 25         # คอลัมน์ Y: Tester


def load_result(json_file):
    """อ่านไฟล์ JSON ผลการทดสอบจาก k6"""
    with open(json_file, 'r', encoding='utf-8') as f:
        return json.load(f)


def update_excel(results):
    """อัปเดตผลการทดสอบลงใน Excel"""
    if not os.path.exists(EXCEL_FILE):
        print(f"ไม่พบไฟล์ Excel: {EXCEL_FILE}")
        return False

    wb = openpyxl.load_workbook(EXCEL_FILE)
    if SHEET_NAME not in wb.sheetnames:
        print(f"ไม่พบชีท '{SHEET_NAME}' ในไฟล์ Excel")
        return False

    ws = wb[SHEET_NAME]

    updated_count = 0
    for result in results:
        test_case_id = result.get('testCase')
        if not test_case_id:
            continue

        # หาแถวที่มี Test Case ID ตรงกัน
        target_row = None
        for row in range(2, ws.max_row + 1):
            cell_value = ws.cell(row=row, column=COL_TEST_CASE_ID).value
            if cell_value == test_case_id:
                target_row = row
                break

        if target_row is None:
            print(f"ไม่พบ Test Case ID '{test_case_id}' ใน Excel ข้ามไป")
            continue

        # อัปเดตคอลัมน์ต่าง ๆ
        metrics = result.get('metrics', {})

        # คอลัมน์ O: Actual Result (เดิม) — สรุปผลผ่าน/ไม่ผ่าน
        ws.cell(row=target_row, column=COL_ACTUAL_RESULT).value = (
            f"k6 run {datetime.now().strftime('%Y-%m-%d %H:%M')}: "
            f"{result.get('result', 'Not Run')} - {result.get('notes', '')}"
        )

        # คอลัมน์ P: Average Response Time (ms)
        avg = metrics.get('avgResponseTimeMs')
        ws.cell(row=target_row, column=COL_AVG_RESPONSE).value = avg

        # คอลัมน์ Q: p90 (ms)
        p90 = metrics.get('p90Ms')
        ws.cell(row=target_row, column=COL_P90).value = p90

        # คอลัมน์ R: p95 (ms)
        p95 = metrics.get('p95Ms')
        ws.cell(row=target_row, column=COL_P95).value = p95

        # คอลัมน์ S: p99 (ms)
        p99 = metrics.get('p99Ms')
        ws.cell(row=target_row, column=COL_P99).value = p99

        # คอลัมน์ T: Throughput (req/s)
        throughput = metrics.get('throughputReqPerSec')
        ws.cell(row=target_row, column=COL_THROUGHPUT).value = throughput

        # คอลัมน์ U: Error Rate (%)
        error_rate = metrics.get('errorRatePercent')
        ws.cell(row=target_row, column=COL_ERROR_RATE).value = error_rate

        # คอลัมน์ V: Execution Tool
        ws.cell(row=target_row, column=COL_EXECUTION_TOOL).value = 'k6 v2.4.0'

        # คอลัมน์ W: Status (เดิม)
        ws.cell(row=target_row, column=COL_STATUS).value = result.get('result', 'Not Run')

        # คอลัมน์ X: Tester — ถ้ายังว่างให้ใส่ชื่อผู้ทดสอบ
        tester_cell = ws.cell(row=target_row, column=COL_TESTER)
        if not tester_cell.value:
            tester_cell.value = '67160300 มนพัทธ์'

        updated_count += 1
        print(f"อัปเดต {test_case_id} เรียบร้อย (แถว {target_row}) — Status: {result.get('result')}")

    wb.save(EXCEL_FILE)
    print(f"\nอัปเดตทั้งหมด {updated_count} รายการ ลงในไฟล์ {EXCEL_FILE}")
    return True


def main():
    if len(sys.argv) > 1:
        # ระบุไฟล์ JSON เฉพาะ
        json_files = sys.argv[1:]
    else:
        # อ่านทุกไฟล์ k6-result-*.json ในโฟลเดอร์ปัจจุบัน
        json_files = sorted(glob.glob('k6-result-*.json'))

    if not json_files:
        print("ไม่พบไฟล์ผลการทดสอบจาก k6 (k6-result-*.json)")
        print("ตัวอย่าง: python update_excel_results.py k6-result-PERF-001.json")
        sys.exit(1)

    results = []
    for jf in json_files:
        if not os.path.exists(jf):
            print(f"ไม่พบไฟล์: {jf}")
            continue
        try:
            result = load_result(jf)
            results.append(result)
        except Exception as e:
            print(f"อ่านไฟล์ {jf} ไม่สำเร็จ: {e}")

    if results:
        update_excel(results)


if __name__ == '__main__':
    main()
