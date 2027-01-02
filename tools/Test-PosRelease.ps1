param(
    [Parameter(Mandatory)][string]$Archive,
    [string]$PreviousArchive
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem

# -Installed: the archive is the release already installed (rollback target). It was shipped under an older
# content policy (e.g. it may still carry docs/), so only its structure is checked; the content policy
# (no signed tokens, no docs/, desktop/ or react/src, no developer page) applies to the candidate archive.
function Read-ReleaseManifest([string]$ZipPath, [switch]$Installed) {
    $zip = [IO.Compression.ZipFile]::OpenRead((Resolve-Path -LiteralPath $ZipPath).Path)
    try {
        $files = [Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase)
        foreach ($entry in $zip.Entries) {
            $name = $entry.FullName.TrimEnd('/')
            if ($name -notmatch '^tgs_pos(?:/|$)' -or $name -match '\\|:|(?:^|/)\.\.?(?:/|$)') {
                throw "Unexpected archive entry: $name"
            }
            if (-not $files.Add($name)) { throw "Duplicate archive entry: $name" }
            # Signed tokens (JWT: header.payload.signature, both JSON parts start with eyJ) must never ship.
            if (-not $Installed -and $entry.Length -gt 0 -and $entry.Length -lt 20MB -and $name -match '\.(?:php|js|mjs|json|txt|text|md|html|css|ini|env|ya?ml|xml|ps1)$') {
                $entryReader = [IO.StreamReader]::new($entry.Open())
                try { $text = $entryReader.ReadToEnd() } finally { $entryReader.Dispose() }
                if ($text -match 'eyJ[A-Za-z0-9_-]{8,}\.eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{16,}') { throw "Signed token in archive: $name" }
            }
            if ($name -match '(?:^|/)(?:\.git|node_modules)(?:/|$)' -or (-not $Installed -and $name -match '^tgs_pos/(?:docs|desktop|react/src)(?:/|$)')) {
                throw "Development files in archive: $name"
            }
        }

        $prefix = 'tgs_pos/react/dist/'
        foreach ($required in @('tgs_pos/bizgpt-pos.php', ($prefix + 'index.html'), ($prefix + '.vite/manifest.json'))) {
            if (-not $zip.GetEntry($required)) { throw "Missing archive entry: $required" }
        }

        $reader = [IO.StreamReader]::new($zip.GetEntry($prefix + '.vite/manifest.json').Open())
        try {
            $manifest = $reader.ReadToEnd() | ConvertFrom-Json
        } finally {
            $reader.Dispose()
        }
        if (-not $manifest.'index.html'.file) { throw 'Missing Vite entry point' }
        foreach ($key in $manifest.PSObject.Properties.Name) {
            if (-not $Installed -and $key -match '^src/features/dev/') { throw "Developer page in release bundle: $key" }
        }
        foreach ($chunk in $manifest.PSObject.Properties) {
            $info = $chunk.Value
            foreach ($asset in (@($info.file) + @($info.css) + @($info.assets))) {
                if ($asset -and -not $zip.GetEntry($prefix + $asset)) { throw "Missing Vite asset: $asset" }
            }
            foreach ($key in (@($info.imports) + @($info.dynamicImports))) {
                if ($key -and -not $manifest.PSObject.Properties[$key]) { throw "Missing Vite chunk: $key" }
            }
        }
        return $manifest.PSObject.Properties.Name.Count
    } finally {
        $zip.Dispose()
    }
}

function Get-InstalledReleaseHashes([string]$InstallRoot) {
    Get-ChildItem -LiteralPath $InstallRoot -File -Recurse -Force | ForEach-Object {
        $name = $_.FullName.Substring($InstallRoot.Length + 1)
        $hash = (Get-FileHash -LiteralPath $_.FullName).Hash
        "$hash $name"
    } | Sort-Object
}

$count = Read-ReleaseManifest $Archive
Write-Output "Archive verified: $count Vite entries"

if ($PreviousArchive) {
    $null = Read-ReleaseManifest $PreviousArchive -Installed
    $scratch = Join-Path ([IO.Path]::GetTempPath()) ('pos-rollback-' + [guid]::NewGuid().ToString('N'))
    $null = New-Item -ItemType Directory -Path $scratch
    try {
        $active = Join-Path $scratch 'active'
        $backup = Join-Path $scratch 'previous'
        [IO.Compression.ZipFile]::ExtractToDirectory((Resolve-Path -LiteralPath $PreviousArchive).Path, $active)
        $before = Get-InstalledReleaseHashes $active
        Move-Item -LiteralPath $active -Destination $backup
        try {
            [IO.Compression.ZipFile]::ExtractToDirectory((Resolve-Path -LiteralPath $Archive).Path, $active)
            $manifest = Join-Path $active 'tgs_pos/react/dist/.vite/manifest.json'
            if (-not (Test-Path -LiteralPath $manifest -PathType Leaf)) { throw 'Candidate was not installed' }
        } finally {
            if (Test-Path -LiteralPath $active) { Move-Item -LiteralPath $active -Destination (Join-Path $scratch 'candidate') }
            Move-Item -LiteralPath $backup -Destination $active
        }
        if (Compare-Object $before (Get-InstalledReleaseHashes $active)) { throw 'Rollback files differ from the original' }
        Write-Output "Rollback verified: $($before.Count) restored files"
    } finally {
        $resolvedScratch = (Resolve-Path -LiteralPath $scratch).Path
        if ($resolvedScratch -eq [IO.Path]::GetFullPath($scratch) -and (Split-Path -Leaf $resolvedScratch) -match '^pos-rollback-[a-f0-9]{32}$') {
            Remove-Item -LiteralPath $resolvedScratch -Recurse -Force
        }
    }
}
