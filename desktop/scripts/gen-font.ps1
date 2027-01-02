# [2027-01-02 Võ Hoàng] G11 bước 2 — sinh bộ chữ điểm ảnh 12x24 có dấu tiếng Việt cho in raster ESC/POS, dẫn xuất từ DejaVu Sans Mono (đóng góp)
# Chạy một lần khi cần đổi bộ chữ (Windows PowerShell 5.1, System.Drawing):
#   npm pack dejavu-fonts-ttf@2.37.3 ; tar -xzf dejavu-fonts-ttf-2.37.3.tgz
#   powershell -File scripts/gen-font.ps1 -Ttf package/ttf/DejaVuSansMono.ttf -Out src/server/fontVi.ts
# Tệp ra chỉ chứa ảnh điểm của các ký tự cần in (ASCII + chữ Việt), không chứa tệp phông.
param(
  [Parameter(Mandatory = $true)][string]$Ttf,
  [Parameter(Mandatory = $true)][string]$Out,
  [int]$W = 12,
  [int]$H = 24,
  [single]$Px = 19
)
Add-Type -AssemblyName System.Drawing
$pfc = New-Object System.Drawing.Text.PrivateFontCollection
$pfc.AddFontFile((Resolve-Path $Ttf).Path)
$font = New-Object System.Drawing.Font($pfc.Families[0], $Px, [System.Drawing.FontStyle]::Regular, [System.Drawing.GraphicsUnit]::Pixel)

# Bộ ký tự: ASCII in được + 134 chữ Việt dựng sẵn + đ Đ + vài dấu hay gặp trên bill.
$vi = 'àáảãạăằắẳẵặâầấẩẫậèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵđ'
$chars = New-Object System.Collections.Generic.List[string]
for ($c = 0x20; $c -le 0x7E; $c++) { $chars.Add([string][char]$c) }
foreach ($ch in $vi.ToCharArray()) { $chars.Add([string]$ch); $chars.Add(([string]$ch).ToUpperInvariant()) }
foreach ($ch in '–—‘’“”•…×₫°'.ToCharArray()) { $chars.Add([string]$ch) }

$bmp = New-Object System.Drawing.Bitmap($W, $H)
$g = [System.Drawing.Graphics]::FromImage($bmp)
$g.TextRenderingHint = [System.Drawing.Text.TextRenderingHint]::SingleBitPerPixelGridFit
$fmt = [System.Drawing.StringFormat]::GenericTypographic
$fmt.FormatFlags = $fmt.FormatFlags -bor [System.Drawing.StringFormatFlags]::NoClip
$bpr = [int][Math]::Ceiling($W / 8)
$lines = New-Object System.Collections.Generic.List[string]
foreach ($s in $chars) {
  $g.Clear([System.Drawing.Color]::White)
  $size = $g.MeasureString($s, $font, 1000, $fmt)
  $x = [single](($W - $size.Width) / 2)
  # Đường chân chữ đặt cách đáy 5 điểm (chỗ cho g, y, dấu nặng); dấu mũ chữ hoa dùng phần trên.
  $g.DrawString($s, $font, [System.Drawing.Brushes]::Black, $x, [single]1, $fmt)
  $bytes = New-Object byte[] ($bpr * $H)
  for ($y = 0; $y -lt $H; $y++) {
    for ($xx = 0; $xx -lt $W; $xx++) {
      if ($bmp.GetPixel($xx, $y).R -lt 128) { $bytes[$y * $bpr + [int][Math]::Floor($xx / 8)] = $bytes[$y * $bpr + [int][Math]::Floor($xx / 8)] -bor (0x80 -shr ($xx % 8)) }
    }
  }
  $cp = [int][char]$s
  $lines.Add(('  [0x{0:X4}, ''{1}''],' -f $cp, [Convert]::ToBase64String($bytes)))
}
$head = @"
// [2027-01-02 Võ Hoàng] G11 bước 2 — bộ chữ điểm ảnh ${W}x${H} cho in raster (TỆP SINH bằng scripts/gen-font.ps1, không sửa tay) (đóng góp)
/**
 * Ảnh điểm từng ký tự (mỗi hàng $bpr byte, bit cao = điểm trái), dẫn xuất từ phông DejaVu Sans Mono 2.37 (gói npm dejavu-fonts-ttf).
 * Đây là bản sửa đổi, không mang tên "Bitstream" hay "Vera". Giấy phép phông gốc:
 *   Fonts are (c) Bitstream. DejaVu changes are in public domain. Bitstream Vera Fonts Copyright (c) 2003 by Bitstream, Inc. All Rights
 *   Reserved. Bitstream Vera is a trademark of Bitstream, Inc. Permission is hereby granted, free of charge, to any person obtaining a copy
 *   of the fonts accompanying this license ("Fonts") and associated documentation files (the "Font Software"), to reproduce and distribute
 *   the Font Software, including without limitation the rights to use, copy, merge, publish, distribute, and/or sell copies of the Font
 *   Software, and to permit persons to whom the Font Software is furnished to do so, subject to the following conditions: The above
 *   copyright and trademark notices and this permission notice shall be included in all copies of one or more of the Font Software
 *   typefaces. The Font Software may be modified, altered, or added to, and in particular the designs of glyphs or characters in the Fonts
 *   may be modified and additional glyphs or characters may be added to the Fonts, only if the fonts are renamed to names not containing
 *   either the words "Bitstream" or the word "Vera". THE FONT SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND.
 */
export const GLYPH_W = $W
export const GLYPH_H = $H
export const GLYPHS: [number, string][] = [
"@
$text = $head + "`n" + ($lines -join "`n") + "`n]`n"
[System.IO.File]::WriteAllText((Join-Path (Get-Location) $Out), $text, (New-Object System.Text.UTF8Encoding($false)))
Write-Output ("glyphs: " + $chars.Count)
