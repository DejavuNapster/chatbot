<?php

namespace App\Chat;

use App\Files\TurnFiles;
use App\Memory\TurnMemory;
use App\Pc\TurnCommands;

/**
 * Semua yang boleh dipakai dan sudah dilakukan model selama satu giliran.
 */
final readonly class TurnContext
{
    private function __construct(
        public bool $isLocal,
        public TurnMemory $memory,
        public TurnFiles $files,
        public TurnCommands $commands,
    ) {}

    public static function for(PendingTurn $turn): self
    {
        $files = TurnFiles::for($turn);

        return new self($turn->model->provider->is_local, TurnMemory::for($turn, $files), $files, TurnCommands::for($turn, $files));
    }

    /**
     * @return array{local: bool, sources: list<string>, files: list<string>, used_files: bool, secret: bool}
     */
    public function meta(): array
    {
        return [
            // Menentukan apakah percakapan ini boleh ditemukan model online nanti.
            'local' => $this->isLocal,
            'sources' => $this->memory->sources(),
            ...$this->files->meta(),
        ];
    }
}
