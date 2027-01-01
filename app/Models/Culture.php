<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @phpstan-import-type CalendarLine from \App\Services\CultureCalendarService
 *
 * @property string $code
 * @property string $nom
 * @property bool $actif
 * @property list<CalendarLine>|null $calendrier
 * @property int|null $calendrier_jours
 * @property int $calendrier_version
 * @property CarbonInterface|null $calendrier_valide_le
 * @property int $id
 * @property string|null $famille
 * @property int|null $delai_rotation
 * @property string $unite_travail
 */
class Culture extends Model
{
    protected $guarded = [];

    protected $casts = ['actif' => 'boolean', 'calendrier' => 'array', 'calendrier_sources' => 'array', 'calendrier_jours' => 'integer', 'calendrier_version' => 'integer', 'calendrier_valide_le' => 'datetime'];

    /** @return HasMany<Plantation, $this> */
    public function plantations(): HasMany
    {
        return $this->hasMany(Plantation::class);
    }
}
