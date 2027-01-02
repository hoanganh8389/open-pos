$ErrorActionPreference = 'Stop'

$pluginRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$pluginName = Split-Path -Leaf $pluginRoot
$parentDir = Split-Path -Parent $pluginRoot

$stageRoot = Join-Path $parentDir ('__release_stage_' + [guid]::NewGuid().ToString('N'))
$stageDir = Join-Path $stageRoot $pluginName
$zipPath = Join-Path $parentDir ($pluginName + '-release.zip')

$excludeDirs = @(
    '.git',
    '.github',
    'node_modules',
    # [2026-12-22] Bỏ cả docs/ khỏi gói phát hành: tài liệu dev (có docs/tailieuviettel.text chứa JWT mẫu Viettel đã ký).
    # Mã chạy không đọc tệp nào trong docs/ (đã rà PHP / JS / React). Đường dẫn đầy đủ: chỉ docs/ ở gốc plugin.
    (Join-Path $pluginRoot 'docs'),
    # [2027-01-02 Võ Hoàng] G11 — app máy tính (Electron) ở desktop/ là sản phẩm riêng, không vào gói plugin WP (đóng góp)
    (Join-Path $pluginRoot 'desktop'),
    '.agents'
)

$excludeFiles = @(
    'tgs_pos.zip',
    'tgs_pos-wp.zip',
    'tgs_pos-release.zip'
)

New-Item -ItemType Directory -Path $stageDir | Out-Null

$robocopyArgs = @(
    $pluginRoot,
    $stageDir,
    '/E',
    '/XD'
) + $excludeDirs + @(
    '/XF'
) + $excludeFiles

& robocopy @robocopyArgs | Out-Null

if ($LASTEXITCODE -gt 7) {
    throw "robocopy failed with exit code $LASTEXITCODE"
}

# [2026-11-18 Võ Hoàng] Máy bán React nằm ở react/: bản phát hành chỉ giữ react/dist (bản build), bỏ mã nguồn + node_modules.
$reactStage = Join-Path $stageDir 'react'
if (Test-Path $reactStage) {
    if (-not (Test-Path (Join-Path $reactStage 'dist\manifest.json')) -and -not (Test-Path (Join-Path $reactStage 'dist\.vite\manifest.json'))) {
        throw "Thiếu bản build React: chạy npm ci; npm run build trong react/ trước khi đóng gói"
    }
    Get-ChildItem -LiteralPath $reactStage -Force | Where-Object { $_.Name -ne 'dist' } | Remove-Item -Recurse -Force
}

if (Test-Path $zipPath) {
    Remove-Item -LiteralPath $zipPath -Force
}

& tar.exe -a -cf $zipPath -C $stageRoot $pluginName

if ($LASTEXITCODE -ne 0 -or !(Test-Path $zipPath)) {
    throw 'Release zip was not created.'
}

Remove-Item -LiteralPath $stageRoot -Recurse -Force

Write-Host "Created release package:"
Write-Host $zipPath
