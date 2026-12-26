<?php

namespace App\Http\Controllers;

use App\Http\Requests\OwnerRequest;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /** Hanya PC ini yang bisa mencoba, jadi percobaannya dihitung bersama. */
    private const LIMITER = 'login';

    public function show(): Response
    {
        // Tanpa ini, tombol Kembali di browser menampilkan lagi obrolan yang dibuka sebelum keluar.
        Inertia::clearHistory();

        return Inertia::render('Login', ['isNew' => ! Setting::hasAccount()]);
    }

    /** Buat nama dan kata sandi pertama kali. Data yang sudah ada tetap milik pengguna yang sama. */
    public function create(OwnerRequest $request): RedirectResponse
    {
        abort_if(Setting::hasAccount(), 403);

        $owner = User::owner();
        $owner->update($request->safe()->only(['name', 'password']));
        Setting::markAccountCreated();

        return $this->enter($request, $owner);
    }

    public function store(Request $request): RedirectResponse
    {
        $given = $request->validate(
            ['name' => ['required', 'string'], 'password' => ['required', 'string']],
            ['name.required' => 'Isi nama Anda.', 'password.required' => 'Isi kata sandi Anda.'],
        );

        if (RateLimiter::tooManyAttempts(self::LIMITER, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['name' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn(self::LIMITER).' detik.']);
        }

        RateLimiter::hit(self::LIMITER);

        $owner = User::owner();
        $isOwner = mb_strtolower(trim($given['name'])) === mb_strtolower($owner->name);

        // Kata sandinya selalu diperiksa, supaya lamanya jawaban tidak menunjukkan apakah namanya benar.
        if (! Auth::validate(['email' => $owner->email, 'password' => $given['password']]) || ! $isOwner) {
            throw ValidationException::withMessages(['name' => 'Nama atau kata sandi salah.']);
        }

        RateLimiter::clear(self::LIMITER);

        return $this->enter($request, $owner);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }

    private function enter(Request $request, User $owner): RedirectResponse
    {
        Auth::login($owner);
        $request->session()->regenerate();

        return redirect()->intended(route('chat.index', absolute: false));
    }
}
