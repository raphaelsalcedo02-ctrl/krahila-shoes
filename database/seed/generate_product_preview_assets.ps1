$base = 'C:\xampp\htdocs\krahila'
$manifestPath = Join-Path $base 'public\assets\images\product-image-manifest.json'
$manifest = Get-Content -Raw -LiteralPath $manifestPath | ConvertFrom-Json
$outputDir = Join-Path $base 'public\assets\images\products'
New-Item -ItemType Directory -Force -Path $outputDir | Out-Null

Add-Type -AssemblyName System.Drawing

$palettes = @{
    'sneakers' = @([System.Drawing.Color]::FromArgb(213,190,151), [System.Drawing.Color]::FromArgb(247,243,234), [System.Drawing.Color]::FromArgb(38,38,38))
    'casual-shoes' = @([System.Drawing.Color]::FromArgb(169,154,130), [System.Drawing.Color]::FromArgb(247,243,234), [System.Drawing.Color]::FromArgb(38,38,38))
    'formal-shoes' = @([System.Drawing.Color]::FromArgb(36,33,29), [System.Drawing.Color]::FromArgb(201,169,110), [System.Drawing.Color]::FromArgb(247,243,234))
    'sports-shoes' = @([System.Drawing.Color]::FromArgb(78,91,86), [System.Drawing.Color]::FromArgb(245,241,232), [System.Drawing.Color]::FromArgb(38,38,38))
    'sandals' = @([System.Drawing.Color]::FromArgb(181,138,98), [System.Drawing.Color]::FromArgb(255,248,233), [System.Drawing.Color]::FromArgb(38,38,38))
}

