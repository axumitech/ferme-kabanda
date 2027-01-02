<?php

namespace App\Services;

use App\Models\SeuilAutorisation;
use App\Models\User;
use RuntimeException;

class DoAService
{
    /** Sans montant connu, rien ne prouve que la demande tient dans un plafond : la Direction tranche. */
    public function niveauRequisPour(float $valeur, string $typeRequisition): int
    {
        return $valeur > 0
            ? $this->niveauRequis($valeur, $typeRequisition === 'STK' ? 'sortie_stock' : 'depense')
            : 1;
    }

    public function autoriseRequisition(User $user, float $valeur, string $typeRequisition): bool
    {
        return (int) ($user->niveau_hierarchie ?? 4) <= $this->niveauRequisPour($valeur, $typeRequisition);
    }

    public function verifierRequisition(User $user, float $valeur, string $typeRequisition): void
    {
        if (! $this->autoriseRequisition($user, $valeur, $typeRequisition)) {
            $requis = $this->niveauRequisPour($valeur, $typeRequisition);
            throw new RuntimeException("HORS DÉLÉGATION — cette opération exige le niveau {$requis}.");
        }
    }

    public function niveauRequis(float $montant, string $type = 'depense'): int
    {
        foreach (SeuilAutorisation::query()->where('type_operation', $type)->orderByDesc('niveau')->get() as $seuil) {
            if ($seuil->montant_max === null || $montant <= (float) $seuil->montant_max) {
                return (int) $seuil->niveau;
            }
        }

        return 1;
    }
}
