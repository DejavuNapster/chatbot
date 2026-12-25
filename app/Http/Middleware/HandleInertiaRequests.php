<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'user' => fn () => $request->user()?->only('name'),
            'notice' => fn () => $request->session()->get('notice'),
            'problem' => fn () => $request->session()->get('problem'),
            'problemUrl' => fn () => $request->session()->get('problem_url'),
        ];
    }
}
