# run-k6.ps1 - สคริปต์สำหรับรัน k6 Performance Tests (PERF-001 ถึง PERF-007 ตาม V1.19.0) บน Windows PowerShell
# อ้างอิง: 2569-12-25_PTC_V1_19_0.xlsx
#
# ตัวอย่างการใช้งาน:
#   .\run-k6.ps1 -Cases 001
#   .\run-k6.ps1 -Cases 003,004 -RefreshSessions -RunNo 1
#   .\run-k6.ps1 -Cases all -EnableBrowserProbe

param(
    [string]$BaseUrl = "http://dekdee2.informatics.buu.ac.th:9171",
    [string]$PaymockUrl = "",
    [int]$ConcertId = 14,
    [int]$ZoneId = 40,
    [int]$RunNo = 1,
    [string]$SessionsFile = "k6-sessions.json",
    [string]$ZoneSeatsFile = "k6-zone-seats.json",
    [string[]]$Cases = @("001"),
    [switch]$RefreshSessions,
    [switch]$EnableBrowserProbe
)

Set-Location $PSScriptRoot
New-Item -ItemType Directory -Force -Path "reports" | Out-Null
New-Item -ItemType Directory -Force -Path "reports/screenshots" | Out-Null

if (-not $PaymockUrl) {
    $PaymockUrl = if ($BaseUrl -match "dekdee2\.informatics\.buu\.ac\.th") { "http://dekdee2.informatics.buu.ac.th:9170" } else { "http://127.0.0.1:8081" }
}

if ($Cases.Count -eq 1 -and ($Cases[0] -eq "ready" -or $Cases[0] -eq "all")) {
    $Cases = @("001", "002", "003", "004", "005", "006", "007")
}

if ($RefreshSessions) {
    Write-Host ">>> กำลังสร้าง sessions ใหม่จาก performance_test_users.md ..." -ForegroundColor Cyan
    python generate-sessions-http.py --base-url $BaseUrl --accounts-file performance_test_users.md --out $SessionsFile
}

$seatedZoneCount = 0
$zone0SeatCount = 0
$totalSeatCount = 0

try {
    $bookingHtml = (Invoke-WebRequest -Uri "$($BaseUrl.TrimEnd('/'))/booking?concert_id=$ConcertId" -UseBasicParsing -TimeoutSec 10).Content
    $match = [regex]::Match($bookingHtml, 'const dbZones = (\[.*?\]);')
    if ($match.Success) {
        $zones = $match.Groups[1].Value | ConvertFrom-Json
        $pools = @()
        foreach ($z in $zones) {
            if ($z.zone_type -eq "STANDING") { continue }
            $unavail = @($z.occupied) + @($z.pending)
            $avail = New-Object System.Collections.Generic.List[string]
            foreach ($r in $z.rows) {
                foreach ($c in $z.columns) {
                    $label = "$r$c"
                    if ($unavail -notcontains $label) {
                        $avail.Add($label)
                    }
                }
            }
            if ($avail.Count -gt 0) {
                $pools += [PSCustomObject]@{
                    zoneId   = [int]$z.zone_id
                    zoneName = [string]$z.name
                    seats    = $avail.ToArray()
                }
            }
        }
        $pools = $pools | Sort-Object @{Expression = { -$_.seats.Count }}, @{Expression = { if ($_.zoneId -eq $ZoneId) { 0 } else { 1 } }}
        $jsonText = $pools | ConvertTo-Json -Depth 4 -Compress
        [System.IO.File]::WriteAllText((Join-Path $PSScriptRoot $ZoneSeatsFile), $jsonText, (New-Object System.Text.UTF8Encoding($false)))
        $seatedZoneCount = $pools.Count
        if ($seatedZoneCount -gt 0) {
            $zone0SeatCount = $pools[0].seats.Count
            $totalSeatCount = ($pools | ForEach-Object { $_.seats.Count } | Measure-Object -Sum).Sum
            if (-not $env:SEAT_LABELS) { $env:SEAT_LABELS = ($pools[0].seats -join ",") }
            $env:SEATED_ZONE_NAME = $pools[0].zoneName
        }
    }
} catch {
    Write-Host "[WARN] ไม่สามารถดึงผังโซนจาก $BaseUrl ได้อัตโนมัติ: $_" -ForegroundColor Yellow
}

