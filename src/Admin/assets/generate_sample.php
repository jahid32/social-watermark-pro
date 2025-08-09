<?php
// Create a 1600x1600 image
$img = imagecreatetruecolor(1600, 1600);

// Set background color (light gray)
$bg = imagecolorallocate($img, 230, 230, 230);
imagefilledrectangle($img, 0, 0, 1600, 1600, $bg);

// Set text color (dark gray)
$text_color = imagecolorallocate($img, 80, 80, 80);

// Add text
$text = 'AI SEO Copilot Sample 1600x1600';
$font_size = 9;
$txt_width = imagefontwidth($font_size) * strlen($text);
$txt_height = imagefontheight($font_size);
$x = (1600 - $txt_width) / 2;
$y = (1600 - $txt_height) / 2;
imagestring($img, $font_size, $x, $y, $text, $text_color);

// Output to file
imagejpeg($img, __DIR__ . '/sample.jpg', 90);
imagedestroy($img);
