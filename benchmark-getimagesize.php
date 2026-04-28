<?php
$imagePath = __DIR__ . '/large-test-image.png';
$iterations = 100;

$start = microtime(true);
for ($i = 0; $i < $iterations; $i++) {
    $imageInfo = getimagesize($imagePath);
}
$elapsed = microtime(true) - $start;

printf(
    "getimagesize(): %d iterations in %.6f seconds (%.6f seconds per call)\n",
    $iterations,
    $elapsed,
    $elapsed / $iterations
);