$MinSeatsPerZone1040 = 1040
$Perf005MinZones = 2
$Perf005MinTotalSeats = $Perf005MinZones * $MinSeatsPerZone1040
$Perf006MinZones = 5
$Perf006MinTotalSeats = $Perf006MinZones * $MinSeatsPerZone1040

$zones200Count = 0
$zones800Count = 0
$zones1040Count = 0
if (Test-Path $ZoneSeatsFile) {
    try {
        $zonePools = Get-Content $ZoneSeatsFile -Raw | ConvertFrom-Json
        if ($zonePools) {
            $seatedZoneCount = $zonePools.Count
            $zone0SeatCount = ($zonePools | ForEach-Object { $_.seats.Count } | Measure-Object -Maximum).Maximum
            $totalSeatCount = ($zonePools | ForEach-Object { $_.seats.Count } | Measure-Object -Sum).Sum
            $zones200Count = @($zonePools | Where-Object { $_.seats.Count -ge 200 }).Count
            $zones800Count = @($zonePools | Where-Object { $_.seats.Count -ge 800 }).Count
            $zones1040Count = @($zonePools | Where-Object { $_.seats.Count -ge $MinSeatsPerZone1040 }).Count
        }
    } catch {
        Write-Host "[WARN] อ่านไฟล์ $ZoneSeatsFile ไม่สำเร็จ: $_" -ForegroundColor Yellow
    }
}

$sessionCount = 0
if (Test-Path $SessionsFile) {
    $sessionCount = (Get-Content $SessionsFile -Raw | ConvertFrom-Json).Count
}

$env:BASE_URL = $BaseUrl
$env:PAYMOCK_URL = $PaymockUrl
$env:CONCERT_ID = "$ConcertId"
$env:ZONE_ID = "$ZoneId"
$env:ZONE_SEATS_FILE = $ZoneSeatsFile
$env:K6_SESSIONS_FILE = $SessionsFile
$env:ENABLE_BROWSER_PROBE = if ($EnableBrowserProbe) { "true" } else { "false" }
if ($EnableBrowserProbe) {
    if (-not $env:K6_BROWSER_EXECUTABLE_PATH) {
        $browserCandidates = @(
            "C:\Program Files\Google\Chrome\Application\chrome.exe",
            "C:\Program Files (x86)\Google\Chrome\Application\chrome.exe",
            "C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe",
            "C:\Program Files\Microsoft\Edge\Application\msedge.exe"
        )
        foreach ($candidate in $browserCandidates) {
            if (Test-Path $candidate) {
                $env:K6_BROWSER_EXECUTABLE_PATH = $candidate
                break
            }
        }
    }
    if (-not $env:K6_BROWSER_HEADLESS) { $env:K6_BROWSER_HEADLESS = "true" }
    if (-not $env:BROWSER_SCREENSHOT) { $env:BROWSER_SCREENSHOT = "true" }
    if (-not $env:BROWSER_SCREENSHOT_DIR) { $env:BROWSER_SCREENSHOT_DIR = "reports/screenshots" }
}
$env:K6_ALLOW_HIGH_LOAD = "true"
$env:K6_ALLOW_DEPLOYED_TARGET = if ($BaseUrl -match "dekdee2\.informatics\.buu\.ac\.th") { "true" } else { "false" }
$env:K6_WEB_DASHBOARD = "true"

