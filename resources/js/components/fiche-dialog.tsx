import type { FormEvent, ReactNode } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export const champ =
    'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:bg-slate-100 disabled:text-slate-500 dark:border-slate-700 dark:bg-slate-950';

export function Champ({
    label,
    erreur,
    aide,
    children,
}: {
    label: string;
    erreur?: string;
    aide?: string;
    children: ReactNode;
}) {
    return (
        <label className="block text-sm font-medium">
            {label}
            {children}
            {aide && (
                <span className="mt-1 block text-xs font-normal text-slate-500">
                    {aide}
                </span>
            )}
            {erreur && (
                <span role="alert" className="mt-1 block text-red-600">
                    {erreur}
                </span>
            )}
        </label>
    );
}

export function CaseActif({
    actif,
    changer,
    erreur,
    aide,
}: {
    actif: boolean;
    changer: (actif: boolean) => void;
    erreur?: string;
    aide: string;
}) {
    return (
        <div className="text-sm">
            <label className="flex items-center gap-2 font-medium">
                <input
                    type="checkbox"
                    checked={actif}
                    onChange={(event) => changer(event.target.checked)}
                />
                Actif
            </label>
            <p className="mt-1 text-xs text-slate-500">{aide}</p>
            {erreur && (
                <p role="alert" className="mt-1 text-red-600">
                    {erreur}
                </p>
            )}
        </div>
    );
}

export function EtatActif({ actif }: { actif: boolean }) {
    return (
        <span
            className={`rounded-md px-2 py-1 text-xs font-semibold ${actif ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'}`}
        >
            {actif ? 'Actif' : 'Inactif'}
        </span>
    );
}

/** Formulaire court en fenêtre, commun aux écrans d'organisation. */
export function FicheDialog({
    titre,
    description,
    ouvert,
    enCours,
    fermer,
    enregistrer,
    children,
}: {
    titre: string;
    description: string;
    ouvert: boolean;
    enCours: boolean;
    fermer: () => void;
    enregistrer: () => void;
    children: ReactNode;
}) {
    return (
        <Dialog open={ouvert} onOpenChange={(open) => !open && fermer()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{titre}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <form
                    className="space-y-4"
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        enregistrer();
                    }}
                >
                    {children}
                    <div className="flex justify-end gap-3">
                        <button
                            type="button"
                            onClick={fermer}
                            className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            disabled={enCours}
                            className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
                        >
                            Enregistrer
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
