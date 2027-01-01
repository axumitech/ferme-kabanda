import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

type Plan = {
    id: number;
    code: string;
    nom: string;
    espece: string;
    categorie: string;
    debut_reference: string;
    actif: boolean;
    calendrier_jours: number | null;
    calendrier_valide_le: string | null;
    animaux_count: number;
};

export default function AnimalPlans({
    plans,
    especes,
    canEdit,
}: {
    plans: Plan[];
    especes: Record<string, string>;
    canEdit: boolean;
}) {
    const [query, setQuery] = useState('');
    const [species, setSpecies] = useState('');
    const rows = plans.filter(
        (plan) =>
            (!species || plan.espece === species) &&
            `${plan.nom} ${plan.code} ${plan.categorie}`
                .toLocaleLowerCase('fr')
                .includes(query.toLocaleLowerCase('fr')),
    );
    return (
        <>
            <Head title="Référentiel des plans animaux" />
            <main className="min-h-screen space-y-6 bg-slate-50 p-4 text-slate-900 sm:p-6 lg:p-8 dark:bg-slate-950 dark:text-slate-100">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold">
                            Référentiel des plans animaux
                        </h1>
                        <p className="mt-2 text-sm text-slate-500">
                            Plans de J1 à la fin du cycle, pour les individus et
                            les lots. Choisissez le plan et la date de J1 sur
                            leur fiche.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-3">
                        <Link
                            href="/animaux"
                            className="rounded-lg border px-4 py-3 text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800"
                        >
                            Ouvrir le registre animal
                        </Link>
                        {canEdit && (
                            <Link
                                href="/referentiel-animaux/create"
                                className="rounded-lg bg-emerald-700 px-4 py-3 text-sm font-semibold text-white hover:bg-emerald-800"
                            >
                                Nouveau plan
                            </Link>
                        )}
                    </div>
                </header>
                <p className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    Les plans de départ sont à adapter et valider par l’admin
                    avec le responsable technique ou vétérinaire. La fin d’un
                    plan ne signifie pas la fin de vie de l’animal : rattachez
                    le cycle suivant si nécessaire.
                </p>
                <section className="overflow-hidden rounded-xl border bg-white dark:bg-slate-900">
                    <div className="flex flex-wrap gap-3 border-b p-4">
                        <input
                            aria-label="Rechercher un plan animal"
                            placeholder="Rechercher un plan ou une catégorie…"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            className="min-w-48 flex-1 rounded-lg border bg-transparent px-3 py-2 text-sm"
                        />
                        <select
                            aria-label="Filtrer par espèce"
                            value={species}
                            onChange={(event) => setSpecies(event.target.value)}
                            className="rounded-lg border bg-white px-3 py-2 text-sm dark:bg-slate-900"
                        >
                            <option value="">Toutes les espèces</option>
                            {Object.entries(especes).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[900px] text-left text-sm">
                            <thead className="bg-slate-100 text-slate-600 dark:bg-slate-950 dark:text-slate-300">
                                <tr>
                                    {[
                                        'Plan',
                                        'Espèce / catégorie',
                                        'Définition de J1',
                                        'Cycle',
                                        'Statut',
                                        'Animaux / lots',
                                    ].map((label) => (
                                        <th key={label} className="px-5 py-4">
                                            {label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {rows.map((plan) => (
                                    <tr
                                        key={plan.id}
                                        className="hover:bg-slate-50 dark:hover:bg-slate-800"
                                    >
                                        <td className="px-5 py-4">
                                            <Link
                                                href={`/referentiel-animaux/${plan.id}/planning`}
                                                className="font-semibold text-emerald-700 hover:underline dark:text-emerald-400"
                                            >
                                                {plan.nom}
                                                <span className="mt-1 block text-xs font-normal text-slate-500">
                                                    {plan.code} · Consulter le
                                                    planning →
                                                </span>
                                            </Link>
                                        </td>
                                        <td className="px-5 py-4">
                                            {especes[plan.espece]}
                                            <span className="mt-1 block text-xs text-slate-500">
                                                {plan.categorie}
                                            </span>
                                        </td>
                                        <td className="px-5 py-4">
                                            {plan.debut_reference}
                                        </td>
                                        <td className="px-5 py-4">
                                            {plan.calendrier_jours
                                                ? `J1 → J${plan.calendrier_jours}`
                                                : 'À compléter'}
                                        </td>
                                        <td className="px-5 py-4">
                                            <span
                                                className={`rounded-full px-3 py-1 text-xs font-semibold ${plan.actif && plan.calendrier_valide_le ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}
                                            >
                                                {!plan.actif
                                                    ? 'Désactivé'
                                                    : plan.calendrier_valide_le
                                                      ? 'Validé'
                                                      : 'Brouillon à valider'}
                                            </span>
                                        </td>
                                        <td className="px-5 py-4">
                                            {plan.animaux_count}
                                        </td>
                                    </tr>
                                ))}
                                {rows.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="p-10 text-center text-slate-500"
                                        >
                                            Aucun plan à afficher.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </>
    );
}
