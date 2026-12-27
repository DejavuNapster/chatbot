<?php

/*
 * Server alat yang dijalankan Antigravity untuk satu jawaban. Dipanggil dengan folder jawaban itu, tanpa Laravel.
 *
 * Server ini tidak menjalankan apa pun. Alatnya dijalankan proses yang menulis jawaban, dengan batas dan persetujuan aplikasi.
 * Hasilnya dititipkan sebagai hasil-1.json, hasil-2.json, dan seterusnya, sesuai urutan panggilannya.
 */

/** Lebih lama dari alat paling lambat: menyambung ke server lalu memanggilnya, masing-masing 120 detik. */
const SECONDS = 270;

$folder = $argv[1];
$number = 0;

while (($line = fgets(STDIN)) !== false) {
    $message = json_decode($line, true);

    if (! isset($message['id'])) {
        continue;
    }

    $params = $message['params'] ?? [];
    $result = match ($message['method'] ?? null) {
        'initialize' => [
            'protocolVersion' => $params['protocolVersion'] ?? '2025-06-18',
            'capabilities' => ['tools' => (object) []],
            'serverInfo' => ['name' => 'chatbot', 'version' => '1.0.0'],
        ],
        'tools/list' => json_decode(file_get_contents("{$folder}/alat.json")),
        'tools/call' => ['content' => [['type' => 'text', 'text' => delivered("{$folder}/hasil-".++$number.'.json', $params['name'])]]],
        default => null,
    };

    echo json_encode(['jsonrpc' => '2.0', 'id' => $message['id'], ...$result === null
        ? ['error' => ['code' => -32601, 'message' => 'Tidak didukung.']]
        : ['result' => $result],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
}

function delivered(string $file, string $tool): string
{
    $until = microtime(true) + SECONDS;

    while (! is_file($file) && microtime(true) < $until) {
        usleep(20_000);
        clearstatcache();
    }

    $delivery = is_file($file) ? json_decode(file_get_contents($file), true) : null;

    return ($delivery['alat'] ?? null) === $tool ? $delivery['hasil'] : 'Alat ini tidak dijalankan.';
}
