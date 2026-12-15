# สคริปต์รัน k6 ครบทั้ง 8 เคส (PERF-002 ถึง PERF-009) บน Windows PowerShell
# วิธีใช้: .\run-all.ps1 -BaseUrl "https://staging.example.com" -RunNo 1

param(
    [string]$BaseUrl = "https://staging.example.com",
    [int]$RunNo = 1,
    [string[]]$Cases = @("002", "003", "004", "005", "006", "007", "008", "009")
)

New-Item -ItemType Directory -Force -Path "reports" | Out-Null

$env:BASE_URL = $BaseUrl
$env:K6_WEB_DASHBOARD = "true"

Write-Host "========================================" -ForegroundColor Cyan
Write-Host "เริ่มรัน k6 Performance Tests (Run #$RunNo)" -ForegroundColor Cyan
Write-Host "Target URL: $BaseUrl" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan

foreach ($id in $Cases) {
    $caseName = "PERF-$id"
    $scriptFile = "perf$id.js"
    $htmlReport = "reports/report_${caseName}_run${RunNo}.html"
    $summaryJson = "reports/summary_${caseName}_run${RunNo}.json"
    $rawJson = "reports/raw_${caseName}_run${RunNo}.json"

    Write-Host "`n>>> กำลังรัน $caseName ($scriptFile) ..." -ForegroundColor Yellow
    $env:K6_WEB_DASHBOARD_EXPORT = $htmlReport

    k6 run --summary-export=$summaryJson --out json=$rawJson $scriptFile

    if ($LASTEXITCODE -eq 0) {
        Write-Host "[PASS] $caseName เสร็จสมบูรณ์ -> $htmlReport" -ForegroundColor Green
    } else {
        Write-Host "[WARN/FAIL] $caseName จบการทำงาน (Exit Code: $LASTEXITCODE) -> ดูผลที่ $htmlReport" -ForegroundColor Red
    }
}

Write-Host "`nเสร็จสิ้นการรันทั้งหมด! ไฟล์รายงานทั้งหมดอยู่ในโฟลเดอร์ reports/" -ForegroundColor Cyan
