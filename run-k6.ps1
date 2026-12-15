# run-k6.ps1 - สคริปต์สำหรับรัน k6 Performance Tests (PERF-002 ถึง PERF-009) บน Windows PowerShell
#
# ตัวอย่างการใช้งาน:
#   .\run-k6.ps1 -Cases 002,004
#   .\run-k6.ps1 -Cases 002,004,009 -RefreshSessions -RunNo 2
#   .\run-k6.ps1 -Cases ready

param(
    [string]$BaseUrl = "http://10.80.7.17:9171",
    [int]$ConcertId = 16,
    [int]$ZoneId = 50,
    [int]$RunNo = 1,
    [string]$SessionsFile = "k6-sessions.json",
    [string[]]$Cases = @("002", "004"),
    [switch]$RefreshSessions
)

Set-Location $PSScriptRoot
New-Item -ItemType Directory -Force -Path "reports" | Out-Null

if ($Cases.Count -eq 1 -and $Cases[0] -eq "ready") {
    $Cases = @("002", "003", "004", "006", "009")
} elseif ($Cases.Count -eq 1 -and $Cases[0] -eq "all") {
    $Cases = @("002", "003", "004", "005", "006", "007", "008", "009")
}

if ($RefreshSessions) {
    Write-Host ">>> กำลังสร้าง sessions ใหม่จาก performance_test_users.md ..." -ForegroundColor Cyan
    python generate-sessions-http.py --base-url $BaseUrl --accounts-file performance_test_users.md --out $SessionsFile
}

if (-not $env:SEAT_LABELS) {
    $bookingHtml = (Invoke-WebRequest -Uri "$($BaseUrl.TrimEnd('/'))/booking?concert_id=$ConcertId" -UseBasicParsing -TimeoutSec 10).Content
    $match = [regex]::Match($bookingHtml, 'const dbZones = (\[.*?\]);')
    if ($match.Success) {
        $zones = $match.Groups[1].Value | ConvertFrom-Json
        $zone = $zones | Where-Object { [int]$_.zone_id -eq $ZoneId } | Select-Object -First 1
        if ($zone) {
            $unavail = @($zone.occupied) + @($zone.pending)
            $avail = New-Object System.Collections.Generic.List[string]
            foreach ($r in $zone.rows) {
                foreach ($c in $zone.columns) {
                    $label = "$r$c"
                    if ($unavail -notcontains $label) {
                        $avail.Add($label)
                    }
                }
            }
            $env:SEAT_LABELS = ($avail -join ",")
        }
    }
}

$sessionCount = 0
if (Test-Path $SessionsFile) {
    $sessionCount = (Get-Content $SessionsFile -Raw | ConvertFrom-Json).Count
}
$seatCount = if ($env:SEAT_LABELS) { ($env:SEAT_LABELS -split ",").Count } else { 0 }

$env:BASE_URL = $BaseUrl
$env:CONCERT_ID = "$ConcertId"
$env:ZONE_ID = "$ZoneId"
$env:K6_SESSIONS_FILE = $SessionsFile
$env:K6_ALLOW_HIGH_LOAD = "true"
$env:K6_ALLOW_DEPLOYED_TARGET = if ($BaseUrl -match "10\.80\.7\.17") { "true" } else { "false" }
$env:K6_WEB_DASHBOARD = "true"

Write-Host "========================================" -ForegroundColor Cyan
Write-Host "k6 Runner (Run #$RunNo)" -ForegroundColor Cyan
Write-Host "Target      : $BaseUrl" -ForegroundColor Cyan
Write-Host "Concert/Zone: CONCERT_ID=$ConcertId, ZONE_ID=$ZoneId (Available seats: $seatCount)" -ForegroundColor Cyan
Write-Host "Sessions    : $SessionsFile ($sessionCount sessions)" -ForegroundColor Cyan
Write-Host "Cases       : $($Cases -join ', ')" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan

foreach ($rawId in $Cases) {
    $id = $rawId -replace '^PERF-', ''
    $caseName = "PERF-$id"
    $scriptFile = "perf$id.js"

    if (-not (Test-Path $scriptFile)) {
        Write-Host "[SKIP] ไม่พบไฟล์ $scriptFile" -ForegroundColor Yellow
        continue
    }

    if (($id -in @("004", "006")) -and ($sessionCount -lt 200 -or $seatCount -lt 50)) {
        Write-Host "[SKIP] $caseName ต้องใช้ >= 200 sessions (มี $sessionCount) และ >= 50 seats (มี $seatCount)" -ForegroundColor Yellow
        continue
    }
    if ($id -eq "005" -and ($sessionCount -lt 400 -or $seatCount -lt 50)) {
        Write-Host "[SKIP] $caseName ต้องใช้ >= 400 sessions (มี $sessionCount) และ >= 50 seats (มี $seatCount)" -ForegroundColor Yellow
        continue
    }
    if ($id -eq "007" -and ($sessionCount -lt 1000 -or $seatCount -lt 50)) {
        Write-Host "[SKIP] $caseName ต้องใช้ >= 1000 sessions (มี $sessionCount) และ >= 50 seats (มี $seatCount)" -ForegroundColor Yellow
        continue
    }
    if ($id -eq "009" -and ($sessionCount -lt 200 -or $seatCount -lt 200)) {
        Write-Host "[SKIP] $caseName ต้องใช้ >= 200 sessions (มี $sessionCount) และ >= 200 seats (มี $seatCount)" -ForegroundColor Yellow
        continue
    }

    $htmlReport = "reports/report_${caseName}_run${RunNo}.html"
    $summaryJson = "reports/summary_${caseName}_run${RunNo}.json"
    $rawJson = "reports/raw_${caseName}_run${RunNo}.json"

    Write-Host "`n>>> กำลังรัน $caseName ($scriptFile) ..." -ForegroundColor Yellow
    $env:K6_WEB_DASHBOARD_EXPORT = $htmlReport

    k6 run --summary-export=$summaryJson --out "json=$rawJson" $scriptFile

    if ($LASTEXITCODE -eq 0) {
        Write-Host "[PASS] $caseName เสร็จสมบูรณ์ -> $htmlReport" -ForegroundColor Green
    } else {
        Write-Host "[WARN/FAIL] $caseName จบการทำงาน (Exit Code: $LASTEXITCODE) -> $htmlReport" -ForegroundColor Red
    }
}
