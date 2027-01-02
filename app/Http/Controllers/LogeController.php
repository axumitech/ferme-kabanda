<?php

namespace App\Http\Controllers;

use App\Models\Loge;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LogeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('loges/index', [
            'loges' => Loge::query()->with('site:id,code,nom')
                ->withSum(['animaux as occupation' => fn ($query) => $query->where('statut', 'present')], 'effectif')
                ->orderBy('atelier')->orderBy('numero')->get(),
            'types' => Loge::TYPES,
            'sites' => Site::query()->where('actif', true)->orderBy('code')->get(['id', 'code', 'nom']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Loge::query()->create($this->validated($request));

        return back()->with('success', 'Loge créée — elle est disponible dans les fiches animales.');
    }

    public function update(Request $request, Loge $loge): RedirectResponse
    {
        $data = $this->validated($request, $loge);
        if (! $data['actif'] && $loge->animaux()->where('statut', 'present')->exists()) {
            throw ValidationException::withMessages(['actif' => 'Des animaux occupent encore cette loge. Déplacez-les avant de la désactiver.']);
        }
        $loge->update($data);

        return back()->with('success', 'Loge modifiée.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Loge $loge = null): array
    {
        return $request->validate([
            'atelier' => ['required', 'string', 'max:255'],
            'numero' => ['required', 'string', 'max:16', Rule::unique('loges', 'numero')->where('atelier', $request->input('atelier'))->ignore($loge)],
            'type' => ['required', Rule::in(array_keys(Loge::TYPES))],
            'capacite' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'site_id' => ['nullable', 'integer', Rule::exists('sites', 'id')],
            'actif' => ['required', 'boolean'],
        ], ['numero.unique' => 'Ce numéro existe déjà dans cet atelier.']);
    }
}
