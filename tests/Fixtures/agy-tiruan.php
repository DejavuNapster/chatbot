<?php

/*
 * Tiruan Antigravity CLI untuk tes, dipanggil dengan folder naskahnya. Bicaranya sama dengan program aslinya, tetapi jawabannya
 * diambil dari naskah.json:
 * - versi, status, statusSesudahLogin: keluaran perintah pendek. Status kosong berarti belum login
 * - kuota: daftar [sisa, waktu pulih] untuk "usage"
 * - model, paket: isi balasan sesi baru. Kalau tidak ada paket, akunnya bukan langganan
 * - token, konteks: token yang dibaca di langkah pertama, dan ukuran konteks modelnya
 * - bocor: benar kalau aturan di folder kerjanya ikut dimuat
 * - giliran: satu daftar langkah untuk setiap pertanyaan. Unsur satu langkah: teks, ["alat", nama, isian], atau {"alatLain": nama},
 *   {"minta": permintaan lain ke aplikasi}, {"susulan": true} untuk menunggu dihentikan lalu ditanya lagi, {"diam": detik}, {"gagal": pesan kesalahan}, {"akhir": alasan berhenti}, {"berhenti": kode keluar}
 *
 * Semua yang diterimanya dicatat di catatan.jsonl.
 */

$folder = $argv[1];
$arguments = array_slice($argv, 2);
$script = json_decode(file_get_contents("{$folder}/naskah.json"), true);

function record(array $entry): void
{
    file_put_contents($GLOBALS['folder'].'/catatan.jsonl', json_encode($entry)."\n", FILE_APPEND);
}

/**
 * @param  resource  $stream
 */
function send($stream, array $message): void
{
    fwrite($stream, json_encode(['jsonrpc' => '2.0', ...$message])."\n");
    fflush($stream);
}

/**
 * @param  resource  $stream
 */
function receive($stream): array
{
    $line = fgets($stream);

    // Aplikasinya menutup percakapan.
    return $line === false ? exit(0) : json_decode($line, true);
}

function reply(array $request, array $result): void
{
    send(STDOUT, ['id' => $request['id'], 'result' => $result]);
}

function fail(array $request, int $code, string $message): never
{
    send(STDOUT, ['id' => $request['id'], 'error' => ['code' => $code, 'message' => $message]]);
    fgets(STDIN);
    exit;
}

function update(array $update): void
{
    send(STDOUT, ['method' => 'session/update', 'params' => ['sessionId' => $GLOBALS['session'], 'update' => $update]]);
}

function useTool(string $method, array $params = []): array
{
    static $number = 0;

    send($GLOBALS['pipes'][0], ['id' => ++$number, 'method' => $method, 'params' => $params ?: (object) []]);

    return receive($GLOBALS['pipes'][1])['result'];
}

$command = implode(' ', array_slice($arguments, 0, 2));

if ($arguments[0] !== 'acp') {
    record(['perintah' => implode(' ', $arguments)]);
}

if ($command === '--version') {
    exit($script['versi']."\n");
}

if ($command === 'login --status') {
    $status = is_file("{$folder}/sudah-login") ? $script['statusSesudahLogin'] : $script['status'];
    echo $status ?? 'Not signed in.';
    exit($status === null ? 1 : 0);
}

if ($command === 'login') {
    touch("{$folder}/sudah-login");
    exit;
}

if ($command === 'usage --json') {
    record(['sesiSaatMemeriksaKuota' => count(glob("{$folder}/data/brain/*"))]);
    exit(json_encode(['command' => ['data' => ['groups' => [['buckets' => array_map(
        fn (array $bucket): array => ['remaining_fraction' => $bucket[0], 'reset_time' => $bucket[1]], $script['kuota'],
    )]]]]]));
}

if ($command === 'conversations clean') {
    // Seperti aslinya, salinan percakapannya di folder brain tidak ikut terhapus.
    $isKnown = is_file($file = "{$folder}/data/{$arguments[3]}.db") && unlink($file);
    fwrite(STDERR, $isKnown ? '' : 'Error: conversation not found');
    exit($isKnown ? 0 : 1);
}

$opening = receive(STDIN);
reply($opening, ['protocolVersion' => 1, 'agentInfo' => ['name' => 'agy', 'version' => $script['versi']]]);

$new = receive(STDIN);
record([
    'pid' => getmypid(), 'argumen' => $arguments, 'sesi' => $new['params'], 'lingkungan' => array_keys(getenv()),
    'agen' => file_get_contents('.agents/agents/chatbot.md'), 'folderKerja' => getcwd(),
]);

if ($script['status'] === null) {
    fail($new, -32000, 'Authentication required');
}

