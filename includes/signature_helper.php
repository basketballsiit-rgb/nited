<?php
// includes/signature_helper.php

/**
 * Remove paper/white/gray background from a signature image and save as transparent PNG.
 * Falls back safely to $sourcePath if GD is unavailable or processing fails.
 */
function removeSignatureBackground($sourcePath, $destPath = null) {
    if (!file_exists($sourcePath) || !function_exists('imagecreatefromstring')) {
        return $sourcePath;
    }

    $raw = @file_get_contents($sourcePath);
    if ($raw === false) {
        return $sourcePath;
    }

    $src = @imagecreatefromstring($raw);
    if (!$src) {
        return $sourcePath;
    }

    // Handle JPEG EXIF orientation if available
    if (function_exists('exif_read_data')) {
        $exif = @exif_read_data($sourcePath);
        if (!empty($exif['Orientation'])) {
            switch ($exif['Orientation']) {
                case 3: $src = imagerotate($src, 180, 0); break;
                case 6: $src = imagerotate($src, -90, 0); break;
                case 8: $src = imagerotate($src, 90, 0); break;
            }
        }
    }

    $w = imagesx($src);
    $h = imagesy($src);

    // Resize if overly large (> 900px) to keep processing fast
    if ($w > 900) {
        $newW = 900;
        $newH = max(1, intval($h * ($newW / $w)));
        $resized = imagecreatetruecolor($newW, $newH);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
        imagedestroy($src);
        $src = $resized;
        $w = $newW;
        $h = $newH;
    }

    // Sample luminance to estimate paper background brightness
    $samples = [];
    $stepX = max(1, intval($w / 50));
    $stepY = max(1, intval($h / 50));
    for ($y = 0; $y < $h; $y += $stepY) {
        for ($x = 0; $x < $w; $x += $stepX) {
            $rgb = imagecolorat($src, $x, $y);
            $a = ($rgb >> 24) & 0x7F;
            if ($a >= 100) continue; // already transparent
            $r = ($rgb >> 16) & 0xFF;
            $g = ($rgb >> 8) & 0xFF;
            $b = $rgb & 0xFF;
            $samples[] = 0.299 * $r + 0.587 * $g + 0.114 * $b;
        }
    }

    if (empty($samples)) {
        imagedestroy($src);
        return $sourcePath;
    }

    sort($samples);
    $paperLuma = $samples[min(count($samples) - 1, intval(count($samples) * 0.75))];
    $paperLuma = max(130, min(252, $paperLuma));

    $bgCutoff = max(125, $paperLuma * 0.78);
    $softCutoff = max(100, $paperLuma * 0.64);

    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    $transparent = imagecolorallocatealpha($out, 0, 0, 0, 127);
    imagefill($out, 0, 0, $transparent);

    $minX = $w;
    $minY = $h;
    $maxX = -1;
    $maxY = -1;

    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $rgb = imagecolorat($src, $x, $y);
            $origAlpha = ($rgb >> 24) & 0x7F;
            if ($origAlpha >= 120) {
                continue;
            }
            $r = ($rgb >> 16) & 0xFF;
            $g = ($rgb >> 8) & 0xFF;
            $b = $rgb & 0xFF;

            $luma = 0.299 * $r + 0.587 * $g + 0.114 * $b;
            $sat = max($r, $g, $b) - min($r, $g, $b);

            $alpha = $origAlpha;
            if ($sat < 26 && $luma >= $bgCutoff) {
                $alpha = 127;
            } elseif ($sat < 26 && $luma >= $softCutoff && $bgCutoff > $softCutoff) {
                $ratio = ($luma - $softCutoff) / ($bgCutoff - $softCutoff);
                $alpha = max($origAlpha, min(127, intval(round(127 * $ratio))));
            }

            if ($alpha < 120) {
                if ($x < $minX) $minX = $x;
                if ($y < $minY) $minY = $y;
                if ($x > $maxX) $maxX = $x;
                if ($y > $maxY) $maxY = $y;
            }

            if ($alpha < 127) {
                $col = imagecolorallocatealpha($out, $r, $g, $b, $alpha);
                imagesetpixel($out, $x, $y, $col);
            }
        }
    }

    imagedestroy($src);

    // Auto-trim transparent borders with 8px padding if content found
    if ($maxX >= $minX && $maxY >= $minY) {
        $pad = 8;
        $cropX = max(0, $minX - $pad);
        $cropY = max(0, $minY - $pad);
        $cropW = min($w - $cropX, ($maxX - $minX + 1) + ($pad * 2));
        $cropH = min($h - $cropY, ($maxY - $minY + 1) + ($pad * 2));

        if ($cropW > 10 && $cropH > 10 && ($cropW < $w || $cropH < $h)) {
            $trimmed = imagecreatetruecolor($cropW, $cropH);
            imagealphablending($trimmed, false);
            imagesavealpha($trimmed, true);
            $trans2 = imagecolorallocatealpha($trimmed, 0, 0, 0, 127);
            imagefill($trimmed, 0, 0, $trans2);
            imagecopy($trimmed, $out, 0, 0, $cropX, $cropY, $cropW, $cropH);
            imagedestroy($out);
            $out = $trimmed;
        }
    }

    if ($destPath === null) {
        $destPath = $sourcePath;
    }

    $saved = @imagepng($out, $destPath, 6);
    imagedestroy($out);

    return $saved ? $destPath : $sourcePath;
}

/**
 * Return path to a transparent-background PNG version of an existing signature file.
 * Generates and caches *_nobg.png on first use if not already processed.
 */
function getCleanSignaturePath($localPath) {
    if (empty($localPath) || !file_exists($localPath)) {
        return '';
    }
    if (substr($localPath, -9) === '_nobg.png') {
        return $localPath;
    }
    $dir = dirname($localPath);
    $name = pathinfo($localPath, PATHINFO_FILENAME);
    $nobgPath = $dir . '/' . $name . '_nobg.png';

    if (file_exists($nobgPath)) {
        return $nobgPath;
    }

    $result = removeSignatureBackground($localPath, $nobgPath);
    return file_exists($result) ? $result : $localPath;
}
?>
