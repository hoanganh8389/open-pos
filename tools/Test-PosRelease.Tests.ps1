$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem
Add-Type -AssemblyName System.IO.Compression
$scratch = Join-Path ([IO.Path]::GetTempPath()) ('pos-package-test-' + [guid]::NewGuid().ToString('N'))
$null = New-Item -ItemType Directory -Path $scratch
$verifier = Join-Path $PSScriptRoot 'Test-PosRelease.ps1'

function New-TestArchive([string]$Path, [string]$ExpectedAsset, [string]$Import, [hashtable]$Extra = @{}, [string[]]$ManifestKeys = @()) {
    $manifest = @{ 'index.html' = @{ file = $ExpectedAsset; imports = @($Import) } }
    foreach ($key in $ManifestKeys) { $manifest[$key] = @{ file = 'entry.js' } }
    $entries = @{
        'tgs_pos/bizgpt-pos.php' = '<?php'
        'tgs_pos/react/dist/index.html' = '<script type="module" src="entry.js"></script>'
        'tgs_pos/react/dist/entry.js' = 'export {}'
        'tgs_pos/react/dist/.vite/manifest.json' = ($manifest | ConvertTo-Json -Depth 5)
    }
    foreach ($name in $Extra.Keys) { $entries[$name] = $Extra[$name] }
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
    $withDocs = Join-Path $scratch 'with-docs.zip'
    $withDesktop = Join-Path $scratch 'with-desktop.zip'
    $withJwt = Join-Path $scratch 'with-jwt.zip'
    $withDevPage = Join-Path $scratch 'with-dev-page.zip'
    $jwt = 'eyJhbGciOiJIUzI1NiJ9' + '.eyJzdWIiOiJ0ZXN0LXVzZXIifQ' + '.c2lnbmF0dXJlLXNpZ25hdHVyZS1zaWc'
    New-TestArchive $withDocs 'entry.js' 'index.html' @{ 'tgs_pos/docs/notes.md' = 'dev notes' }
    New-TestArchive $withDesktop 'entry.js' 'index.html' @{ 'tgs_pos/desktop/package.json' = '{}' }
    New-TestArchive $withJwt 'entry.js' 'index.html' @{ 'tgs_pos/includes/sample.txt' = "token=$jwt" }
    New-TestArchive $withDevPage 'entry.js' 'index.html' @{} @('src/features/dev/ApiCheckPage.tsx')
    & $verifier -Archive $valid -PreviousArchive $valid
    # Rollback target shipped before docs/ was excluded: still restorable.
    & $verifier -Archive $valid -PreviousArchive $withDocs
    foreach ($failure in @(
        @{ Path = $missingAsset; Message = 'Missing Vite asset: missing.js' }
        @{ Path = $missingChunk; Message = 'Missing Vite chunk: missing.js' }
        @{ Path = $withDocs; Message = 'Development files in archive: tgs_pos/docs/notes.md' }
        @{ Path = $withDesktop; Message = 'Development files in archive: tgs_pos/desktop/package.json' }
        @{ Path = $withJwt; Message = 'Signed token in archive: tgs_pos/includes/sample.txt' }
        @{ Path = $withDevPage; Message = 'Developer page in release bundle: src/features/dev/ApiCheckPage.tsx' }
    )) {
        try {
            & $verifier -Archive $failure.Path
            throw 'Invalid archive unexpectedly passed'
        } catch {
            if ($_.Exception.Message -ne $failure.Message) { throw }
        }
    }
    Write-Output '8 release verifier cases passed'
} finally {
    $resolvedScratch = (Resolve-Path -LiteralPath $scratch).Path
    if ($resolvedScratch -eq [IO.Path]::GetFullPath($scratch) -and (Split-Path -Leaf $resolvedScratch) -match '^pos-package-test-[a-f0-9]{32}$') {
        Remove-Item -LiteralPath $resolvedScratch -Recurse -Force
    }
}
