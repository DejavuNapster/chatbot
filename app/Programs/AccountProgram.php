<?php

namespace App\Programs;

use App\Ai\Effort;

/**
 * Program resmi yang terpasang di PC ini, untuk memakai langganan pengguna. Login dan tokennya hanya diurus program itu sendiri.
 */
interface AccountProgram
{
    /**
     * @return array{installed: bool, signed_in: bool, other_account: bool, plan: ?string}
     */
    public function status(): array;

    /**
     * Program membuka halaman login di browser, dan baru kembali setelah pengguna selesai.
     *
     * @return array{installed: bool, signed_in: bool, other_account: bool, plan: ?string}
     */
    public function signIn(): array;

    /**
     * Model untuk akun ini. Tidak memakai kuota.
     *
     * @return list<array{model: string, label?: ?string, efforts?: list<Effort>, is_extra?: bool}>
     */
    public function models(): array;

    /**
     * Setiap batas yang berlaku: bagian yang tersisa, dan waktu pulihnya dalam detik Unix. Waktunya kosong kalau belum dipakai lagi sejak pulih.
     *
     * @return list<array{period: ?string, remaining: float, resets_at: ?int}>|null kosong kalau tidak diketahui
     */
    public function usage(): ?array;

    /**
     * @param  list<array<string, string>>  $content  isi pesan dari ProgramPrompt
     * @param  int  $maxSteps  langkah terakhir hanya untuk menjawab, seperti di SDK
     */
    public function answer(string $instructions, string $model, array $content, ProgramTools $tools = new ProgramTools([]), int $maxSteps = 1, ?int $quietSeconds = null, ?Effort $effort = null): ProgramAnswer;
}
