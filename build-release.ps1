$ErrorActionPreference = 'Stop'

$pluginRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$pluginName = Split-Path -Leaf $pluginRoot
$parentDir = Split-Path -Parent $pluginRoot

$stageRoot = Join-Path $parentDir '__release_stage'
$stageDir = Join-Path $stageRoot $pluginName
$zipPath = Join-Path $parentDir ($pluginName + '-release.zip')

$excludeDirs = @(
    '.git',
    '.agents'
)

$excludeFiles = @(
    'tgs_pos.zip',
    'tgs_pos-wp.zip',
    'tgs_pos-release.zip'
)

if (Test-Path $stageRoot) {
    Remove-Item -LiteralPath $stageRoot -Recurse -Force
}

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

if (Test-Path $zipPath) {
    Remove-Item -LiteralPath $zipPath -Force
}

& tar.exe -a -cf $zipPath -C $stageRoot $pluginName

if (!(Test-Path $zipPath)) {
    throw 'Release zip was not created.'
}

Remove-Item -LiteralPath $stageRoot -Recurse -Force

Write-Host "Created release package:"
Write-Host $zipPath
