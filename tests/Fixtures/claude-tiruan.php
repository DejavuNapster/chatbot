<?php

/*
 * Tiruan Claude Code untuk tes. Bicaranya sama dengan program aslinya, tetapi jawabannya diambil dari naskah.json di folder kerjanya:
 * - status: keluaran "auth status"
 * - statusSesudahLogin: status setelah "auth login" dijalankan
 * - akun, model: isi balasan pembuka
 * - modelBaru: model yang hanya disebut kalau pengambilan daftar terbarunya tidak dimatikan, seperti di program aslinya
 * - token, konteks: token yang dibaca di langkah pertama, dan ukuran konteks modelnya
 * - alatTambahan: alat lain yang dilaporkan sudah aktif
 * - giliran: satu daftar langkah untuk setiap proses. Unsur satu langkah: teks, ["alat", nama, isian], atau {"kejadian": pesan mentah},
 *   {"diam": detik}, {"berhenti": kode keluar}
 *
 * Semua yang diterimanya dicatat di catatan.jsonl.
 */

$script = json_decode(file_get_contents('naskah.json'), true);
$arguments = array_slice($argv, 1);

function record(array $entry): void
{
    file_put_contents('catatan.jsonl', json_encode($entry)."\n", FILE_APPEND);
}

function send(array $message): void
{
    fwrite(STDOUT, json_encode($message)."\n");
    fflush(STDOUT);
}

function receive(): array
{
    $line = fgets(STDIN);

    // Aplikasinya menutup percakapan.
    return $line === false ? exit(1) : json_decode($line, true);
}

function ask(string $method, array $params = []): array
{
    static $number = 0;
    $id = 'minta-'.++$number;

    send(['type' => 'control_request', 'request_id' => $id, 'request' => [
        'subtype' => 'mcp_message', 'server_name' => 'chatbot',
        'message' => ['jsonrpc' => '2.0', 'id' => $number, 'method' => $method, 'params' => $params],
    ]]);

    $reply = receive();

    if (($reply['response']['request_id'] ?? null) !== $id || ($reply['response']['response']['mcp_response']['id'] ?? null) !== $number) {
        fwrite(STDERR, 'Balasan tidak cocok: '.json_encode($reply));
        exit(2);
    }

    return $reply['response']['response']['mcp_response']['result'];
}

function stream(array $event): void
{
    send(['type' => 'stream_event', 'event' => $event]);
}

if ($arguments === ['auth', 'status']) {
    record(['perintah' => 'auth status']);
    echo json_encode(is_file('sudah-login') ? $script['statusSesudahLogin'] : $script['status']);
    exit;
}

if (array_slice($arguments, 0, 2) === ['auth', 'login']) {
    record(['perintah' => implode(' ', $arguments)]);
    touch('sudah-login');
    exit;
}

$file = $arguments[array_search('--system-prompt-file', $arguments, true) + 1];
$opening = receive();
$start = ['pid' => getmypid(), 'argumen' => $arguments, 'petunjuk' => file_get_contents($file), 'lingkungan' => array_keys(getenv())];

send(['type' => 'control_response', 'response' => ['subtype' => 'success', 'request_id' => $opening['request_id'], 'response' => [
    'models' => [...$script['model'], ...getenv('CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC') ? [] : $script['modelBaru'] ?? []], 'account' => $script['akun'],
]]]);

$question = fgets(STDIN);

if ($question === false) {
    record($start);
    exit;
}

record([...$start, 'pesan' => json_decode($question, true)['message']['content'], 'petunjukMasihAda' => is_file($file)]);

$tools = [];

if (in_array('--allowedTools', $arguments, true)) {
    ask('initialize', ['protocolVersion' => '2025-06-18']);
    $list = ask('tools/list')['tools'];
    record(['alat' => $list]);
    $tools = array_map(fn (array $tool): string => 'mcp__chatbot__'.$tool['name'], $list);
}

send(['type' => 'system', 'subtype' => 'init', 'tools' => [...$tools, ...$script['alatTambahan'] ?? []]]);

$turn = is_file('giliran') ? (int) file_get_contents('giliran') : 0;
file_put_contents('giliran', $turn + 1);

foreach ($script['giliran'][$turn] ?? [] as $stepNumber => $step) {
    // Seperti aslinya, token yang tersimpan sementara dilaporkan terpisah, dan setiap langkah punya angkanya sendiri.
    stream(['type' => 'message_start', 'message' => ['usage' => [
        'input_tokens' => 2, 'cache_creation_input_tokens' => 98, 'cache_read_input_tokens' => ($script['token'] ?? 700) - 100 + $stepNumber * 50, 'output_tokens' => 1,
    ]]]);
    $calls = [];

    foreach ((array) $step as $part) {
        if (is_string($part)) {
            stream(['type' => 'content_block_delta', 'delta' => ['type' => 'text_delta', 'text' => $part]]);
        } elseif (isset($part['kejadian'])) {
            send($part['kejadian']);
        } elseif (isset($part['diam'])) {
            usleep((int) ($part['diam'] * 1_000_000));
        } elseif (isset($part['berhenti'])) {
            fwrite(STDERR, 'mati mendadak');
            exit($part['berhenti']);
        } else {
            $id = 'toolu_'.$turn.$stepNumber.count($calls);
            stream(['type' => 'content_block_start', 'content_block' => ['type' => 'tool_use', 'id' => $id, 'name' => 'mcp__chatbot__'.$part[1]]]);
            stream(['type' => 'content_block_delta', 'delta' => ['type' => 'input_json_delta', 'partial_json' => json_encode($part[2])]]);
            $calls[$id] = $part;
        }
    }

    foreach ($calls as $id => [, $name, $input]) {
        $result = ask('tools/call', ['name' => $name, 'arguments' => $input, '_meta' => ['claudecode/toolUseId' => $id]]);
        record(['hasilAlat' => $result['content'][0]['text'], ...isset($result['content'][1]) ? ['gambarAlat' => $result['content'][1]] : []]);
    }
}

send(['type' => 'result', 'subtype' => 'success', 'is_error' => false, 'result' => '', 'modelUsage' => [
    $arguments[array_search('--model', $arguments, true) + 1] => ['contextWindow' => $script['konteks'] ?? 200_000],
]]);

// Program aslinya baru berakhir setelah aplikasinya menutup percakapan.
fgets(STDIN);
