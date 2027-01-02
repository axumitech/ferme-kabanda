import { usePage } from '@inertiajs/react';

/**
 * Masque ce que la personne ne peut pas faire. Le serveur (middleware
 * `droit`) reste seul juge : ce n'est qu'un confort d'affichage.
 */
export function useDroits() {
    const { droits, siteLimite } = usePage().props.auth;

    return (droit: string, siteId?: number | null): boolean =>
        droits.includes(droit) &&
        (!siteLimite || !siteId || siteId === siteLimite);
}
