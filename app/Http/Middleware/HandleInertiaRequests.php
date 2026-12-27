<?php

namespace App\Http\Middleware;

use App\Updates\ReleaseCheck;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(private readonly ReleaseCheck $releases) {}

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
            'update' => fn () => $request->user() === null ? null : $this->update(),
        ];
    }

    /**
     * @return array{is_due: bool, can_install: bool, release: ?array{version: string, notes: string, published_at: string, size: int}}
     */
    private function update(): array
    {
        $release = $this->releases->newer();

        return [
            'is_due' => $this->releases->isDue(),
            'can_install' => config('chat.data_folder') !== null,
            'release' => $release === null ? null : [
                'version' => $release->version,
                'notes' => $release->notes,
                'published_at' => $release->publishedAt,
                'size' => $release->size,
            ],
        ];
    }
}
