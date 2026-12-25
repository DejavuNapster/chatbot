<?php

namespace App\Http\Controllers;

use App\Ai\ErrorTranslator;
use App\Ai\ModelCatalog;
use App\Ai\ProviderDriver;
use App\Http\Requests\ProviderRequest;
use App\Models\Folder;
use App\Models\Provider;
use App\Models\ProviderModel;
use App\Models\Setting;
use Closure;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ProviderController extends Controller
{
    public function __construct(
        private readonly ModelCatalog $catalog,
        private readonly ErrorTranslator $errors,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Settings', [
            'providers' => Provider::query()->with('models')->orderBy('id')->get()->map(fn (Provider $provider): array => [
                'id' => $provider->id,
                'name' => $provider->name,
                'driver' => $provider->driver->value,
                'url' => $provider->url,
                'has_api_key' => filled($provider->api_key),
                'is_active' => $provider->is_active,
                'is_local' => $provider->is_local,
                'models' => $provider->models->map(fn (ProviderModel $model): array => [
                    ...$model->only(['id', 'model', 'label', 'supports_images', 'is_enabled', 'is_default']),
                    'supports_tools' => $model->canUseTools(),
                ]),
            ]),
            'drivers' => array_map(fn (ProviderDriver $driver): array => [
                'value' => $driver->value,
                'label' => $driver->label(),
                'default_url' => $driver->defaultUrl(),
                'requires_api_key' => $driver->requiresApiKey(),
            ], ProviderDriver::cases()),
            'folders' => Folder::query()->orderBy('name')->get()->map(fn (Folder $folder): array => [
                ...$folder->only(['id', 'name', 'path', 'can_write', 'local_only']),
                'exists' => is_dir($folder->path),
            ]),
            'pcAccess' => Setting::pcAccess(),
            'commandAccess' => Setting::commandAccess(),
        ]);
    }

    public function store(ProviderRequest $request): RedirectResponse
    {
        Provider::query()->create($request->details());

        return back()->with('notice', 'Provider ditambahkan. Ambil daftar modelnya supaya bisa dipakai.');
    }

    public function update(ProviderRequest $request, Provider $provider): RedirectResponse
    {
        $provider->update($request->details());

        return back()->with('notice', 'Perubahan disimpan.');
    }

    public function destroy(Provider $provider): RedirectResponse
    {
        $provider->delete();

        return back()->with('notice', 'Provider dihapus.');
    }

    public function test(Provider $provider): RedirectResponse
    {
        return $this->contact($provider, fn (): string => "Terhubung ke {$provider->name}. ".count($this->catalog->fetch($provider)).' model ditemukan.');
    }

    public function fetchModels(Provider $provider): RedirectResponse
    {
        return $this->contact($provider, function () use ($provider): string {
            ['added' => $added, 'marked' => $marked] = $this->catalog->sync($provider);

            return "{$added} model baru ditambahkan.".($marked > 0 ? " {$marked} model lama ditandai bisa membaca gambar." : '');
        });
    }

    /**
     * @param  Closure(): string  $action
     */
    private function contact(Provider $provider, Closure $action): RedirectResponse
    {
        try {
            return back()->with('notice', $action());
        } catch (Throwable $exception) {
            $this->errors->log($exception, $provider);

            return back()->with('problem', $this->errors->translate($exception, $provider)->message);
        }
    }
}
