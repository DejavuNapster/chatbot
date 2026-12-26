<?php

namespace App\Chat;

/**
 * Tempat menyimpan usulan dari model yang menunggu persetujuan pengguna, misalnya rencana file atau perintah.
 */
interface ProposalStore
{
    /** Yang belum diputuskan gugur, karena percakapannya sudah berjalan tanpa usulan itu. */
    public function cancelPending(string $conversationId): void;

    /** Masih ada yang menunggu pengguna atau sedang dikerjakan di jawaban ini. */
    public function isUndecided(string $messageId): bool;

    /** Ada yang sudah dikerjakan di PC ini oleh jawaban ini. */
    public function hasRun(string $messageId): bool;

    /** Ada yang belum punya jawaban untuk menampilkannya. */
    public function hasUnattached(string $conversationId): bool;

    /** Tampilkan yang berasal dari giliran ini di bawah jawabannya. */
    public function attach(string $conversationId, string $messageId): void;

    /** Jawabannya diganti atau dihapus. Yang sudah dikerjakan di PC ini tetap tercatat. */
    public function discard(string $messageId): void;

    public function deleteForConversation(string $conversationId): void;
}
