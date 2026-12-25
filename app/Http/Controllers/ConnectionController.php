<?php

namespace App\Http\Controllers;

use App\Ai\ErrorTranslator;
use App\Ai\ModelCatalog;
use App\Ai\ModelProbe;
use App\Ai\ProviderDriver;
use App\Http\Requests\ConnectionRequest;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class ConnectionController extends Controller
{
    public function __construct(
        private readonly ModelCatalog $catalog,
        private readonly ModelProbe $probe,
        private readonly ErrorTranslator $errors,
    ) {}

    /**
     * Sambungkan penyedia. Key atau login-nya diperiksa dulu, jadi yang ditolak tidak pernah tersimpan.
     */
    public function store(ConnectionRequest $request): JsonResponse
    {
        $driver = $request->enum('driver', ProviderDriver::class);
        $provider = new Provider([
            'name' => $driver->shortName(),
            'driver' => $driver,
            'api_key' => $request->validated('api_key'), // kosong untuk langganan
            'is_active' => true,
            'is_local' => false,
        ]);

        try {
            $available = $this->catalog->fetch($provider);
        } catch (Throwable $exception) {
            return $this->failed($exception, $provider);
        }

        if ($available === []) {
            return response()->json([
                'message' => ($driver->usesAccount() ? 'Login' : 'Key')."-nya diterima, tetapi {$provider->name} tidak memberikan model obrolan untuk akun ini.",
                'help_url' => $provider->billingUrl(),
            ], 422);
        }

        DB::transaction(function () use ($provider, $available): void {
            $provider->save();
            $this->catalog->store($provider, $available);
        });

        return response()->json([
            // Urutan dari penyedia dipertahankan, karena biasanya model terbaru ada di atas.
            'models' => $provider->models()->where('is_enabled', true)->reorder('id')->get()
                ->map(fn (ProviderModel $model): array => $model->only(['id', 'model'])),
        ], 201);
    }

    public function try(Request $request, ProviderModel $model): JsonResponse
    {
        try {
            $this->probe->try($model);
        } catch (Throwable $exception) {
            return $this->failed($exception, $model->provider, $model->model);
        }

        if ($request->boolean('make_default')) {
            $model->makeDefault();
        }

        return response()->json(['name' => $model->displayName()]);
    }

    private function failed(Throwable $exception, Provider $provider, ?string $model = null): JsonResponse
    {
        $this->errors->log($exception, $provider, $model);

        $error = $this->errors->translate($exception, $provider, $model);

        return response()->json(['message' => $error->message, 'help_url' => $error->helpUrl], 422);
    }
}
