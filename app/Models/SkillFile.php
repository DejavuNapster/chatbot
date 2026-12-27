<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Berkas teks yang ikut dengan skill impor. Hanya ada di database, jadi tidak bisa dijalankan.
 *
 * @property int $id
 * @property int $skill_id
 * @property string $path jalur di dalam folder skill, dengan garis miring
 * @property string $content
 */
class SkillFile extends Model
{
    public $timestamps = false;

    protected $fillable = ['path', 'content'];
}
