[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$PreviousArchive,
    [string]$Php = 'php',
    [string]$OutputDirectory,
    [ValidateRange(1, 32)][int]$BrowserWorkers = 4
)

$ErrorActionPreference = 'Stop'
$previous = (Resolve-Path -LiteralPath $PreviousArchive).Path
$phpCommand = (Get-Command $Php -CommandType Application -ErrorAction Stop).Source
Get-Command git, tar, node, npm.cmd, robocopy -CommandType Application -ErrorAction Stop | Out-Null
if (!$OutputDirectory) {
    $OutputDirectory = Join-Path ([IO.Path]::GetTempPath()) ('pos-local-' + [guid]::NewGuid().ToString('N'))
}

function Invoke-Gate([scriptblock]$Run) {
    $ErrorActionPreference = 'Continue'
    & $Run
    if ($LASTEXITCODE -ne 0) { throw "Check failed ($LASTEXITCODE): $Run" }
}

$repo = Split-Path -Parent $PSScriptRoot
$revision = & git -C $repo rev-parse --verify HEAD
if ($LASTEXITCODE -ne 0) { throw 'Could not read the current commit.' }
if (Test-Path -LiteralPath $OutputDirectory) { throw 'Choose a new output directory.' }
$output = (New-Item -ItemType Directory -Path $OutputDirectory).FullName
$source = (New-Item -ItemType Directory -Path (Join-Path $output 'tgs_pos')).FullName
$archive = Join-Path $output 'source.tar'
Write-Output "Testing commit $revision in $source"
Invoke-Gate { git -C $repo archive --format=tar -o $archive $revision }
Invoke-Gate { tar -xf $archive -C $source }

Push-Location -LiteralPath (Join-Path $source 'react')
try {
    Invoke-Gate { npm.cmd ci --no-audit --no-fund --prefer-offline }
    Invoke-Gate { npm.cmd run check }
    $env:PHP_BIN = $phpCommand
    Invoke-Gate { node --test scripts/check-api-contract.test.mjs ../tools/reconcile-pos.test.mjs ../tools/reconcile-fallback.test.mjs ../tools/trace-legacy-scripts.test.mjs scripts/gates/gates.test.mjs }
    Invoke-Gate { npm.cmd run gates }
    Invoke-Gate { node scripts/check-wp-rest-contract.mjs $phpCommand }
    Invoke-Gate { & $phpCommand -n ../tests/test-price-rules.php }
    Invoke-Gate { & $phpCommand -n ../tests/test-legacy-route-parity.php }
    Invoke-Gate { npm.cmd run e2e -- "--workers=$BrowserWorkers" }
    Invoke-Gate { npm.cmd run e2e:wp }
    Invoke-Gate { npm.cmd run build:hybrid }
} finally {
    Pop-Location
}

& "$source/tools/Test-PosRelease.Tests.ps1"
& "$source/build-release.ps1"
$release = Join-Path $output 'tgs_pos-release.zip'
& "$source/tools/Test-PosRelease.ps1" -Archive $release -PreviousArchive $previous
Invoke-Gate { node "$source/react/scripts/gates/run-gates.mjs" --only GATE-5 --zip $release }
Get-FileHash -LiteralPath $release -Algorithm SHA256
