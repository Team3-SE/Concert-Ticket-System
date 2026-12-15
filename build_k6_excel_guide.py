from pathlib import Path

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT, WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor


OUTPUT = Path(r"C:\Github\k6-ptc-tests\outputs\k6_excel_report_guide_full.docx")


def set_cell_shading(cell, fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:fill"), fill)
    tc_pr.append(shd)


def set_cell_text(cell, text, bold=False, color=None):
    cell.text = ""
    p = cell.paragraphs[0]
    p.paragraph_format.space_after = Pt(0)
    r = p.add_run(text)
    r.bold = bold
    r.font.name = "Times New Roman"
    r._element.rPr.rFonts.set(qn("w:eastAsia"), "Times New Roman")
    if color:
        r.font.color.rgb = RGBColor(*color)


def add_bullet(doc, title, detail):
    p = doc.add_paragraph(style="List Bullet")
    p.paragraph_format.space_after = Pt(3)
    r = p.add_run(title)
    r.bold = True
    p.add_run(detail)


def add_number(doc, title, detail):
    p = doc.add_paragraph(style="List Number")
    p.paragraph_format.space_after = Pt(4)
    r = p.add_run(title)
    r.bold = True
    p.add_run(detail)


def add_code(doc, code):
    p = doc.add_paragraph()
    p.paragraph_format.left_indent = Inches(0.25)
    p.paragraph_format.space_before = Pt(2)
    p.paragraph_format.space_after = Pt(6)
    p.paragraph_format.line_spacing = 1
    r = p.add_run(code)
    r.font.name = "Courier New"
    r._element.rPr.rFonts.set(qn("w:eastAsia"), "Courier New")
    r.font.size = Pt(9)


def add_link(paragraph, text, url):
    from docx.opc.constants import RELATIONSHIP_TYPE as RT
    r_id = paragraph.part.relate_to(url, RT.HYPERLINK, is_external=True)
    hyperlink = OxmlElement("w:hyperlink")
    hyperlink.set(qn("r:id"), r_id)
    r = OxmlElement("w:r")
    r_pr = OxmlElement("w:rPr")
    color = OxmlElement("w:color")
    color.set(qn("w:val"), "0563C1")
    r_pr.append(color)
    underline = OxmlElement("w:u")
    underline.set(qn("w:val"), "single")
    r_pr.append(underline)
    r.append(r_pr)
    t = OxmlElement("w:t")
    t.text = text
    r.append(t)
    hyperlink.append(r)
    paragraph._p.append(hyperlink)


def main():
    OUTPUT.parent.mkdir(parents=True, exist_ok=True)
    doc = Document()
    section = doc.sections[0]
    section.top_margin = Inches(0.75)
    section.bottom_margin = Inches(0.75)
    section.left_margin = Inches(0.8)
    section.right_margin = Inches(0.8)

    normal = doc.styles["Normal"]
    normal.font.name = "Times New Roman"
    normal._element.rPr.rFonts.set(qn("w:eastAsia"), "Times New Roman")
    normal.font.size = Pt(12)
    normal.paragraph_format.line_spacing = 1.1
    normal.paragraph_format.space_after = Pt(6)

    title = doc.add_paragraph(style="Title")
    title.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = title.add_run("คู่มือการใช้งานและการกรอกผล k6 Excel Report")
    run.font.name = "Times New Roman"
    run._element.rPr.rFonts.set(qn("w:eastAsia"), "Times New Roman")
    run.font.size = Pt(18)
    title_style = doc.styles["Title"]
    for border in title_style.element.xpath("./w:pPr/w:pBdr/w:bottom"):
        border.set(qn("w:val"), "nil")

    intro = doc.add_paragraph()
    intro.add_run("วัตถุประสงค์: ").bold = True
    intro.add_run("ใช้บันทึกผลการรันทดสอบประสิทธิภาพด้วย k6 และเก็บลิงก์หลักฐานของแต่ละรอบการทดสอบในไฟล์ Excel")

    doc.add_heading("ภาพรวมไฟล์ Excel", level=1)
    doc.add_paragraph("ไฟล์รายงานประกอบด้วย 4 ชีต โดยใช้ชีต k6_Report เป็นจุดหลักสำหรับบันทึกผลการรันแต่ละครั้ง")
    overview = doc.add_table(rows=1, cols=2)
    overview.alignment = WD_TABLE_ALIGNMENT.CENTER
    overview.style = "Table Grid"
    for cell, text in zip(overview.rows[0].cells, ["ชีต", "หน้าที่"]):
        set_cell_text(cell, text, True, (255, 255, 255))
        set_cell_shading(cell, "1F4E78")
    rows = [
        ("นิยาม", "คำอธิบายรูปแบบทดสอบ คอลัมน์ สถานะ และศัพท์ k6"),
        ("Performance_Test", "กรณีทดสอบ PERF-002 ถึง PERF-009 พร้อมเกณฑ์ผ่าน/ไม่ผ่าน"),
        ("k6_Report", "บันทึกการรันแต่ละครั้ง ลิงก์รายงาน และสถานะผล"),
        ("Traceability_Matrix", "เชื่อม Requirement กับ Test Case และสถานะผลทดสอบ"),
    ]
    for i, (a, b) in enumerate(rows):
        cells = overview.add_row().cells
        set_cell_text(cells[0], a, True)
        set_cell_text(cells[1], b)
        if i % 2 == 1:
            for c in cells:
                set_cell_shading(c, "EAF2F8")

    doc.add_heading("คู่มือตั้งค่าและรันตั้งแต่ต้นจนจบ", level=1)
    doc.add_paragraph("สคริปต์ชุดนี้ถูกตั้งข้อจำกัดให้รันได้เฉพาะระบบทดสอบบนเครื่องเดียวกัน (localhost หรือ 127.0.0.1) เพื่อป้องกันการยิงโหลดไปยังระบบภายนอกโดยไม่ตั้งใจ")

    doc.add_heading("1. เตรียมเครื่องมือ", level=2)
    doc.add_paragraph("สำหรับ Windows ให้เปิด PowerShell แบบปกติ แล้วติดตั้ง k6 ด้วย Windows Package Manager")
    add_code(doc, "winget install k6 --source winget")
    doc.add_paragraph("ปิดและเปิด PowerShell ใหม่ จากนั้นตรวจสอบการติดตั้ง")
    add_code(doc, "k6 version")
    p = doc.add_paragraph("คำสั่งติดตั้งอ้างอิงจาก ")
    add_link(p, "เอกสารติดตั้ง k6 ของ Grafana", "https://grafana.com/docs/k6/latest/set-up/install-k6/")
    p.add_run(" สำหรับ PERF-008 ให้ติดตั้ง Google Chrome หรือเบราว์เซอร์ Chromium ด้วย")
    p = doc.add_paragraph()
    add_link(p, "ข้อกำหนดของ k6 browser", "https://grafana.com/docs/k6/latest/using-k6-browser/")

    doc.add_heading("2. เตรียมระบบทดสอบในเครื่อง", level=2)
    add_number(doc, "เปิดระบบ Concert แบบ local: ", "ให้หน้าเว็บเปิดได้ที่ http://127.0.0.1:8080 ก่อนเริ่มทดสอบ")
    add_number(doc, "เตรียมฐานข้อมูลทดสอบที่รีเซ็ตได้: ", "การทดสอบจองที่นั่งสร้าง pending booking และถือที่นั่ง 10 นาที จึงควรใช้ข้อมูลสำหรับทดสอบเท่านั้น")
    add_number(doc, "เตรียมข้อมูลจริงในฐานทดสอบ: ", "ต้องมี CONCERT_ID และ ZONE_ID ที่เป็นตัวเลข; SEAT_LABELS ต้องเป็นชื่อที่นั่งไม่ซ้ำกันในโซนเดียวกัน")
    add_number(doc, "เตรียมผู้ใช้ทดสอบ: ", "การทดสอบจองที่นั่งต้องมี session ที่ล็อกอินแล้ว พร้อม cookie และ CSRF token ที่ตรงกัน; ห้ามใส่หรือ commit ข้อมูลเหล่านี้ลง Git")
    doc.add_paragraph("จำนวนขั้นต่ำที่ต้องเตรียม: PERF-004 และ PERF-006 ต้องมี 200 sessions; PERF-005 ต้องมี 400; PERF-007 ต้องมี 1,000; PERF-009 ต้องมี 200 sessions และที่นั่งไม่ซ้ำ 200 ที่นั่ง")

    doc.add_heading("3. เปิดโฟลเดอร์โปรเจกต์และตั้งค่า", level=2)
    doc.add_paragraph("เปิด PowerShell แล้วไปยังโฟลเดอร์สคริปต์")
    add_code(doc, "cd C:\\Github\\k6-ptc-tests\nNew-Item -ItemType Directory -Force -Path reports")
    doc.add_paragraph("ตั้งค่า environment variables ตัวอย่างด้านล่าง โดยแทนค่าตัวอย่างด้วยข้อมูลจากฐานข้อมูลทดสอบในเครื่อง")
    add_code(doc, "$env:BASE_URL = \"http://127.0.0.1:8080\"\n$env:CONCERT_ID = \"123\"\n$env:ZONE_ID = \"456\"\n$env:SEAT_LABELS = \"A1,A2,A3,A4,A5\"\n$env:K6_ALLOW_HIGH_LOAD = \"true\"")
    doc.add_paragraph("สำหรับกรณีจองที่นั่ง ให้ตั้ง K6_SESSIONS เป็น JSON array ของ session ทดสอบ ตัวอย่างนี้เป็นรูปแบบเท่านั้น ไม่ใช่ token ที่ใช้งานได้จริง")
    add_code(doc, "$env:K6_SESSIONS = '[{\"cookieHeader\":\"concert_session=LOCAL_TEST_SESSION\",\"csrfToken\":\"LOCAL_TEST_CSRF\"}]'")
    doc.add_paragraph("หมายเหตุ: จำนวน object ใน K6_SESSIONS ต้องเพียงพอกับ VU ของกรณีที่จะรัน และ cookie ของแต่ละ object ต้องไม่ซ้ำกัน")

    doc.add_heading("4. ทดลองรันกรณีแรก", level=2)
    doc.add_paragraph("เริ่มด้วย PERF-002 เพื่อตรวจว่าการเชื่อมต่อและค่า CONCERT_ID ถูกต้อง โดยสคริปต์จะสร้าง HTML, summary JSON และ raw JSON ไว้ในโฟลเดอร์ reports")
    add_code(doc, "$env:K6_WEB_DASHBOARD = \"true\"\n$env:K6_WEB_DASHBOARD_EXPORT = \"reports/report_PERF-002_run1.html\"\nk6 run --summary-export=reports/summary_PERF-002_run1.json --out json=reports/raw_PERF-002_run1.json perf002.js")
    doc.add_paragraph("เมื่อจบการรัน ให้ดู exit code และเปิดไฟล์ HTML ใน reports ก่อนสรุปว่า Pass หรือ Fail")

    doc.add_heading("5. เลือกกรณีทดสอบให้เหมาะกับข้อมูลที่เตรียม", level=2)
    cases = doc.add_table(rows=1, cols=3)
    cases.style = "Table Grid"
    cases.alignment = WD_TABLE_ALIGNMENT.CENTER
    for cell, text in zip(cases.rows[0].cells, ["Test Case", "คำสั่ง", "สิ่งที่ต้องเตรียมเพิ่ม"]):
        set_cell_text(cell, text, True, (255, 255, 255))
        set_cell_shading(cell, "1F4E78")
    case_data = [
        ("PERF-002", "k6 run perf002.js", "CONCERT_ID"),
        ("PERF-003", "k6 run perf003.js", "CONCERT_ID, ZONE_ID"),
        ("PERF-004", "k6 run perf004.js", "200 sessions, 50 ที่นั่ง"),
        ("PERF-005", "k6 run perf005.js", "400 sessions, 50 ที่นั่ง"),
        ("PERF-006", "k6 run perf006.js", "200 sessions, 50 ที่นั่ง"),
        ("PERF-007", "k6 run perf007.js", "1,000 sessions, 50 ที่นั่ง"),
        ("PERF-008", "k6 run perf008.js", "Chrome/Chromium, CONCERT_ID"),
        ("PERF-009", "k6 run perf009.js", "200 sessions, 200 ที่นั่ง, scheduler ทำงาน"),
    ]
    for i, row_data in enumerate(case_data):
        cells = cases.add_row().cells
        for cell, value in zip(cells, row_data):
            set_cell_text(cell, value)
        if i % 2 == 1:
            for c in cells:
                set_cell_shading(c, "EAF2F8")

    doc.add_heading("6. ตรวจผลและบันทึกลง Excel", level=2)
    doc.add_paragraph("เปิดไฟล์ report_PERF-xxx_runN.html เพื่อตรวจค่า p95, Error Rate, Throughput และ threshold; จากนั้นนำชื่อไฟล์หรือลิงก์ไปกรอกในชีต k6_Report ตามขั้นตอนด้านล่าง")
    doc.add_paragraph("ข้อควรระวัง: run-all.ps1 และ run-all.sh ในโปรเจกต์ตั้งค่า Base URL เริ่มต้นเป็น staging.example.com ซึ่งขัดกับ config.js ที่อนุญาตเฉพาะ local URL และยังไม่ได้ตั้งค่า ID/session ที่จำเป็น จึงให้ใช้คำสั่งรันรายกรณีด้านบนจนกว่าจะปรับ runner ให้รับข้อมูล local ครบถ้วน")

    doc.add_heading("ขั้นตอนการใช้งาน", level=1)
    add_number(doc, "เลือกกรณีทดสอบ: ", "เปิดชีต Performance_Test เพื่อตรวจ Test Case, จำนวน VU, ระยะเวลา และเกณฑ์ Expected Result ก่อนรัน")
    add_number(doc, "รันสคริปต์ k6: ", "สร้างไฟล์สรุปและรายงานไว้ในตำแหน่งที่ทีมเข้าถึงได้")
    add_number(doc, "บันทึกผล: ", "เปิดชีต k6_Report แล้วกรอกข้อมูลหนึ่งการรันต่อหนึ่งแถว")
    add_number(doc, "ตรวจสถานะ: ", "เลือก Pass เฉพาะเมื่อผ่านเกณฑ์ทุกข้อและมี Report Link แล้วเท่านั้น")
    add_number(doc, "รันซ้ำ: ", "เพิ่มแถวใหม่ ห้ามเขียนทับผลเดิม และเพิ่ม Run No. เป็น 2, 3, …")

    doc.add_heading("คำสั่ง k6 ที่ใช้บ่อย", level=1)
    doc.add_paragraph("แทนที่ perf002.js ด้วยชื่อสคริปต์ของกรณีทดสอบที่ต้องการ")
    add_bullet(doc, "สรุปผล JSON: ", "ใช้สำหรับเก็บค่าที่ k6 สรุปหลังรัน")
    add_code(doc, "k6 run --summary-export=summary_PERF-002_run1.json perf002.js")
    add_bullet(doc, "รายงาน HTML: ", "ใช้เปิดดูรายละเอียดผลการรันในเบราว์เซอร์")
    add_code(doc, "K6_WEB_DASHBOARD=true K6_WEB_DASHBOARD_EXPORT=report_PERF-002_run1.html k6 run perf002.js")
    add_bullet(doc, "ข้อมูลดิบ: ", "ใช้เมื่อจำเป็นต้องวิเคราะห์ request รายรายการ")
    add_code(doc, "k6 run --out json=raw_PERF-002_run1.json perf002.js")

    doc.add_heading("วิธีกรอกชีต k6_Report", level=1)
    doc.add_paragraph("เริ่มกรอกตั้งแต่คอลัมน์ D ถึง M; คอลัมน์ B และ C ดึง Scenario และ Test Type ให้อัตโนมัติ จึงไม่ต้องแก้ไข")
    fields = doc.add_table(rows=1, cols=3)
    fields.alignment = WD_TABLE_ALIGNMENT.CENTER
    fields.style = "Table Grid"
    for cell, text in zip(fields.rows[0].cells, ["คอลัมน์", "กรอกอะไร", "ตัวอย่าง"]):
        set_cell_text(cell, text, True, (255, 255, 255))
        set_cell_shading(cell, "1F4E78")
    data = [
        ("A Test Case ID", "เลือกจาก Dropdown", "PERF-002"),
        ("D Run No.", "ลำดับการรันของ Test Case เดิม", "1"),
        ("E Execution Date", "วันที่รัน", "03/12/2026"),
        ("F Tester", "ชื่อผู้ทดสอบ", "ชื่อผู้ทดสอบ"),
        ("G Environment / Base URL", "URL ของระบบที่ทดสอบ", "https://staging.example.com"),
        ("H k6 Version", "ผลจากคำสั่ง k6 version", "v1.0.0"),
        ("I Report Link", "ลิงก์ HTML, Grafana หรือ k6 Cloud", "ลิงก์ report_PERF-002_run1.html"),
        ("J Summary Export", "ชื่อไฟล์หรือ URL สรุป JSON", "summary_PERF-002_run1.json"),
        ("K Raw Output", "ชื่อไฟล์หรือ URL JSON/CSV (ถ้ามี)", "raw_PERF-002_run1.json"),
        ("L Result", "เลือก Pass, Fail, Blocked หรือ Not Run", "Pass"),
        ("M Notes", "สรุปค่าที่สำคัญหรือปัญหาที่พบ", "p95 1,240 ms, Error Rate 0.2%"),
    ]
    for i, row_data in enumerate(data):
        cells = fields.add_row().cells
        for cell, value in zip(cells, row_data):
            set_cell_text(cell, value)
            cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.TOP
        if i % 2 == 1:
            for c in cells:
                set_cell_shading(c, "EAF2F8")

    doc.add_heading("ตัวอย่างการกรอก PERF-002", level=1)
    doc.add_paragraph("PERF-002 เป็น Load Test สำหรับผู้ใช้พร้อมกัน 200 คน โดยเกณฑ์หลักคือ API p95 ไม่เกิน 2,000 ms และ Error Rate ไม่เกิน 1%")
    example = doc.add_table(rows=1, cols=2)
    example.style = "Table Grid"
    example.alignment = WD_TABLE_ALIGNMENT.CENTER
    for cell, text in zip(example.rows[0].cells, ["ช่อง", "ตัวอย่างข้อมูล"]):
        set_cell_text(cell, text, True, (255, 255, 255))
        set_cell_shading(cell, "1F4E78")
    ex_data = [
        ("A18", "PERF-002"), ("D18", "1"), ("E18", "03/12/2026"),
        ("G18", "https://staging.example.com"), ("H18", "v1.0.0"),
        ("I18", "ลิงก์ report_PERF-002_run1.html"),
        ("J18", "summary_PERF-002_run1.json"), ("L18", "Pass"),
        ("M18", "p95 1,240 ms; Error Rate 0.2%"),
    ]
    for i, row_data in enumerate(ex_data):
        cells = example.add_row().cells
        set_cell_text(cells[0], row_data[0], True)
        set_cell_text(cells[1], row_data[1])
        if i % 2 == 1:
            for c in cells:
                set_cell_shading(c, "EAF2F8")

    doc.add_heading("ข้อควรระวัง", level=1)
    add_bullet(doc, "ห้ามเลือก Pass โดยไม่มี Report Link: ", "Report Link เป็นหลักฐานประกอบการยืนยันผล")
    add_bullet(doc, "409 SEAT_UNAVAILABLE: ", "ถือเป็นผลลัพธ์ทางธุรกิจที่ถูกต้อง ไม่ให้นับเป็น Error สำหรับกรณีที่ระบุไว้")
    add_bullet(doc, "เก็บไฟล์ในจุดที่ทีมเข้าถึงได้: ", "เช่น Drive, CI artifact, Git artifact, Grafana หรือ Grafana Cloud k6")
    add_bullet(doc, "ตรวจ Expected Result เสมอ: ", "ค่า Pass/Fail อ้างอิงเกณฑ์เฉพาะของแต่ละ Test Case ในชีต Performance_Test")

    doc.add_heading("แหล่งอ้างอิง", level=1)
    doc.add_paragraph("ไฟล์ Excel: C:\\Github\\k6-ptc-tests\\2569-11-28_PTC_V1.0.0.xlsx")
    doc.add_paragraph("อ้างอิงชีต: นิยาม, k6_Report และ Performance_Test")

    for section in doc.sections:
        footer = section.footer.paragraphs[0]
        footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
        footer.add_run("คู่มือ k6 Excel Report")

    doc.save(OUTPUT)
    print(OUTPUT)


if __name__ == "__main__":
    main()
