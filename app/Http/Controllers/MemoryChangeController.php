<?php

namespace App\Http\Controllers;

use App\Memory\MemoryStore;
use App\Models\MemoryChange;
use Illuminate\Http\RedirectResponse;

class MemoryChangeController extends Controller
{
    public function __construct(private readonly MemoryStore $store) {}

    public function accept(MemoryChange $change): RedirectResponse
    {
        $this->store->accept($change);

        return back();
    }

    public function cancel(MemoryChange $change): RedirectResponse
    {
        return $this->store->cancel($change)
            ? back()
            : back()->with('problem', 'Ingatan ini sudah berubah lagi. Atur lewat halaman Ingatan.');
    }
}
