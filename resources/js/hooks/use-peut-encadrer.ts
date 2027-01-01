import { usePage } from '@inertiajs/react';

/**
 * Masque les actions d'écriture réservées aux niveaux 1 à 3 et aux admins.
 * Le serveur reste seul juge : ce n'est qu'un confort d'affichage.
 */
export function usePeutEncadrer(): boolean {
    return usePage().props.auth.peutEncadrer;
}
