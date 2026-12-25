<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnerAccountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        User::owner()->update(['name' => 'Budi', 'password' => 'sandi-lama']);
        $this->actingAs(User::owner());
    }

    public function test_nama_bisa_diganti(): void
    {
        $this->patch('/panel/account/name', ['name' => ' Budi  Baru '])->assertSessionHasNoErrors();
        $this->patch('/panel/account/name', ['name' => ''])->assertSessionHasErrors(['name' => 'Isi nama Anda.']);

        $this->get('/panel/account')->assertInertia(fn (Assert $page) => $page->component('Panel/Account')->where('user.name', 'Budi Baru'));
    }

    public function test_sandi_baru_memerlukan_sandi_lama(): void
    {
        $new = ['password' => 'sandi-baru', 'password_confirmation' => 'sandi-baru'];

        $this->put('/panel/account/password', ['current_password' => 'tebakan', ...$new])->assertSessionHasErrors(['current_password' => 'Kata sandi yang sekarang salah.']);
        $this->assertTrue(Hash::check('sandi-lama', User::owner()->password));

        $this->put('/panel/account/password', ['current_password' => 'sandi-lama', ...$new])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('sandi-baru', User::owner()->password));
    }

    public function test_mengganti_sandi_mengeluarkan_browser_lain_tetapi_bukan_browser_ini(): void
    {
        $this->get('/panel/account')->assertOk();
        $other = session()->all();

        $this->put('/panel/account/password', ['current_password' => 'sandi-lama', 'password' => 'sandi-baru', 'password_confirmation' => 'sandi-baru']);
        $this->get('/panel/account')->assertOk();

        Auth::forgetGuards();
        $this->flushSession();
        $this->withSession($other)->get('/panel/account')->assertRedirect('/login');
    }
}
