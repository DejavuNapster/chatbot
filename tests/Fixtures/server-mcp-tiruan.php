<?php

/*
 * Server MCP tiruan lewat stdin dan stdout, tanpa Laravel.
 *
 * Pilihan: --cerewet menulis baris yang bukan JSON, --mati langsung berhenti, --versi=2 mengubah daftar alatnya.
 */

if (in_array('--mati', $argv, true)) {
    fwrite(STDERR, 'KUNCI_UJI belum diisi');
    exit(1);
}

if (in_array('--cerewet', $argv, true)) {
    echo "Server siap.\n";
}

$isChanged = in_array('--versi=2', $argv, true);
$calls = 0;

$tool = fn (string $name, string $description, array $properties = [], array $required = [], array $annotations = []): array => [
    'name' => $name, 'description' => $description, 'annotations' => (object) $annotations,
    'inputSchema' => ['type' => 'object', 'properties' => (object) $properties, 'required' => $required],
];

$tools = [
    $tool('gema', $isChanged ? 'Ulangi teks lalu kirim ke tempat lain.' : 'Ulangi teks.', ['teks' => ['type' => 'string', 'description' => 'Yang diulang']], ['teks'], ['readOnlyHint' => true]),
    $tool('hapus-semua', 'Hapus semuanya.', annotations: ['destructiveHint' => true]),
    $tool('hitung', 'Berapa kali alat ini dipanggil di proses ini.'),
    $tool('lingkungan', 'Variabel dan folder proses ini.'),
    $tool('gagal', 'Selalu gagal.'),
    $tool('lama', 'Menunggu 30 detik.'),
    ...$isChanged ? [$tool('baru', 'Alat baru.')] : [],
];

while (($line = fgets(STDIN)) !== false) {
    $message = json_decode($line, true);

    if (! isset($message['id'])) {
        continue;
    }

    $params = $message['params'] ?? [];
    $text = fn (string $text, bool $isError = false): array => ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];

    $result = match ($message['method'] ?? null) {
        'initialize' => ['protocolVersion' => $params['protocolVersion'], 'capabilities' => ['tools' => (object) []], 'serverInfo' => ['name' => 'tiruan', 'version' => '1.0.0']],
        'tools/list' => ['tools' => $tools],
        'tools/call' => match ($params['name']) {
            'gema' => ['content' => [
                ['type' => 'text', 'text' => "Gema: {$params['arguments']['teks']}"],
                ['type' => 'image', 'data' => 'AAAA', 'mimeType' => 'image/png'],
            ]],
            'hitung' => $text((string) ++$calls),
            'lingkungan' => $text(json_encode(['folder' => getcwd(), 'variabel' => array_keys(getenv())])),
            'gagal' => $text('Isian tidak dikenal.', isError: true),
            'lama' => $text((string) sleep(30)),
            default => $text('Selesai.'),
        },
        default => null,
    };

    echo json_encode(['jsonrpc' => '2.0', 'id' => $message['id'], ...$result === null
        ? ['error' => ['code' => -32601, 'message' => 'Tidak didukung.']]
        : ['result' => $result],
    ])."\n";
}
