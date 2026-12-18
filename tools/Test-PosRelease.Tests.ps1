$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem
Add-Type -AssemblyName System.IO.Compression
$scratch = Join-Path ([IO.Path]::GetTempPath()) ('pos-package-test-' + [guid]::NewGuid().ToString('N'))
$null = New-Item -ItemType Directory -Path $scratch
$verifier = Join-Path $PSScriptRoot 'Test-PosRelease.ps1'

function New-TestArchive([string]$Path, [string]$ExpectedAsset, [string]$Import) {
    $entries = @{
        'tgs_pos/bizgpt-pos.php' = '<?php'
        'tgs_pos/react/dist/index.html' = '<script type="module" src="entry.js"></script>'
        'tgs_pos/react/dist/entry.js' = 'export {}'
        'tgs_pos/react/dist/.vite/manifest.json' = (@{
            'index.html' = @{ file = $ExpectedAsset; imports = @($Import) }
        } | ConvertTo-Json -Depth 5)
    }
    $zip = [IO.Compression.ZipFile]::Open($Path, [IO.Compression.ZipArchiveMode]::Create)
    try {
        foreach ($name in $entries.Keys) {
            $writer = [IO.StreamWriter]::new($zip.CreateEntry($name).Open())
            try { $writer.Write($entries[$name]) } finally { $writer.Dispose() }
        }
    } finally {
        $zip.Dispose()
    }
}

try {
    $valid = Join-Path $scratch 'valid.zip'
    $missingAsset = Join-Path $scratch 'missing-asset.zip'
    $missingChunk = Join-Path $scratch 'missing-chunk.zip'
    New-TestArchive $valid 'entry.js' 'index.html'
    New-TestArchive $missingAsset 'missing.js' 'index.html'
    New-TestArchive $missingChunk 'entry.js' 'missing.js'
    & $verifier -Archive $valid -PreviousArchive $valid
    foreach ($failure in @(
        @{ Path = $missingAsset; Message = 'Missing Vite asset: missing.js' }
        @{ Path = $missingChunk; Message = 'Missing Vite chunk: missing.js' }
    )) {
        try {
            & $verifier -Archive $failure.Path
            throw 'Invalid archive unexpectedly passed'
        } catch {
            if ($_.Exception.Message -ne $failure.Message) { throw }
        }
    }
    Write-Output '3 release verifier cases passed'
} finally {
    $resolvedScratch = (Resolve-Path -LiteralPath $scratch).Path
    if ($resolvedScratch -eq [IO.Path]::GetFullPath($scratch) -and (Split-Path -Leaf $resolvedScratch) -match '^pos-package-test-[a-f0-9]{32}$') {
        Remove-Item -LiteralPath $resolvedScratch -Recurse -Force
    }
}
