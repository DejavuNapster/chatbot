<?php

namespace App\Pc;

use App\Chat\PendingTurn;
use App\Files\PathNotAllowed;
use App\Files\TurnFiles;
use App\Models\Command;
use App\Models\Setting;

/**
 * Keadaan perintah selama satu giliran: boleh tidaknya model ini mengajukan, dan apa saja yang sudah diajukannya.
 */
class TurnCommands
{
    /** @var array<string, Command> perintah di jawaban ini, menurut panggilan alatnya */
    private array $commands = [];

    /** @var list<string> perintah yang ditolak pengguna di jawaban ini */
    private array $refused = [];

    public function __construct(public readonly TurnFiles $files, private readonly PcAccess $access) {}

    public static function for(PendingTurn $turn, TurnFiles $files): self
    {
        $commands = new self($files, Setting::commandAccess());

        foreach ($turn->resumes === null ? [] : Command::query()->where('message_id', $turn->resumes->id)->orderBy('id')->get() as $command) {
            $commands->commands[$command->tool_call_id] = $command;

            if ($command->status === CommandStatus::Declined) {
                $commands->refused[] = self::comparable($command->command);
            }
        }

        return $commands;
    }

    /** Saat melanjutkan jawaban, SDK membutuhkan alat yang tadi dijeda walaupun pengaturannya sudah dimatikan. */
    public function canRun(): bool
    {
        return $this->commands !== [] || $this->access->allows($this->files->isLocal);
    }

    public function has(string $toolCallId): bool
    {
        return isset($this->commands[$toolCallId]);
    }

    /** Ambil perintah yang akan dilaporkan. Sebagian server model memakai ulang nomor panggilannya, jadi hanya berlaku sekali. */
    public function take(string $toolCallId): ?Command
    {
        $command = $this->commands[$toolCallId] ?? null;
        unset($this->commands[$toolCallId]);

        return $command;
    }

    public function add(Command $command): void
    {
        $this->commands[$command->tool_call_id] = $command;
        $this->files->touchCommand();
    }

    /** Pengguna baru saja menolak perintah yang sama di jawaban ini. */
    public function wasRefused(string $command): bool
    {
        return in_array(self::comparable($command), $this->refused, true);
    }

    /**
     * Alamat Windows tempat perintah berjalan.
     *
     * @param  string  $path  nama folder terdaftar, alamat Windows, atau kosong
     *
     * @throws InvalidCommand
     */
    public function folder(string $path): string
    {
        if ($path === '') {
            return (string) getenv('USERPROFILE');
        }

        try {
            $real = $this->files->access->resolve($path)->real;
        } catch (PathNotAllowed) {
            $real = preg_match('/^[a-z]:[\\\\\/]/i', $path) === 1 ? realpath($path) : false;
        }

        if ($real === false || ! is_dir($real) || $this->files->access->hides($real)) {
            throw new InvalidCommand("Folder \"{$path}\" tidak ditemukan. Pakai nama folder yang bisa kamu akses atau alamat Windows lengkap, atau kosongkan.");
        }

        return $real;
    }

    private static function comparable(string $command): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($command)));
    }
}