$session = sprintf('%08x-0000-4000-8000-%012x', random_int(0, 0xFFFFFFFF), getmypid());
mkdir("{$folder}/data/brain/{$session}", recursive: true);
touch("{$folder}/data/{$session}.db");
reply($new, [
    'sessionId' => $session,
    'models' => ['availableModels' => array_map(fn (string $model): array => ['modelId' => $model], $script['model'])],
    '_meta' => ['antigravity' => $script['paket'] === null ? [] : ['tier' => ['id' => $script['paket']]]],
]);

$tools = [];

foreach ($new['params']['mcpServers'] as $server) {
    $server = proc_open([$server['command'], ...$server['args']], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
    useTool('initialize', ['protocolVersion' => '2025-06-18']);
    $tools = useTool('tools/list')['tools'];
    record(['alat' => $tools]);
}

$choice = receive(STDIN);
record(['model' => $choice['params']['modelId']]);
reply($choice, []);

$question = receive(STDIN);
record(['pesan' => $question['params']['prompt']]);

$turn = is_file("{$folder}/giliran") ? (int) file_get_contents("{$folder}/giliran") : 0;
file_put_contents("{$folder}/giliran", $turn + 1);

if ($script['bocor'] ?? false) {
    update(['sessionUpdate' => 'agent_message_chunk', 'content' => ['type' => 'text', 'text' => file_get_contents('AGENTS.md')]]);
}

$end = 'end_turn';

// Seperti aslinya, laporan pertama datang sebelum modelnya membaca apa pun.
update(['sessionUpdate' => 'usage_update', 'used' => 0, 'size' => $script['konteks'] ?? 1_048_576]);

foreach ($script['giliran'][$turn] ?? [] as $stepNumber => $step) {
    $calls = [];
    update(['sessionUpdate' => 'agent_thought_chunk', 'content' => ['type' => 'text', 'text' => 'Hmm']]);

    foreach ((array) $step as $part) {
        if (is_string($part)) {
            update(['sessionUpdate' => 'agent_message_chunk', 'content' => ['type' => 'text', 'text' => $part]]);
        } elseif (isset($part['diam'])) {
            usleep((int) ($part['diam'] * 1_000_000));
        } elseif (isset($part['gagal'])) {
            fail($question, -32603, $part['gagal']);
        } elseif (isset($part['akhir'])) {
            $end = $part['akhir'];
        } elseif (isset($part['berhenti'])) {
            fwrite(STDERR, 'mati mendadak');
            exit($part['berhenti']);
        } elseif (isset($part['susulan'])) {
            record(['permintaan' => receive(STDIN)['method']]);
            reply($question, ['stopReason' => 'cancelled']);
            $question = receive(STDIN);
            record(['pesan' => $question['params']['prompt']]);
        } elseif (isset($part['minta'])) {
            send(STDOUT, ['id' => 'lain', 'method' => $part['minta'], 'params' => []]);
            record(['jawabanPermintaan' => receive(STDIN)['error']['code'] ?? null]);
        } else {
            $calls[] = $part;
        }
    }

    update(['sessionUpdate' => 'usage_update', '_meta' => ['antigravity' => ['turnUsage' => ['inputTokens' => ($script['token'] ?? 700) * ($stepNumber + 1)]]]]);

    // Beberapa alat dari satu langkah dijalankan bergantian.
    foreach ($calls as $callNumber => $call) {
        $id = "panggilan-{$turn}-{$stepNumber}-{$callNumber}";
        $name = $call['alatLain'] ?? 'mcp_chatbot_'.$call[1];
        update(['sessionUpdate' => 'tool_call', 'toolCallId' => $id, 'name' => $name, 'rawInput' => [...$call[2] ?? [], 'toolSummary' => 'Keterangan dari Antigravity']]);
        send(STDOUT, ['id' => "izin-{$id}", 'method' => 'session/request_permission', 'params' => [
            'toolCall' => ['toolCallId' => $id, 'name' => $name],
            'options' => [['optionId' => 'allow', 'kind' => 'allow_once'], ['optionId' => 'deny', 'kind' => 'reject_once']],
        ]]);

        if ((receive(STDIN)['result']['outcome']['optionId'] ?? null) === 'allow') {
            record(['hasilAlat' => useTool('tools/call', ['name' => $call[1], 'arguments' => $call[2]])['content'][0]['text']]);
            update(['sessionUpdate' => 'tool_call_update', 'toolCallId' => $id, 'status' => 'completed']);
        } else {
            record(['ditolak' => $name]);
        }
    }
}

reply($question, ['stopReason' => $end]);

// Program aslinya baru berakhir setelah aplikasinya menutup percakapan.
fgets(STDIN);
