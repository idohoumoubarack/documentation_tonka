<?php

$candidates = array_filter([
    env('DOCS_PATH'),
    base_path('documentation'),
    base_path('../documentation'),
    base_path('../tonka/documentation'),
    base_path('docs'),
]);

$path = null;

foreach ($candidates as $candidate) {
    if (is_dir($candidate)) {
        $path = realpath($candidate) ?: $candidate;
        break;
    }
}

return [
    'path' => $path ?? base_path('documentation'),
];
