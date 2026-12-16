<?php
declare(strict_types=1);

$samples = [
    ['name' => 'Mountain trail.jpg', 'type' => 'Image', 'description' => 'An outdoor photo of a rocky trail with mountain peaks in the distance.'],
    ['name' => 'Garden guide.pdf', 'type' => 'Document', 'description' => 'A short guide to planning a garden and choosing plants for each season.'],
    ['name' => 'Morning birds.wav', 'type' => 'Audio', 'description' => 'A field recording with birdsong and light wind.'],
];
$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$samples = array_filter($samples, static fn (array $asset): bool =>
    $query === '' || stripos(implode(' ', $asset), $query) !== false
);