foreach ($row in $manifest) {
    $productId = [string] $row.product_id
    $category = [string] $row.category_id
    $name = [string] $row.product_name
    $sku = [string] $row.sku
    $categoryName = ([string] $row.category_name).ToUpperInvariant()
    $number = [int] ($productId.Substring($productId.LastIndexOf('-') + 1))
    $palette = $palettes[$category]
    $shoeColor = $palette[0]
    $background = $palette[1]
    $ink = $palette[2]

    $bitmap = New-Object System.Drawing.Bitmap(1000, 1000)
    $graphics = [System.Drawing.Graphics]::FromImage($bitmap)
    $graphics.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $graphics.Clear([System.Drawing.Color]::FromArgb(247,243,234))

    $brushBackground = New-Object System.Drawing.SolidBrush($background)
    $brushInk = New-Object System.Drawing.SolidBrush($ink)
    $brushShoe = New-Object System.Drawing.SolidBrush($shoeColor)
    $brushCream = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(255,253,247))
    $brushGold = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(201,169,110))
    $penInk = New-Object System.Drawing.Pen($ink, 16)
    $penCream = New-Object System.Drawing.Pen([System.Drawing.Color]::FromArgb(255,253,247), 12)
    $penBorder = New-Object System.Drawing.Pen([System.Drawing.Color]::FromArgb(221,212,193), 4)

    $graphics.FillRectangle($brushBackground, 55, 55, 890, 890)
    $graphics.DrawRectangle($penBorder, 55, 55, 890, 890)

    $titleFont = New-Object System.Drawing.Font('Arial', 40, [System.Drawing.FontStyle]::Bold)
    $subtitleFont = New-Object System.Drawing.Font('Arial', 20)
    $footerFont = New-Object System.Drawing.Font('Arial', 18, [System.Drawing.FontStyle]::Bold)
    $textFormat = New-Object System.Drawing.StringFormat
    $textFormat.Alignment = [System.Drawing.StringAlignment]::Center
    $textFormat.LineAlignment = [System.Drawing.StringAlignment]::Center

    $titleRect = New-Object System.Drawing.RectangleF(110, 120, 780, 85)
    $subtitleRect = New-Object System.Drawing.RectangleF(110, 205, 780, 42)
    $graphics.DrawString($name, $titleFont, $brushInk, $titleRect, $textFormat)
    $subtitleBrush = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(119,112,95))
    $graphics.DrawString('KRAHILA ' + $categoryName, $subtitleFont, $subtitleBrush, $subtitleRect, $textFormat)

    $neck = 315 + (($number % 5) * 18)
    $offset = (($number % 9) * 10)

    if ($category -in @('sneakers', 'sports-shoes')) {
        $points = @(
            (New-Object System.Drawing.Point(190, ($neck+75))),
            (New-Object System.Drawing.Point(280, ($neck-20))),
            (New-Object System.Drawing.Point(430, ($neck-55))),
            (New-Object System.Drawing.Point(610, ($neck+8))),
            (New-Object System.Drawing.Point(760, ($neck+52))),
            (New-Object System.Drawing.Point(830, ($neck+120))),
            (New-Object System.Drawing.Point(800, ($neck+150))),
            (New-Object System.Drawing.Point(170, ($neck+150)))
        )
        $graphics.FillPolygon($brushShoe, $points)
        $graphics.DrawPolygon($penInk, $points)
        $graphics.FillRectangle($brushInk, 160, ($neck+150), 680, 40)
        $graphics.DrawLine($penCream, 360, ($neck+12), 590, ($neck+68))
        $graphics.FillEllipse($brushCream, (420+$offset), ($neck+48), 36, 36)
    } elseif ($category -eq 'casual-shoes') {
        $points = @(
            (New-Object System.Drawing.Point(205, ($neck+65))),
            (New-Object System.Drawing.Point(320, ($neck-35))),
            (New-Object System.Drawing.Point(540, ($neck-20))),
            (New-Object System.Drawing.Point(660, ($neck+35))),
            (New-Object System.Drawing.Point(830, ($neck+105))),
            (New-Object System.Drawing.Point(800, ($neck+150))),
            (New-Object System.Drawing.Point(185, ($neck+150)))
        )
        $graphics.FillPolygon($brushShoe, $points)
        $graphics.DrawPolygon($penInk, $points)
        $graphics.FillRectangle($brushInk, 175, ($neck+150), 680, 40)
        $graphics.DrawArc($penCream, 340, ($neck-20), 260, 170, 10, 140)
    } elseif ($category -eq 'formal-shoes') {
        $points = @(
            (New-Object System.Drawing.Point(220, ($neck+65))),
            (New-Object System.Drawing.Point(350, ($neck-55))),
            (New-Object System.Drawing.Point(470, ($neck-15))),
            (New-Object System.Drawing.Point(620, ($neck+45))),
            (New-Object System.Drawing.Point(835, ($neck+105))),
            (New-Object System.Drawing.Point(805, ($neck+150))),
            (New-Object System.Drawing.Point(185, ($neck+150)))
        )
        $graphics.FillPolygon($brushShoe, $points)
        $graphics.DrawPolygon($penInk, $points)
        $graphics.FillRectangle($brushInk, 175, ($neck+150), 690, 40)
        $graphics.FillEllipse($brushGold, (530+$offset), ($neck+82), 24, 24)
    } else {
        $points = @(
            (New-Object System.Drawing.Point(250, ($neck+75))),
            (New-Object System.Drawing.Point(390, ($neck-35))),
            (New-Object System.Drawing.Point(610, ($neck-35))),
            (New-Object System.Drawing.Point(755, ($neck+65))),
            (New-Object System.Drawing.Point(780, ($neck+145))),
            (New-Object System.Drawing.Point(220, ($neck+145)))
        )
        $graphics.FillPolygon($brushShoe, $points)
        $graphics.DrawPolygon($penInk, $points)
        $graphics.FillRectangle($brushInk, 210, ($neck+145), 580, 40)
        $graphics.DrawArc($penCream, 390, ($neck-25), 220, 190, 18, 145)
    }

    $footerRect = New-Object System.Drawing.RectangleF(55, 820, 890, 125)
    $graphics.FillRectangle($brushInk, 55, 820, 890, 125)
    $graphics.DrawString($sku, $footerFont, $brushCream, $footerRect, $textFormat)

    $bitmap.Save((Join-Path $outputDir ($productId + '.png')), [System.Drawing.Imaging.ImageFormat]::Png)

    $bitmap.Dispose()
    $graphics.Dispose()
    $textFormat.Dispose()
    $titleFont.Dispose()
    $subtitleFont.Dispose()
    $footerFont.Dispose()
    $subtitleBrush.Dispose()
    $brushBackground.Dispose()
    $brushInk.Dispose()
    $brushShoe.Dispose()
    $brushCream.Dispose()
    $brushGold.Dispose()
    $penInk.Dispose()
    $penCream.Dispose()
    $penBorder.Dispose()
}

Write-Output 'Generated 75 distinct PNG product images.'
