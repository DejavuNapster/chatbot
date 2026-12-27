<?php

$data = env('CHATBOT_DATA');

return [

    // Folder data aplikasi hasil pemasangan, dari Chatbot.exe. Kosong kalau dijalankan dari proyeknya.
    // Alamatnya bisa memakai nama pendek 8.3, sedangkan pengguna dan model menulis nama panjangnya.
    'data_folder' => $data ? (realpath($data) ?: $data) : null,

    // Nama host yang boleh membuka aplikasi. Selain ini ditolak.
    'hosts' => ['chatbot.test', 'localhost', '127.0.0.1'],

    // Batas waktu menunggu model, dalam detik. Model lokal bisa lama saat pertama dimuat.
    'request_timeout' => 600,

    // Batas berpikir setiap langkah untuk model lokal yang hanya bisa berpikir atau tidak. Tingkat Maks tidak dibatasi.
    'thinking_tokens' => ['low' => 512, 'medium' => 2_048, 'high' => 8_192],

    // Panjang judul percakapan yang diambil dari pesan pertama.
    'title_length' => 60,

    'uploads' => [
        'max_kilobytes' => 25 * 1024,
        'max_per_message' => 10,
        'max_document_characters' => 100_000,
        'unsent_lifetime_hours' => 24,
    ],

    // Versi baru untuk aplikasi hasil pemasangan, dari rilis di repo publiknya.
    'updates' => [
        'latest' => 'https://api.github.com/repos/DejavuNapster/chatbot/releases/latest',
        'downloads' => 'https://github.com/DejavuNapster/chatbot/releases/download/',
        'max_bytes' => 500 * 1024 * 1024,
    ],

    // Batas ukuran file cadangan. nginx menerima unggahan sampai 512 MB.
    'backup' => [
        'max_kilobytes' => 500 * 1024,
        'max_unpacked_bytes' => 2_000_000_000,
    ],

    // Batas ingatan, dalam huruf. Semua ingatan ikut di setiap permintaan ke model.
    'memory' => [
        'max_fact_length' => 300,
        'max_total_length' => 8_000,
        'max_changes_per_turn' => 10,
    ],

    // Batas skill, dalam huruf. Nama dan kapan dipakainya ikut di setiap permintaan ke model.
    'skills' => [
        'max_count' => 40,
        // Mengikuti standar Agent Skills, supaya skill dari luar bisa diimpor utuh.
        'max_name_length' => 64,
        'max_when_length' => 1_024,
        'max_steps_length' => 20_000,
        'when_in_list' => 500,
        'max_files' => 30,
        'max_file_length' => 100_000,
        'max_import' => 20,
        'max_import_kilobytes' => 5_120,
        'max_unpacked_bytes' => 20_000_000,
        'max_drafts_per_turn' => 3,
    ],

    // Kapan dan bagaimana percakapan yang panjang diringkas. Bagian dihitung dari ukuran konteks model.
    'context' => [
        'compact_share' => 0.8,
        // Seluruh riwayat dikirim ulang di setiap pesan, jadi batas ini menjaga kuota walaupun konteksnya masih muat.
        'compact_tokens' => 200_000,
        'kept_messages' => 6,
        'kept_share' => 0.3,
        // Ukuran satu bagian yang diringkas sekaligus.
        'part_share' => 0.5,
        'part_tokens' => 130_000,
        'message_characters' => 12_000,
    ],

    // Batas saat model bekerja dengan file di PC ini.
    'files' => [
        'max_entries' => 200,
        'max_matches' => 30,
        'search_seconds' => 15,
        // Model lokal biasanya hanya memuat sekitar 32.000 token, jadi file panjang dibaca bertahap.
        'characters_per_part' => 12_000,
        'max_plan_items' => 500,
        // Di mode Otomatis, rencana yang lebih besar tetap menunggu persetujuan.
        'max_automatic_items' => 20,
        'backup_days' => 30,
    ],

    // Batas saat perintah PowerShell yang disetujui pengguna dijalankan. Panjang dihitung dalam huruf.
    'commands' => [
        'max_length' => 4_000,
        // Harus di bawah batas menunggu nginx di jalankan.ps1.
        'seconds' => 600,
        'max_output_bytes' => 5 * 1024 * 1024,
        'output_shown' => 30_000,
        'output_for_model' => 8_000,
        'output_in_history' => 2_000,
    ],

    // Batas untuk alat dari server MCP yang dipasang pengguna. Panjang dihitung dalam huruf.
    'tools' => [
        // Satu panggilan, termasuk menjalankan programnya.
        'seconds' => 120,
        // Keterangan semua alat yang menyala ikut di setiap permintaan ke model.
        'max_active' => 40,
        'output_shown' => 30_000,
        'output_for_model' => 20_000,
        'output_in_history' => 2_000,
    ],

    // Browser yang dipakai model. Kalau command kosong, Chrome dicari dulu, lalu Edge. Panjang dihitung dalam huruf.
    'browser' => [
        'command' => null,
        'folder' => $data ? $data.DIRECTORY_SEPARATOR.'browser' : null,
        'arguments' => [],
        // Model lokal biasanya hanya memuat sekitar 32.000 token, dan setiap langkah menambah satu bagian halaman.
        'characters_per_part' => 6_000,
        'max_steps' => 25,
        'max_text' => 5_000,
    ],

    // Aplikasi Windows yang dipakai model. Banyak langkahnya mengikuti browser. Panjang dihitung dalam huruf.
    'desktop' => [
        'enabled' => true,
        'characters_per_part' => 6_000,
        'max_text' => 5_000,
    ],

    // Claude Code, untuk memakai langganan Claude. Kalau kosong, programnya dicari dan foldernya ditentukan sendiri.
    'claude' => [
        'command' => null,
        'folder' => $data ? $data.DIRECTORY_SEPARATOR.'claude' : null,
        'login_seconds' => 300,
    ],

    // Antigravity CLI, untuk memakai langganan Gemini. Kalau kosong, programnya dicari dan foldernya ditentukan sendiri.
    'antigravity' => [
        'command' => null,
        'folder' => $data ? $data.DIRECTORY_SEPARATOR.'antigravity' : null,
        'data_folder' => null,
        'login_seconds' => 300,
    ],

];
