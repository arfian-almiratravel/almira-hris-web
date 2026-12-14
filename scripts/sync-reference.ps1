#requires -Version 5.1
# Copy selected text references from the analysis vault into docs/reference.
# Never copies evidence, screenshots, public bundles, or historical SQL.

$ErrorActionPreference = "Stop"
$source = if ($env:ALMIRA_ANALYSIS_ROOT) { $env:ALMIRA_ANALYSIS_ROOT } else { "D:\Almira-HRIS" }
$target = Join-Path (Split-Path -Parent $PSScriptRoot) "docs\reference"

if (-not (Test-Path $source)) {
    Write-Host "[ERROR] Analysis root tidak ditemukan: $source" -ForegroundColor Red
    exit 1
}

$files = @(
    "PRD.md",
    "PRD-WEBSITE.md",
    "PRD-MOBILE.md",
    "IMPLEMENTATION_PLAN.md",
    "DESIGN_SYSTEM.md",
    "UI-SPEC.md",
    "BRD.md",
    "GAPS.md",
    "TRACEABILITY.md",
    "FLOW-DATABASE-AUDIT.md",
    "technical\02-architecture.md",
    "technical\03-data-model.md",
    "technical\04-data-flows.md",
    "technical\05-security.md",
    "technical\07-quality-acceptance.md",
    "technical\09-domain-extension-map.md",
    "technical\10-approved-stack.md",
    "technical\openapi.yaml"
)

New-Item -ItemType Directory -Force -Path $target | Out-Null

$copied = 0
$missing = New-Object System.Collections.Generic.List[string]

foreach ($rel in $files) {
    $src = Join-Path $source $rel
    $dst = Join-Path $target $rel
    if (-not (Test-Path $src)) {
        Write-Host ("[MISSING] {0}" -f $rel) -ForegroundColor Yellow
        $missing.Add($rel)
        continue
    }

    $dstDir = Split-Path -Parent $dst
    New-Item -ItemType Directory -Force -Path $dstDir | Out-Null
    Copy-Item -LiteralPath $src -Destination $dst -Force
    Write-Host ("[COPIED] {0}" -f $rel) -ForegroundColor Green
    $copied++
}

Write-Host ""
Write-Host ("Selesai: {0} file disalin ke {1}" -f $copied, $target) -ForegroundColor Cyan
if ($missing.Count -gt 0) {
    Write-Host ("[WARN] Tidak ditemukan: {0}" -f ($missing -join ", ")) -ForegroundColor Yellow
    exit 1
}
exit 0
