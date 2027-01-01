<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @phpstan-import-type CalendarLine from \App\Services\CultureCalendarService
 *
 * @property int $id
 * @property string $code
 * @property string $nom
 * @property string $espece
 * @property string $categorie
 * @property string $debut_reference
 * @property bool $actif
 * @property list<CalendarLine>|null $calendrier
 * @property int|null $calendrier_jours
 * @property int $calendrier_version
 * @property CarbonInterface|null $calendrier_valide_le
 */
class AnimalPlan extends Model
{
    public const ESPECES = ['porc' => 'Porc', 'bovin' => 'Bovin', 'volaille' => 'Volaille', 'poisson' => 'Poisson'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'calendrier' => 'array', 'calendrier_sources' => 'array', 'calendrier_jours' => 'integer', 'calendrier_version' => 'integer', 'calendrier_valide_le' => 'datetime'];
    }

    /** @return HasMany<Animal, $this> */
    public function animaux(): HasMany
    {
        return $this->hasMany(Animal::class);
    }
}
