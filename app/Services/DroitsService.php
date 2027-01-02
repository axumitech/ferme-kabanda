<?php

namespace App\Services;

use App\Models\User;

/**
 * Porte unique des droits d'action. La matrice vit dans config/fkn.php
 * (« droits ») : un droit se donne par niveau et par département, puis se
 * limite au site d'affectation. La lecture, elle, relève de VisibiliteService.
 */
class DroitsService
{
    public function peut(User $user, string $droit, ?int $siteId = null): bool
    {
        if ($user->is_admin) {
            return true;
        }

        $regle = config('fkn.droits', [])[$droit] ?? null;
        if (! is_array($regle) || $this->niveau($user) > (int) $regle['niveau']) {
            return false;
        }

        if (! $this->estTransversal($user)
            && $regle['departements'] !== '*'
            && ! in_array($this->codeDepartement($user), $regle['departements'], true)) {
            return false;
        }

        $limite = $this->siteLimite($user);

        return $limite === null || $siteId === null || $siteId === $limite;
    }

    /** @return list<string> */
    public function liste(User $user): array
    {
        return array_values(array_filter(
            array_map(strval(...), array_keys(config('fkn.droits', []))),
            fn (string $droit): bool => $this->peut($user, $droit),
        ));
    }

    /** Site auquel la personne est cantonnée, ou null si elle agit partout. */
    public function siteLimite(User $user): ?int
    {
        if ($user->is_admin || $user->site_id === null || $this->estTransversal($user)) {
            return null;
        }

        return $user->site?->type === 'bureau' ? null : $user->site_id;
    }

    /** Direction et responsables de niveau 1 ou 2 : tous départements, tous sites. */
    private function estTransversal(User $user): bool
    {
        return $this->niveau($user) <= 2;
    }

    private function niveau(User $user): int
    {
        $niveau = (int) ($user->niveau_hierarchie ?? 4);

        return $niveau >= 1 && $niveau <= 4 ? $niveau : 4;
    }

    private function codeDepartement(User $user): ?string
    {
        return $user->departement_id === null ? null : $user->departement?->code;
    }
}
