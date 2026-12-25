<?php

namespace App\Pc;

use App\Models\Command;

class CommandStore
{
    /** Prosesnya dihentikan oleh CommandRunner, yang memeriksa keadaan ini selama berjalan. */
    public function requestStop(Command $command): void
    {
        $this->move($command, CommandStatus::Running, CommandStatus::Stopping);
    }

    /** Perintah yang masih berjalan ikut berhenti, karena CommandRunner tidak menemukan catatannya lagi. */
    public function deleteForConversation(string $conversationId): void
    {
        Command::query()->where('conversation_id', $conversationId)->delete();
    }

    private function move(Command $command, CommandStatus $from, CommandStatus $to): void
    {
        Command::query()->whereKey($command->id)->where('status', $from)->update(['status' => $to]);
    }
}
