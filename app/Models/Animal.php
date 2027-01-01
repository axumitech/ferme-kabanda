<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * @property int $id
 * @property string $code
 * @property string $espece
 * @property string $statut
 * @property int $effectif
 * @property string|null $atelier
 * @property int|null $site_id
 * @property int|null $animal_plan_id
 * @property int $animal_plan_cycle
 * @property CarbonInterface|null $plan_debut
 */
class Animal extends Model
{
    protected $table = 'animaux';

    protected $guarded = [];

    public const COHORTES = ['Blanche' => 'V01', 'Orange' => 'V02', 'À définir' => 'V03'];

    protected function casts(): array
    {
        return [
            'plan_debut' => 'date', 'animal_plan_id' => 'integer', 'animal_plan_cycle' => 'integer',
            'naissance' => 'date', 'poids_le' => 'date', 'sortie_le' => 'date',
            'poids' => 'decimal:3', 'sortie_valeur' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<AnimalPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(AnimalPlan::class, 'animal_plan_id');
    }

    /** @return HasMany<Tache, $this> */
    public function taches(): HasMany
    {
        return $this->hasMany(Tache::class);
    }

    /** @return HasMany<AnimalEvenement, $this> */
    public function evenements(): HasMany
    {
        return $this->hasMany(AnimalEvenement::class)->orderBy('date')->orderBy('id');
    }

    /**
     * Règle commune à toutes les sorties vers la consommation : l'animal est au
     * registre et aucun délai d'attente vétérinaire ne court.
     */
    public function verifierVendable(): void
    {
        $this->verifierPresent();

        $fin = $this->evenements()->reorder()->whereDate('dar_jusquau', '>=', today())->max('dar_jusquau');
        if ($fin) {
            throw new RuntimeException("DÉLAI D'ATTENTE EN COURS — vente et abattage interdits jusqu'au ".Carbon::parse($fin)->format('d/m/Y').' inclus.');
        }
    }

    public function verifierPresent(): void
    {
        if ($this->statut !== 'present') {
            throw new RuntimeException("{$this->code} n'est plus présent au registre.");
        }
    }

    /** @return HasMany<CycleReproduction, $this> */
    public function cycles(): HasMany
    {
        return $this->hasMany(CycleReproduction::class)->orderBy('numero');
    }

    /** @return BelongsTo<Loge, $this> */
    public function loge(): BelongsTo
    {
        return $this->belongsTo(Loge::class);
    }

    /** @return BelongsTo<self, $this> */
    public function mere(): BelongsTo
    {
        return $this->belongsTo(self::class, 'mere_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
