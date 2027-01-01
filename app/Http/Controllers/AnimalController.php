<?php

namespace App\Http\Controllers;

use App\Models\Animal;
use App\Models\AnimalEvenement;
use App\Models\AnimalPlan;
use App\Models\Loge;
use App\Models\Site;
use App\Services\AnimalCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class AnimalController extends Controller
{
    private const ESPECES = AnimalPlan::ESPECES;

    private const STADES = [
        'Porcelet pré-sevrage', 'Porcelet sevré', 'Porcelets en croissance', 'Porcs en finition',
        'Truie en début de gestation', 'Truie en fin de gestation', 'Truie allaitante',
        'Verrat', 'Truie tarie (hors production)',
    ];

    public function index(): Response
    {
        return Inertia::render('animaux/index', [
            'animaux' => Animal::query()->with(['loge:id,numero', 'mere:id,code', 'plan:id,nom,calendrier_jours,calendrier_valide_le'])->orderBy('code')->get(),
            'especes' => self::ESPECES,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('animaux/form', $this->formProps('create'));
    }

    public function store(Request $request): RedirectResponse
    {
        $animal = Animal::query()->create(array_merge($this->validated($request), [
            'cree_par_id' => $request->user()?->id,
            'statut' => 'present',
        ]));
        $this->event($request, $animal, [
            'type' => $animal->origine === 'Né sur le site' ? 'naissance' : 'entree',
            'date' => $animal->naissance ? Carbon::parse($animal->naissance)->toDateString() : today()->toDateString(),
            'titre' => $animal->origine === 'Né sur le site' ? 'Naissance' : 'Entrée au registre — '.($animal->origine ?? 'origine non précisée'),
        ]);

        app(AnimalCalendarService::class)->genererPourDate($animal, now('Africa/Kinshasa'));

        if ($request->boolean('_create_another')) {
            return redirect()->route('animaux.create')->with('success', 'Animal créé. Vous pouvez en ajouter un autre.');
        }

        return redirect()->route('animaux.show', $animal)->with('success', 'Animal créé.');
    }

    public function show(Animal $animal): Response
    {
        $animal->load(['loge', 'mere', 'site', 'cycles', 'plan']);
        $events = $animal->evenements()->orderByDesc('date')->orderByDesc('id')->get();

        return Inertia::render('animaux/show', [
            'animal' => $animal,
            'evenements' => $events,
            'types' => AnimalEvenement::TYPES,
            'planDay' => $animal->plan_debut ? (int) Carbon::parse($animal->plan_debut->toDateString(), 'Africa/Kinshasa')->diffInDays(now('Africa/Kinshasa')->startOfDay(), false) + 1 : null,
            'tasks' => $animal->taches()->where('animal_plan_cycle', $animal->animal_plan_cycle)->orderByDesc('date_due')->orderByDesc('id')->limit(80)->get(['id', 'reference', 'titre', 'date_due', 'statut']),
            'age' => $animal->naissance ? (int) Carbon::parse($animal->naissance)->diffInDays(today()) : null,
            'dar' => $events->first(fn (AnimalEvenement $event): bool => filled($event->dar_jusquau) && Carbon::parse($event->dar_jusquau)->gte(today())),
        ]);
    }

    public function edit(Animal $animal): Response
    {
        return Inertia::render('animaux/form', $this->formProps('edit', $animal));
    }

    public function update(Request $request, Animal $animal): RedirectResponse
    {
        DB::transaction(function () use ($animal, $request): void {
            $current = Animal::query()->lockForUpdate()->findOrFail($animal->id);
            $data = $this->validated($request, $current);
            if (array_key_exists('animal_plan_id', $data)) {
                $newPlan = $data['animal_plan_id'] ? (int) $data['animal_plan_id'] : null;
                $newStart = filled($data['plan_debut'] ?? null) ? Carbon::parse($data['plan_debut'])->toDateString() : null;
                if ($newPlan !== $current->animal_plan_id || $newStart !== $current->plan_debut?->toDateString()) {
                    $data['animal_plan_cycle'] = $current->animal_plan_cycle + 1;
                }
            }
            $current->update($data);
        });
        app(AnimalCalendarService::class)->genererPourDate($animal->fresh(), now('Africa/Kinshasa'));

        return redirect()->route('animaux.show', $animal)->with('success', 'Fiche animale modifiée.');
    }

    public function weigh(Request $request, Animal $animal): RedirectResponse
    {
        $data = $request->validate(['poids' => ['required', 'numeric', 'min:0'], 'date' => ['required', 'date']]);
        $animal->update(['poids' => $data['poids'], 'poids_le' => $data['date']]);
        $this->event($request, $animal, [
            'type' => 'pesee', 'date' => $data['date'], 'titre' => "Pesée — {$data['poids']} kg",
            'valeur' => $data['poids'], 'unite' => 'kg',
        ]);

        return back()->with('success', 'Pesée enregistrée.');
    }

    public function treat(Request $request, Animal $animal): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['traitement', 'vaccination', 'vermifugation', 'supplementation'])],
            'produit' => ['required', 'string', 'max:255'], 'lot_produit' => ['required', 'string', 'max:48'],
            'dose' => ['required', 'string', 'max:48'], 'voie' => ['required', Rule::in(['IM', 'SC', 'IV', 'Oral', 'Topique'])],
            'duree_jours' => ['nullable', 'integer', 'min:1'], 'dar_jours' => ['nullable', 'integer', 'min:0'],
            'prescripteur' => ['nullable', 'string', 'max:255'], 'date' => ['required', 'date'],
            'detail' => ['nullable', 'string', 'max:5000'],
        ]);
        $date = Carbon::parse($data['date']);
        $this->event($request, $animal, array_merge($data, [
            'titre' => (AnimalEvenement::TYPES[$data['type']] ?? 'Soin').' — '.$data['produit'],
            'fin_traitement' => filled($data['duree_jours'] ?? null) ? $date->copy()->addDays((int) $data['duree_jours'] - 1) : null,
            'dar_jusquau' => filled($data['dar_jours'] ?? null) ? $date->copy()->addDays((int) $data['dar_jours']) : null,
        ]));

        return back()->with('success', 'Soin consigné au carnet.');
    }

    public function observe(Request $request, Animal $animal): RedirectResponse
    {
        $data = $request->validate(['texte' => ['required', 'string', 'max:5000']]);
        $this->event($request, $animal, [
            'type' => 'observation', 'date' => today()->toDateString(), 'titre' => 'Observation', 'detail' => $data['texte'],
        ]);

        return back()->with('success', 'Observation ajoutée.');
    }

    public function exit(Request $request, Animal $animal): RedirectResponse
    {
        $data = $request->validate([
            'motif' => ['required', Rule::in(['VENTE', 'ABATTAGE', 'RÉFORME', 'TRANSFERT', 'MORTALITÉ'])],
            'valeur' => ['nullable', 'numeric', 'min:0'], 'note' => ['nullable', 'string', 'max:5000'],
        ]);
        DB::transaction(function () use ($request, $animal, $data): void {
            $current = Animal::query()->lockForUpdate()->findOrFail($animal->id);
            try {
                in_array($data['motif'], ['VENTE', 'ABATTAGE'], true) ? $current->verifierVendable() : $current->verifierPresent();
            } catch (RuntimeException $exception) {
                throw ValidationException::withMessages(['motif' => $exception->getMessage()]);
            }
            $current->update([
                'statut' => $data['motif'] === 'MORTALITÉ' ? 'mort' : 'sorti', 'sortie_le' => today(),
                'sortie_motif' => $data['motif'], 'sortie_valeur' => $data['valeur'] ?? null, 'sortie_note' => $data['note'] ?? null,
            ]);
            $this->event($request, $current, [
                'type' => $data['motif'] === 'MORTALITÉ' ? 'mort' : 'sortie', 'date' => today()->toDateString(),
                'titre' => 'Sortie — '.$data['motif'], 'detail' => $data['note'] ?? null,
                'valeur' => $data['valeur'] ?? null, 'unite' => filled($data['valeur'] ?? null) ? 'USD' : null,
            ]);
        });

        return back()->with('success', 'Sortie consignée — la fiche reste au registre.');
    }

    /** @return array<string, mixed> */
    private function formProps(string $mode, ?Animal $animal = null): array
    {
        return [
            'mode' => $mode, 'animal' => $animal, 'especes' => self::ESPECES,
            'cohortes' => Animal::COHORTES,
            'meres' => Animal::query()->where('sexe', 'femelle')->orderBy('code')->get(['id', 'code']),
            'loges' => Loge::query()->where('actif', true)->orderBy('atelier')->orderBy('numero')->get(['id', 'atelier', 'numero']),
            'sites' => Site::query()->where('actif', true)->orderBy('nom')->get(['id', 'nom']),
            'stades' => self::STADES,
            'plans' => AnimalPlan::query()->where('actif', true)->when($animal?->animal_plan_id, fn ($query) => $query->orWhere('id', $animal->animal_plan_id))->orderBy('espece')->orderBy('nom')->get(['id', 'nom', 'espece', 'debut_reference', 'calendrier_jours', 'calendrier_valide_le', 'actif']),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Animal $animal = null): array
    {
        $data = $request->validate([
            'animal_plan_id' => ['nullable', 'integer', 'exists:animal_plans,id'],
            'plan_debut' => ['nullable', 'date', 'required_with:animal_plan_id'],
            'code' => ['required', 'string', 'max:32', Rule::unique('animaux', 'code')->ignore($animal)],
            'espece' => ['required', Rule::in(array_keys(self::ESPECES))], 'categorie' => ['required', 'string', 'max:48'],
            'sexe' => ['nullable', Rule::in(['femelle', 'male', 'mixte'])], 'effectif' => ['required', 'integer', 'min:1'],
            'ligne' => ['nullable', Rule::in(['Pure', 'Terminale'])], 'cohorte' => ['nullable', Rule::in(array_keys(Animal::COHORTES))],
            'encoche' => ['nullable', 'string', 'max:32'], 'naissance' => ['nullable', 'date'],
            'origine' => ['nullable', Rule::in(['Né sur le site', 'Acheté', 'Transfert', 'Don'])],
            'mere_id' => ['nullable', 'exists:animaux,id'], 'pere' => ['nullable', 'string', 'max:32'],
            'atelier' => ['nullable', 'string', 'max:255'], 'loge_id' => ['nullable', 'exists:loges,id'],
            'site_id' => ['nullable', 'exists:sites,id'], 'stade_alimentaire' => ['nullable', 'string', 'max:48'],
        ]);
        $planId = array_key_exists('animal_plan_id', $data) ? $data['animal_plan_id'] : $animal?->animal_plan_id;
        if ($planId) {
            $plan = AnimalPlan::query()->findOrFail((int) $planId);
            if ($plan->espece !== $data['espece'] || (! $plan->actif && $plan->id !== $animal?->animal_plan_id)) {
                throw ValidationException::withMessages(['animal_plan_id' => 'Choisissez un plan actif correspondant à l’espèce de cet animal ou lot.']);
            }
            $start = $data['plan_debut'] ?? $animal?->plan_debut;
            if (! $start) {
                throw ValidationException::withMessages(['plan_debut' => 'Précisez la date de J1 du plan choisi.']);
            }
            if (array_key_exists('plan_debut', $data) && ! array_key_exists('animal_plan_id', $data)) {
                $data['animal_plan_id'] = $planId;
            }
        } elseif (array_key_exists('animal_plan_id', $data)) {
            $data['plan_debut'] = null;
        }
        if ($data['espece'] === 'porc') {
            $data['verrat_interdit'] = Animal::COHORTES[$data['cohorte'] ?? ''] ?? null;
        } else {
            $data['ligne'] = $data['cohorte'] = $data['verrat_interdit'] = null;
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function event(Request $request, Animal $animal, array $data): void
    {
        $animal->evenements()->create(array_merge($data, [
            'user_id' => $request->user()?->id,
            'user_nom' => $request->user()->name,
            'created_at' => now(),
        ]));
    }
}
