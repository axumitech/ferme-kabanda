<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SeuilAutorisation extends Model
{
    use Auditable;

    public const TYPES = ['depense' => 'Dépenses et achats', 'sortie_stock' => 'Sorties de stock'];

    protected $table = 'seuils_autorisation';

    protected $guarded = [];

    protected $casts = ['montant_max' => 'decimal:2', 'valide_par_direction' => 'boolean'];
}
