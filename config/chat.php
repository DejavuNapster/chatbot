<?php

return [

    // Nama host yang boleh membuka aplikasi. Selain ini ditolak.
    'hosts' => ['chatbot.test', 'localhost', '127.0.0.1'],

    // Batas waktu menunggu model, dalam detik. Model lokal bisa lama saat pertama dimuat.
    'request_timeout' => 600,

    // Panjang judul percakapan yang diambil dari pesan pertama.
    'title_length' => 60,

    'uploads' => [
        'max_kilobytes' => 25 * 1024,
        'max_per_message' => 10,
        'max_document_characters' => 100_000,
        'unsent_lifetime_hours' => 24,
    ],

    // Batas ingatan, dalam huruf. Semua ingatan ikut di setiap permintaan ke model.
    'memory' => [
        'max_fact_length' => 300,
        'max_total_length' => 8_000,
        'max_changes_per_turn' => 10,
    ],

];
