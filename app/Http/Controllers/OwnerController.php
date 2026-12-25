<?php

namespace App\Http\Controllers;

use App\Http\Requests\OwnerRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman Akun: nama dan kata sandi pemilik aplikasi.
 */
class OwnerController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Panel/Account');
    }

    public function updateName(OwnerRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        return back()->with('notice', 'Nama disimpan.');
    }

    /** Browser lain keluar sendiri, karena sesinya memuat jejak kata sandi yang lama. */
    public function updatePassword(OwnerRequest $request): RedirectResponse
    {
        $request->user()->update($request->safe()->only('password'));

        return back()->with('notice', 'Kata sandi diganti. Browser lain yang masih masuk perlu login lagi.');
    }
}
