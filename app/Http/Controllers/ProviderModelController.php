<?php

namespace App\Http\Controllers;

use App\Ai\ModelCatalog;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProviderModelController extends Controller
{
    public function store(Request $request, Provider $provider, ModelCatalog $catalog): RedirectResponse
    {
        $details = $request->validate(
            ['model' => ['required', 'string', 'max:255']],
            ['model.required' => 'Isi ID model.'],
        );

        $catalog->add($provider, trim($details['model']));

        return back();
    }

    public function update(Request $request, ProviderModel $model): RedirectResponse
    {
        $details = $request->validate([
            'label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'supports_images' => ['sometimes', 'boolean'],
            'supports_tools' => ['sometimes', 'boolean'],
            'is_enabled' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'accepted'],
        ]);

        $model->update($details);

        if ($request->boolean('is_default')) {
            $model->makeDefault();
        }

        return back();
    }

    public function destroy(ProviderModel $model): RedirectResponse
    {
        $model->delete();

        return back();
    }
}
