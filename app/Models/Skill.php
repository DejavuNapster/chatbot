<?php

namespace App\Models;

use Database\Factories\SkillFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Ai\Models\Conversation;

/**
 * Skill: cara kerja yang diajarkan pengguna, dan bisa dipanggil lagi di percakapan mana pun.
 *
 * @property int $id
 * @property string $name
 * @property string $when_to_use
 * @property string $steps
 * @property bool $local_only
 * @property ?string $conversation_id
 * @property ?Conversation $conversation
 * @property Collection<int, SkillFile> $files
 */
class Skill extends Model
{
    /** @use HasFactory<SkillFactory> */
    use HasFactory;

    protected $fillable = ['name', 'when_to_use', 'steps', 'local_only', 'conversation_id'];

    protected function casts(): array
    {
        return ['local_only' => 'boolean'];
    }

    /**
     * Percakapan asal. Kosong kalau ditulis sendiri oleh pengguna.
     *
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return HasMany<SkillFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(SkillFile::class)->orderBy('id');
    }

    /**
     * Skill yang boleh diketahui model. Model online tidak pernah menerima skill "Hanya model lokal".
     *
     * @param  Builder<Skill>  $query
     */
    public function scopeVisibleTo(Builder $query, bool $isLocal): void
    {
        $query->when(! $isLocal, fn (Builder $query) => $query->where('local_only', false));
    }

    /**
     * Semua skill untuk halaman yang mengelolanya.
     *
     * @return list<array<string, mixed>>
     */
    public static function summaries(): array
    {
        return self::query()->with(['conversation:id,title', 'files:id,skill_id,path'])->orderByRaw('lower(name)')->get()
            ->map(fn (self $skill): array => [
                ...$skill->only(['id', 'name', 'when_to_use', 'steps', 'local_only']),
                'files' => $skill->files->map->only(['id', 'path'])->all(),
                'conversation' => $skill->conversation?->only(['id', 'title']),
            ])->all();
    }

    /**
     * @return array{name: string, when_to_use: string, steps: string, local_only: bool}
     */
    public function content(): array
    {
        return $this->only(['name', 'when_to_use', 'steps', 'local_only']);
    }

    /**
     * Langkahnya untuk dibaca model.
     *
     * @param  bool  $canReadFiles  model ini punya alat untuk membaca berkas pendukungnya
     */
    public function instructions(bool $canReadFiles = true): string
    {
        $files = $canReadFiles && $this->files->isNotEmpty()
            ? "\n\nBerkas pendukungnya: {$this->files->implode('path', ', ')}. Baca dengan baca_file_skill kalau langkahnya merujuk ke sana. Berkas ini tidak ada di PC pengguna, jadi skripnya tidak bisa langsung dijalankan."
            : '';

        return "Langkah skill \"{$this->name}\":\n{$this->steps}{$files}\n\nIkuti langkah ini. Jangan menghapus apa pun kecuali langkahnya memang menyuruh menghapus. Kalau pesan pengguna meminta sesuatu yang berbeda, permintaan pengguna yang diutamakan. Koreksi dari pengguna berlaku untuk tugas ini saja: kerjakan ulang tugasnya dengan koreksi itu, dan jangan katakan skill-nya berubah.";
    }
}
