<?php
/* Stage 2 CAPTCHA image. The code is stored as a hash in the session. */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
$code = '';
for ($i = 0; $i < 6; $i++) {
    $code .= $chars[random_int(0, strlen($chars) - 1)];
}
$_SESSION['captcha_hash'] = password_hash($code, PASSWORD_DEFAULT);

header('Content-Type: image/png');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$width = 150;
$height = 50;
$image = imagecreatetruecolor($width, $height);
$background = imagecolorallocate($image, 12, 12, 12);
$lineColor = imagecolorallocate($image, 55, 55, 55);
$textColor = imagecolorallocate($image, 240, 240, 240);
$accent = imagecolorallocate($image, 140, 140, 140);
imagefilledrectangle($image, 0, 0, $width, $height, $background);

for ($i = 0; $i < 7; $i++) {
    imageline($image, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), $lineColor);
}
for ($i = 0; $i < 120; $i++) {
    imagesetpixel($image, random_int(0, $width), random_int(0, $height), $i % 5 === 0 ? $accent : $lineColor);
}

$font = 5;
$x = 10;
for ($i = 0; $i < strlen($code); $i++) {
    $y = random_int(12, 26);
    imagestring($image, $font, $x, $y, $code[$i], $i % 2 === 0 ? $textColor : $accent);
    $x += random_int(19, 23);
}

/* Small distortion so the image is harder to read by a simple script. */
imagefilter($image, IMG_FILTER_GAUSSIAN_BLUR, 1);
imagepng($image);
imagedestroy($image);
