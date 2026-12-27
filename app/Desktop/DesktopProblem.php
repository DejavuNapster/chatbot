<?php

namespace App\Desktop;

use RuntimeException;

/**
 * Windows atau aplikasinya tidak bisa melakukan yang diminta. Pesannya untuk pengguna dan model.
 */
class DesktopProblem extends RuntimeException
{
    /** Keadaan yang dilaporkan skrip use-app.ps1. */
    private const REPORTED = [
        'closed' => 'Jendela aplikasinya sudah tertutup. Buka lagi dengan buka_aplikasi.',
        'elevated' => 'Aplikasi ini berjalan sebagai administrator, jadi tidak bisa dipakai model.',
        'gone' => 'Elemen dengan nomor itu sudah tidak ada. Baca lagi jendelanya dengan baca_aplikasi, lalu pakai nomor yang baru.',
        'changed' => 'Elemen itu sudah berubah, jadi tidak dikerjakan. Baca lagi jendelanya dengan baca_aplikasi.',
        'disabled' => 'Elemen itu sedang mati. Mungkin ada isian lain yang harus dilengkapi, atau ada dialog yang harus dijawab dulu.',
        'behind' => 'Jendelanya tidak bisa ditampilkan paling depan, jadi tidak ada yang diketik atau diklik. Coba lagi, atau minta pengguna mengeklik jendela itu.',
        'password' => 'Kursornya berada di kolom kata sandi, yang hanya boleh diisi pengguna.',
        'unclickable' => 'Elemen itu tidak bisa diklik. Mungkin tertutup atau belum terlihat. Coba gulir dulu.',
        'unfilled' => 'Teksnya tidak masuk seperti yang diminta. Baca lagi jendelanya untuk melihat isinya sekarang.',
        'unscrollable' => 'Tidak ada bagian yang bisa digulir di jendela ini.',
        'unopened' => 'Aplikasinya tidak menampilkan jendela dalam 20 detik. Mungkin Windows meminta izin administrator, atau aplikasinya masih memuat.',
    ];

    public static function reported(string $code): self
    {
        return new self(self::REPORTED[$code] ?? 'Aplikasinya tidak menjawab dengan benar. Coba lagi.');
    }
}
