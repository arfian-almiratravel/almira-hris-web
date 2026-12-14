#requires -Version 5.1
# Almira HRIS Web R1 - standard verification. Safe: does not migrate or mutate data.

$ErrorActionPreference = "Continue"
$root = Split-Path -Parent $PSScriptRoot
$backend = Join-Path $root "backend"
$artisan = Join-Path $backend "artisan"
$failed = New-Object System.Collections.Generic.List[string]

if (-not (Test-Path $artisan)) {
    Write-Host "[BLOCKED] backend/artisan belum ada. T04 belum dijalankan." -ForegroundColor Yellow
    Write-Host "Jangan menandai PASS. Selesaikan T01-T04 sesuai STATUS.md."
    exit 2
}

if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    Write-Host "[BLOCKED] Host PHP tidak ditemukan. Proyek ini memakai Docker." -ForegroundColor Yellow
    Write-Host "Pada T04, sesuaikan verify.ps1 agar menjalankan perintah di container proyek Almira."
    Write-Host "Jangan memakai container wadesk/hrmgo milik proyek lain."
    exit 2
}

function Invoke-Step {
    param(
        [string]$Name,
        [scriptblock]$Block
    )

    Write-Host ""
    Write-Host "== $Name ==" -ForegroundColor Cyan
    & $Block
    $code = $LASTEXITCODE
    if ($null -eq $code) { $code = 0 }
    if ($code -ne 0) {
        Write-Host ("[FAIL] {0} (exit {1})" -f $Name, $code) -ForegroundColor Red
        $script:failed.Add($Name)
    }
    else {
        Write-Host ("[PASS] {0}" -f $Name) -ForegroundColor Green
    }
}

Push-Location $backend
try {
    if (Get-Command composer -ErrorAction SilentlyContinue) {
        Invoke-Step "composer validate" { composer validate --no-check-publish }
    }
    else {
        Write-Host "[SKIP] composer tidak ditemukan" -ForegroundColor Yellow
    }

    Invoke-Step "php artisan test" { php artisan test }

    if (Test-Path (Join-Path $backend "vendor\bin\pint")) {
        Invoke-Step "pint --test" { php vendor\bin\pint --test }
    }
    else {
        Write-Host "[SKIP] Pint belum terpasang" -ForegroundColor Yellow
    }

    if ((Test-Path (Join-Path $backend "vendor\bin\phpstan")) -and (Test-Path (Join-Path $backend "phpstan.neon"))) {
        Invoke-Step "phpstan" { php vendor\bin\phpstan analyse --no-progress }
    }
    else {
        Write-Host "[SKIP] PHPStan/config belum ada" -ForegroundColor Yellow
    }

    if (Test-Path (Join-Path $backend "package.json")) {
        if (Test-Path (Join-Path $backend "node_modules")) {
            Invoke-Step "npm run build" { npm run build }
        }
        else {
            Write-Host "[BLOCKED] node_modules belum ada; jalankan npm ci" -ForegroundColor Yellow
            $failed.Add("npm ci")
        }
    }
    else {
        Write-Host "[SKIP] package.json belum ada" -ForegroundColor Yellow
    }
}
finally {
    Pop-Location
}

Write-Host ""
if ($failed.Count -gt 0) {
    Write-Host ("[RESULT] FAIL/BLOCKED: {0}" -f ($failed -join ", ")) -ForegroundColor Red
    exit 1
}

Write-Host "[RESULT] PASS - verifikasi standar lulus." -ForegroundColor Green
exit 0
