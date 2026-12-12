<?php
/* Generates a one-time image CAPTCHA and stores its hash in the session. */

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']),
]);
session_start();

/* Avoid characters that are easy to confuse (O/0, I/1, etc.). */
$alphabet = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
$code = "";
for ($i = 0; $i < 6; $i++) {
    $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
}

/* Store a hash, never the plain code. Verified with captcha_verify(). */
$_SESSION["captcha_hash"] = password_hash($code, PASSWORD_BCRYPT, ['cost' => 6]);

/* Never let the browser cache an old image/code pair. */
header("Content-Type: image/png");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

$width = 200;
$height = 64;
$im = imagecreatetruecolor($width, $height);

/* Dark charcoal gradient, matching the Orgbit login screen. */
for ($y = 0; $y < $height; $y++) {
    $p = $y / ($height - 1);
    $shade = (int)(8 + 16 * $p);
    imageline($im, 0, $y, $width, $y, imagecolorallocate($im, $shade, $shade, $shade));
}

/* Subtle white glow behind the characters (keep it faint for contrast). */
foreach ([96, 72, 48] as $radius) {
    $glow = imagecolorallocatealpha($im, 242, 242, 242, 116);
    imagefilledellipse($im, $width / 2, $height / 2, $radius * 2, $radius, $glow);
}

/* Diagonal silver light streaks. */
for ($i = 0; $i < 3; $i++) {
    $x = random_int(-30, $width - 40);
    $y = random_int(4, $height - 4);
    $streak = imagecolorallocatealpha($im, 220, 220, 220, 92);
    imageline($im, $x, $y, $x + random_int(50, 120), $y + random_int(-16, 16), $streak);
}

/* Light specks instead of a busy grid. */
for ($i = 0; $i < 45; $i++) {
    $tone = random_int(160, 255);
    $dot = imagecolorallocatealpha($im, $tone, $tone, $tone, random_int(60, 100));
    imagesetpixel($im, random_int(0, $width - 1), random_int(0, $height - 1), $dot);
}

/* Use a real font for slanted characters when available; otherwise built-in. */
$fontCandidates = [
    '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
    '/Library/Fonts/Arial Unicode.ttf',
    'C:\\Windows\\Fonts\\arialbd.ttf',
    '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
];
$font = null;
foreach ($fontCandidates as $candidate) {
    if (is_file($candidate)) {
        $font = $candidate;
        break;
    }
}

$palette = [
    [255, 255, 255],  // white
    [210, 210, 210],  // silver
    [235, 235, 235],  // near-white
];

$x = 12;
$step = $font ? 30 : 28;
for ($i = 0; $i < strlen($code); $i++) {
    $char = $code[$i];
    $color = $palette[$i % count($palette)];
    $main = imagecolorallocate($im, $color[0], $color[1], $color[2]);

    if ($font) {
        $angle = random_int(-14, 14);
        $y = random_int(44, 50);

        /* faint offset copy creates a soft glow around the letter */
        $halo = imagecolorallocatealpha($im, $color[0], $color[1], $color[2], 95);
        imagettftext($im, 30, $angle, $x + 1, $y + 1, $halo, $font, $char);
        imagettftext($im, 30, $angle, $x, $y, $main, $font, $char);
    } else {
        imagestring($im, 5, $x + random_int(-2, 2), random_int(22, 30), $char, $main);
    }

    $x += $step;
}

imagerectangle($im, 0, 0, $width - 1, $height - 1, imagecolorallocate($im, 64, 64, 64));

imagepng($im);
imagedestroy($im);
