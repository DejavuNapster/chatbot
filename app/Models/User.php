<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Hanya penanda di database. Pengguna login dengan nama, bukan email. */
    private const OWNER_EMAIL = 'lokal@chatbot.test';

    /** Satu-satunya pengguna aplikasi ini. Sampai akunnya dibuat, kata sandinya acak dan tidak diketahui siapa pun. */
    public static function owner(): self
    {
        return self::query()->firstOrCreate(
            ['email' => self::OWNER_EMAIL],
            ['name' => 'Pengguna lokal', 'password' => Str::random(40)],
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
