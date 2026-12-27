<?php

function csv_separator(string $content): string {
    $firstLine = strtok(str_replace("\r", "", $content), "\n");
    if (substr($firstLine, 0, 3) === "\xEF\xBB\xBF") {
        $firstLine = substr($firstLine, 3);
    }
    $counts = [
        ',' => substr_count($firstLine, ','),
        ';' => substr_count($firstLine, ';'),
        "\t" => substr_count($firstLine, "\t"),
    ];
    arsort($counts);
    $separator = array_key_first($counts);
    return $separator ?: ',';
}

function csv_normalize_headers(array $headers): array {
    return array_map(function ($header) {
        $header = trim((string) $header);
        $header = substr($header, 0, 3) === "\xEF\xBB\xBF"
            ? substr($header, 3)
            : $header;
        return strtolower(trim(preg_replace('/\s+/', '_', $header)));
    }, $headers);
}