Write-Host "========================================" -ForegroundColor Cyan
Write-Host "k6 Runner (Run #$RunNo)" -ForegroundColor Cyan
Write-Host "Target       : $BaseUrl | PayMock: $PaymockUrl" -ForegroundColor Cyan
Write-Host "Concert/Zone : CONCERT_ID=$ConcertId, ZONE_ID=$ZoneId (Zones: $seatedZoneCount, Zone0: $zone0SeatCount, Total: $totalSeatCount)" -ForegroundColor Cyan
Write-Host "Sessions     : $SessionsFile ($sessionCount sessions)" -ForegroundColor Cyan
Write-Host "Browser Probe: $($env:ENABLE_BROWSER_PROBE) $(if ($EnableBrowserProbe) { "($($env:K6_BROWSER_EXECUTABLE_PATH))" })" -ForegroundColor Cyan
Write-Host "Cases        : $($Cases -join ', ')" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan

foreach ($rawId in $Cases) {
    $id = $rawId -replace '^PERF-', ''
    $caseName = "PERF-$id"
    $scriptFile = "perf$id.js"

    if (-not (Test-Path $scriptFile)) {
        Write-Host "[SKIP] ไม่พบไฟล์ $scriptFile" -ForegroundColor Yellow
        continue
    }

    if ($id -eq "001" -and ($sessionCount -lt 200 -or $zones200Count -lt 1 -or $totalSeatCount -lt 1040)) {
        Write-Host "[SKIP] $caseName ต้องใช้ >= 200 sessions ($sessionCount), >= 1 โซนที่มี >= 200 seats ($zones200Count) และ >= 1,040 seats รวม ($totalSeatCount)" -ForegroundColor Yellow
        continue
    }
    if ($id -eq "002" -and ($sessionCount -lt 3000 -or $zones200Count -lt 15 -or $totalSeatCount -lt 3000)) {
        Write-Host "[SKIP] $caseName ต้องใช้ >= 3000 sessions ($sessionCount), >= 15 โซนที่มี >= 200 seats ($zones200Count) และ >= 3000 seats ($totalSeatCount)" -ForegroundColor Yellow
        continue
    }
    if (($id -eq "003" -or $id -eq "004") -and ($sessionCount -lt 200 -or $zones800Count -lt 1 -or $totalSeatCount -lt 1040)) {
        Write-Host "[SKIP] $caseName ต้องใช้ >= 200 sessions ($sessionCount), >= 1 โซนที่มี >= 800 seats ($zones800Count) และ >= 1,040 seats รวม ($totalSeatCount)" -ForegroundColor Yellow
        continue
    }
    if ($id -eq "005" -and ($sessionCount -lt 400 -or $zones1040Count -lt $Perf005MinZones -or $totalSeatCount -lt $Perf005MinTotalSeats)) {
        Write-Host "[SKIP] $caseName ต้องใช้ >= 400 sessions ($sessionCount), >= $Perf005MinZones โซนที่มี >= $MinSeatsPerZone1040 seats ($zones1040Count) และ >= $Perf005MinTotalSeats seats ($totalSeatCount)" -ForegroundColor Yellow
        continue
    }
    if ($id -eq "006" -and ($sessionCount -lt 1000 -or $zones1040Count -lt $Perf006MinZones -or $totalSeatCount -lt $Perf006MinTotalSeats)) {
        Write-Host "[SKIP] $caseName ต้องใช้ >= 1000 sessions ($sessionCount), >= $Perf006MinZones โซนที่มี >= $MinSeatsPerZone1040 seats ($zones1040Count) และ >= $Perf006MinTotalSeats seats ($totalSeatCount)" -ForegroundColor Yellow
        continue
    }
    if ($id -eq "007" -and ($sessionCount -lt 1000 -or $zones200Count -lt 5 -or $totalSeatCount -lt 1040)) {
        Write-Host "[SKIP] $caseName ต้องใช้ >= 1000 sessions ($sessionCount), >= 5 โซนที่มี >= 200 seats ($zones200Count) และ >= 1,040 seats ($totalSeatCount)" -ForegroundColor Yellow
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
