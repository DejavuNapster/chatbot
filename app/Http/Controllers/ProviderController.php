<?php

namespace App\Http\Controllers;

use App\Ai\ErrorTranslator;
use App\Ai\ModelCatalog;
use App\Ai\ModelProbe;
use App\Ai\ProviderDriver;
use App\Http\Requests\ProviderRequest;
use App\Models\Provider;
use App\Models\ProviderModel;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ProviderController extends Controller
{
    public function __construct(
        private readonly ModelCatalog $catalog,
        private readonly ModelProbe $probe,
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
                'uses_account' => $driver->usesAccount(),
            ], ProviderDriver::cases()),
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
        return $this->contact($provider, function () use ($provider): RedirectResponse {
            $found = "Terhubung ke {$provider->name}. ".count($this->catalog->fetch($provider)).' model ditemukan';

            if ($provider->is_local) {
                return back()->with('notice', "{$found}.");
            }

            $model = $this->probe->candidate($provider);

            if ($model === null) {
                return back()->with('notice', "{$found}. Kreditnya belum diperiksa karena belum ada model yang aktif di sini. Ambil daftar modelnya dulu.");
            }

            return $this->contact($provider, function () use ($model, $found): RedirectResponse {
                $this->probe->try($model);

                return back()->with('notice', "{$found}, dan {$model->displayName()} menjawab.");
            }, $model);
        });
    }

    public function fetchModels(Provider $provider): RedirectResponse
    {
        return $this->contact($provider, function () use ($provider): RedirectResponse {
            ['added' => $added, 'marked' => $marked] = $this->catalog->sync($provider);

            return back()->with('notice', "{$added} model baru ditambahkan.".($marked > 0 ? " {$marked} model lama ditandai bisa membaca gambar." : ''));
        });
    }

    /** Lengkapi keterangan model yang sudah tersimpan. Dijalankan halaman obrolan di belakang layar, jadi kegagalannya hanya dicatat. */
    public function describe(Provider $provider): HttpResponse
    {
        try {
            $this->catalog->describe($provider);
        } catch (Throwable $exception) {
            $this->errors->log($exception, $provider);
        }

        return response()->noContent();
    }

    /**
     * @param  Closure(): RedirectResponse  $action
     * @param  ?ProviderModel  $model  model yang sedang dihubungi, supaya pesannya bisa menyebut namanya
     */
    private function contact(Provider $provider, Closure $action, ?ProviderModel $model = null): RedirectResponse
    {
        try {
            return $action();
        } catch (Throwable $exception) {
            $this->errors->log($exception, $provider, $model?->model);

            $error = $this->errors->translate($exception, $provider, $model?->model);

            return back()->with(['problem' => $error->message, 'problem_url' => $error->helpUrl]);
        }
    }
}
