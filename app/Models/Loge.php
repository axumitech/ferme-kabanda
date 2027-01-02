<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loge extends Model
{
    public const TYPES = [
        'gestation' => 'Gestation', 'maternite' => 'Maternité', 'post_sevrage' => 'Post-sevrage',
        'engraissement' => 'Engraissement', 'verrat' => 'Verrat', 'quarantaine' => 'Quarantaine',
        'etable' => 'Étable', 'poulailler' => 'Poulailler', 'bassin' => 'Bassin', 'autre' => 'Autre',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return HasMany<Animal, $this> */
    public function animaux(): HasMany
    {
        return $this->hasMany(Animal::class);
    }
}
