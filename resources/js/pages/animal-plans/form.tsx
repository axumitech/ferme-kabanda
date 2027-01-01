import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Plan = {
    id: number;
    code: string;
    nom: string;
    espece: string;
    categorie: string;
    debut_reference: string;
    actif: boolean;
    calendrier_version: number;
};
const input =
    'mt-2 w-full rounded-lg border bg-white px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600 dark:bg-slate-900';

export default function AnimalPlanForm({
    plan,
    especes,
}: {
    plan: Plan | null;
    especes: Record<string, string>;
}) {
    const form = useForm({
        code: plan?.code ?? '',
        nom: plan?.nom ?? '',
        espece: plan?.espece ?? '',
        categorie: plan?.categorie ?? '',
        debut_reference: plan?.debut_reference ?? '',
        actif: plan?.actif ?? true,
        version: plan?.calendrier_version ?? 0,
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (plan) {
            form.put(`/referentiel-animaux/${plan.id}/informations`);
        } else {
            form.post('/referentiel-animaux');
        }
    };
    return (
        <>
            <Head
                title={plan ? 'Modifier le plan animal' : 'Nouveau plan animal'}
            />
            <main className="min-h-screen space-y-6 bg-slate-50 p-4 text-slate-900 sm:p-6 lg:p-8 dark:bg-slate-950 dark:text-slate-100">
                <Link
                    href="/referentiel-animaux"
                    className="text-sm font-semibold text-emerald-700 hover:underline"
                >
                    ← Référentiel des plans animaux
                </Link>
                <h1 className="text-3xl font-bold">
                    {plan
                        ? 'Modifier la fiche du plan animal'
                        : 'Nouveau plan animal'}
                </h1>
                <p className="text-sm text-slate-500">
                    Définissez l’espèce, la catégorie et l’événement qui
                    correspond à J1. Complétez ensuite le calendrier des
                    opérations.
                </p>
                {Object.keys(form.errors).length > 0 && (
                    <ul
                        role="alert"
                        className="list-inside list-disc rounded-lg bg-red-50 p-4 text-sm text-red-800"
                    >
                        {Object.values(form.errors).map((error) => (
                            <li key={error}>{error}</li>
                        ))}
                    </ul>
                )}
                <form
                    onSubmit={submit}
                    className="grid gap-5 rounded-xl border bg-white p-5 md:grid-cols-2 dark:bg-slate-900"
                >
                    <label className="text-sm font-medium">
                        Code
                        <input
                            required
                            maxLength={48}
                            value={form.data.code}
                            onChange={(event) =>
                                form.setData('code', event.target.value)
                            }
                            className={input}
                        />
                    </label>
                    <label className="text-sm font-medium">
                        Nom du plan
                        <input
                            required
                            maxLength={255}
                            value={form.data.nom}
                            onChange={(event) =>
                                form.setData('nom', event.target.value)
                            }
                            className={input}
                        />
                    </label>
                    <label className="text-sm font-medium">
                        Espèce
                        <select
                            required
                            value={form.data.espece}
                            onChange={(event) =>
                                form.setData('espece', event.target.value)
                            }
                            className={input}
                        >
                            <option value="">Choisir une espèce</option>
                            {Object.entries(especes).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm font-medium">
                        Catégorie ou objectif
                        <input
                            required
                            maxLength={80}
                            placeholder="Truie allaitante, veau, lot de chair…"
                            value={form.data.categorie}
                            onChange={(event) =>
                                form.setData('categorie', event.target.value)
                            }
                            className={input}
                        />
                    </label>
                    <label className="text-sm font-medium md:col-span-2">
                        J1 correspond à…
                        <input
                            required
                            maxLength={180}
                            placeholder="Naissance, saillie, mise bas, empoissonnement…"
                            value={form.data.debut_reference}
                            onChange={(event) =>
                                form.setData(
                                    'debut_reference',
                                    event.target.value,
                                )
                            }
                            className={input}
                        />
                    </label>
                    <label className="flex items-center gap-3 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.actif}
                            onChange={(event) =>
                                form.setData('actif', event.target.checked)
                            }
                            className="accent-emerald-700"
                        />{' '}
                        Plan actif et sélectionnable sur les fiches animales
                    </label>
                    <div className="flex flex-wrap items-center gap-3 md:col-span-2">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="rounded-lg bg-emerald-700 px-4 py-3 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-50"
                        >
                            {plan
                                ? 'Enregistrer la fiche'
                                : 'Créer et compléter le planning'}
                        </button>
                        {plan && (
                            <Link
                                href={`/referentiel-animaux/${plan.id}/planning`}
                                className="text-sm font-semibold text-emerald-700 hover:underline"
                            >
                                Retour au planning
                            </Link>
                        )}
                    </div>
                </form>
            </main>
        </>
    );
}
