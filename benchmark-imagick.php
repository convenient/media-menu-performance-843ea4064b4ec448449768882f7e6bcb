<?php
$imagePath = __DIR__ . '/large-test-image.png';
$imageString = file_get_contents($imagePath);
$iterations = 100;

$start = microtime(true);
for ($i = 0; $i < $iterations; $i++) {
    $image = new Imagick();
    $image->readImageBlob($imageString);

    $size['height'] = $image->getImageHeight();
    $size['width'] = $image->getImageWidth();

    $image->clear();
}
$elapsed = microtime(true) - $start;

printf(
    "Imagick::readImageBlob(): %d iterations in %.6f seconds (%.6f seconds per call)\n",
    $iterations,
    $elapsed,
    $elapsed / $iterations
);
