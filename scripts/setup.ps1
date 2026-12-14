#requires -Version 5.1
# Almira HRIS Web R1 - toolchain check. Does not install anything.
# Docker is a first-class option: host PHP/Composer/MySQL are not required.

$ErrorActionPreference = "Continue"
$root = Split-Path -Parent $PSScriptRoot
$missingHost = New-Object System.Collections.Generic.List[string]
$dockerAvailable = $false

Write-Host ""
Write-Host "== Almira HRIS Web R1 - toolchain check =="
Write-Host "Workspace: $root"
Write-Host ""

function Show-Tool {
    param(
        [string]$Label,
        [string]$Command,
        [string[]]$VersionArgs = @("--version")
    )

    $cmd = Get-Command $Command -ErrorAction SilentlyContinue
    if (-not $cmd) {
        Write-Host ("[MISSING-HOST] {0} ({1})" -f $Label, $Command) -ForegroundColor DarkYellow
        $script:missingHost.Add($Label)
        return
    }

    Write-Host ("[OK-HOST] {0} -> {1}" -f $Label, $cmd.Source) -ForegroundColor Green
    try {
        $out = & $Command @VersionArgs 2>&1 | Select-Object -First 2
        $out | ForEach-Object { Write-Host ("          " + $_) }
    }
    catch {
        Write-Host ("          (version check failed: {0})" -f $_.Exception.Message) -ForegroundColor Yellow
    }
}

Show-Tool "PHP" "php" @("--version")
Show-Tool "Composer" "composer" @("--version")
Show-Tool "MySQL client" "mysql" @("--version")
Show-Tool "Node.js" "node" @("--version")
Show-Tool "npm" "npm" @("--version")
Show-Tool "Git" "git" @("--version")

Write-Host ""
Write-Host "== Docker ==" -ForegroundColor Cyan
$docker = Get-Command docker -ErrorAction SilentlyContinue
if (-not $docker) {
    Write-Host "[MISSING] Docker tidak ditemukan di PATH." -ForegroundColor Yellow
}
else {
    $dockerAvailable = $true
    Write-Host ("[OK] Docker -> {0}" -f $docker.Source) -ForegroundColor Green
    try { & docker --version 2>&1 | ForEach-Object { Write-Host ("     " + $_) } } catch {}
    try { & docker compose version 2>&1 | ForEach-Object { Write-Host ("     " + $_) } } catch {}

    Write-Host ""
    Write-Host "Running containers:" -ForegroundColor Cyan
    try { & docker ps --format "table {{.Names}}\t{{.Image}}\t{{.Status}}" 2>&1 } catch {}

    Write-Host ""
    Write-Host "Compose projects:" -ForegroundColor Cyan
    try { & docker compose ls 2>&1 } catch {}
}

Write-Host ""
$backend = Join-Path $root "backend"
$artisan = Join-Path $backend "artisan"
if (Test-Path $artisan) {
    Write-Host "[INFO] backend/artisan ditemukan. Lanjutkan T04/T05 sesuai STATUS.md." -ForegroundColor Green
}
else {
    Write-Host "[INFO] backend/artisan belum ada. Ini normal: aplikasi Laravel dibuat pada T04." -ForegroundColor Cyan
}

Write-Host ""
if ($dockerAvailable) {
    Write-Host "[RESULT] Docker tersedia. Host PHP/Composer/MySQL tidak wajib." -ForegroundColor Green
    Write-Host "Gunakan container proyek sendiri. Jangan memakai/mengubah container wadesk/hrmgo milik proyek lain." -ForegroundColor Yellow
    Write-Host "T02 harus mencatat image/versi PHP, MySQL, Composer, dan Node yang dipakai container."
    exit 0
}

if ($missingHost.Count -gt 0) {
    Write-Host ("[RESULT] Docker tidak tersedia dan host tool belum lengkap: {0}" -f ($missingHost -join ", ")) -ForegroundColor Yellow
    Write-Host "Pasang Docker atau lengkapi host tool; catat di docs/01-decisions.md A02."
    exit 1
}

Write-Host "[RESULT] Host tool lengkap; Docker tidak wajib." -ForegroundColor Green
exit 0
