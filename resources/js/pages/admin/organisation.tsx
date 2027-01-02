import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    CaseActif,
    Champ,
    champ,
    EtatActif,
    FicheDialog,
} from '@/components/fiche-dialog';

type Entite = {
    id: number;
    code: string;
    nom: string;
    type?: string;
    actif: boolean;
    membres_count: number;
};
type Genre = 'sites' | 'departements';
type Plafonds = { niveau3: string | null; niveau2: string | null };
type Props = {
    sites: Entite[];
    departements: Entite[];
    typesSite: Record<string, string>;
    typesSeuil: Record<string, string>;
    seuils: Record<string, Plafonds>;
    seuilsDefinis: boolean;
    chefsSansDepartement: string[];
};

export default function Organisation({
    sites,
    departements,
    typesSite,
    typesSeuil,
    seuils,
    seuilsDefinis,
    chefsSansDepartement,
}: Props) {
    const [cible, setCible] = useState<{
        genre: Genre;
        entite: Entite | null;
    } | null>(null);
    const form = useForm({ code: '', nom: '', type: 'ferme', actif: true });

    const ouvrir = (genre: Genre, entite: Entite | null) => {
        form.clearErrors();
        form.setData({
            code: entite?.code ?? '',
            nom: entite?.nom ?? '',
            type: entite?.type ?? 'ferme',
            actif: entite?.actif ?? true,
        });
        setCible({ genre, entite });
    };
    const enregistrer = () => {
        if (!cible) {
            return;
        }

        const options = {
            preserveScroll: true,
            onSuccess: () => setCible(null),
        };
        const url = `/admin/organisation/${cible.genre}`;

        if (cible.entite) {
            form.put(`${url}/${cible.entite.id}`, options);
        } else {
            form.post(url, options);
        }
    };
    const nomGenre = cible?.genre === 'sites' ? 'site' : 'département';

    return (
        <>
            <Head title="Sites, départements, seuils" />
            <main className="min-h-screen w-full space-y-6 bg-slate-50 px-4 py-6 text-slate-900 sm:px-6 lg:px-8 dark:bg-slate-950 dark:text-slate-100">
                <header>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Sites, départements, seuils
                    </h1>
                    <p className="mt-1 text-sm text-slate-500">
                        Le site, le département et le niveau d’un membre
                        déterminent ce qu’il peut faire.
                    </p>
                </header>
                {chefsSansDepartement.length > 0 && (
                    <p className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        Chefs d’équipe sans département, donc sans droit de
                        saisie : {chefsSansDepartement.join(', ')}. Attribuez-le
                        leur dans{' '}
                        <Link
                            href="/admin/members"
                            className="font-semibold underline"
                        >
                            Membres
                        </Link>
                        .
                    </p>
                )}
                <Tableau
                    titre="Sites"
                    entites={sites}
                    types={typesSite}
                    ajouter={() => ouvrir('sites', null)}
                    libelleAjout="Nouveau site"
                    modifier={(entite) => ouvrir('sites', entite)}
                />
                <Tableau
                    titre="Départements"
                    entites={departements}
                    ajouter={() => ouvrir('departements', null)}
                    libelleAjout="Nouveau département"
                    modifier={(entite) => ouvrir('departements', entite)}
                />
                <Seuils
                    types={typesSeuil}
                    seuils={seuils}
                    definis={seuilsDefinis}
                />
            </main>
            <FicheDialog
                titre={`${cible?.entite ? 'Modifier le' : 'Nouveau'} ${nomGenre}`}
                description="Le code est définitif : les droits et les références s’y rattachent."
                ouvert={cible !== null}
                enCours={form.processing}
                fermer={() => setCible(null)}
                enregistrer={enregistrer}
            >
                <Champ label="Code" erreur={form.errors.code}>
                    <input
                        required
                        maxLength={12}
                        disabled={Boolean(cible?.entite)}
                        value={form.data.code}
                        onChange={(e) =>
                            form.setData('code', e.target.value.toUpperCase())
                        }
                        className={champ}
                    />
                </Champ>
                <Champ label="Nom" erreur={form.errors.nom}>
                    <input
                        required
                        value={form.data.nom}
                        onChange={(e) => form.setData('nom', e.target.value)}
                        className={champ}
                    />
                </Champ>
                {cible?.genre === 'sites' && (
                    <Champ
                        label="Type"
                        erreur={form.errors.type}
                        aide="Un membre affecté à un bureau agit sur tous les sites."
                    >
                        <select
                            value={form.data.type}
                            onChange={(e) =>
                                form.setData('type', e.target.value)
                            }
                            className={champ}
                        >
                            {Object.entries(typesSite).map(
                                ([code, libelle]) => (
                                    <option key={code} value={code}>
                                        {libelle}
                                    </option>
                                ),
                            )}
                        </select>
                    </Champ>
                )}
                <CaseActif
                    actif={form.data.actif}
                    changer={(actif) => form.setData('actif', actif)}
                    erreur={form.errors.actif}
                    aide="On désactive au lieu de supprimer : l’historique reste intact."
                />
            </FicheDialog>
        </>
    );
}

function Section({
    titre,
    action,
    children,
}: {
    titre: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-5 dark:border-slate-800">
                <h2 className="text-lg font-semibold">{titre}</h2>
                {action}
            </div>
            {children}
        </section>
    );
}

function Tableau({
    titre,
    entites,
    types,
    ajouter,
    libelleAjout,
    modifier,
}: {
    titre: string;
    entites: Entite[];
    types?: Record<string, string>;
    ajouter: () => void;
    libelleAjout: string;
    modifier: (entite: Entite) => void;
}) {
    return (
        <Section
            titre={titre}
            action={
                <button
                    type="button"
                    onClick={ajouter}
                    className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"
                >
                    {libelleAjout}
                </button>
            }
        >
            <div className="overflow-x-auto">
                <table className="w-full min-w-[640px] text-left text-sm">
                    <thead className="bg-slate-50 text-xs font-semibold text-slate-600 dark:bg-slate-950/60 dark:text-slate-300">
                        <tr>
                            <th className="px-5 py-3">Code</th>
                            <th className="px-5 py-3">Nom</th>
                            {types && <th className="px-5 py-3">Type</th>}
                            <th className="px-5 py-3">Membres actifs</th>
                            <th className="px-5 py-3">État</th>
                            <th className="px-5 py-3" />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                        {entites.map((entite) => (
                            <tr key={entite.id}>
                                <td className="px-5 py-3 font-semibold">
                                    {entite.code}
                                </td>
                                <td className="px-5 py-3">{entite.nom}</td>
                                {types && (
                                    <td className="px-5 py-3">
                                        {types[entite.type ?? ''] ??
                                            entite.type}
                                    </td>
                                )}
                                <td className="px-5 py-3">
                                    {entite.membres_count}
                                </td>
                                <td className="px-5 py-3">
                                    <EtatActif actif={entite.actif} />
                                </td>
                                <td className="px-5 py-3 text-right">
                                    <button
                                        type="button"
                                        aria-label={`Modifier ${entite.code}`}
                                        onClick={() => modifier(entite)}
                                        className="font-semibold text-emerald-700 dark:text-emerald-400"
                                    >
                                        Modifier
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Section>
    );
}

function Seuils({
    types,
    seuils,
    definis,
}: {
    types: Record<string, string>;
    seuils: Record<string, Plafonds>;
    definis: boolean;
}) {
    const form = useForm({
        // Proposition de départ : 100 et 1 000 USD, non arrêtée par la Direction.
        seuils: Object.fromEntries(
            Object.keys(types).map((type) => [
                type,
                {
                    niveau3: seuils[type]?.niveau3 ?? '100',
                    niveau2: seuils[type]?.niveau2 ?? '1000',
                },
            ]),
        ),
        valide_par_direction: false,
    });
    const erreurs = form.errors as Record<string, string | undefined>;

    return (
        <Section titre="Seuils d’autorisation">
            <form
                className="space-y-5 p-5"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    form.put('/admin/organisation/seuils', {
                        preserveScroll: true,
                        onSuccess: () =>
                            form.setData('valide_par_direction', false),
                    });
                }}
            >
                {!definis && (
                    <p className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        Aucun seuil enregistré : seul le niveau 1 peut approuver
                        une réquisition. Les montants ci-dessous sont une
                        proposition, à faire valider par la Direction.
                    </p>
                )}
                <p className="text-sm text-slate-500">
                    Montant maximal, en USD, que chaque niveau peut approuver.
                    Le niveau 4 n’approuve rien ; le niveau 1 n’a pas de
                    plafond. Une demande sans montant connu remonte au niveau 1.
                </p>
                <div className="grid gap-5 md:grid-cols-2">
                    {Object.entries(types).map(([type, libelle]) => (
                        <fieldset key={type} className="space-y-3">
                            <legend className="font-semibold">{libelle}</legend>
                            {(['niveau3', 'niveau2'] as const).map((niveau) => (
                                <Champ
                                    key={niveau}
                                    label={
                                        niveau === 'niveau3'
                                            ? 'Chef d’équipe (niveau 3)'
                                            : 'Responsable (niveau 2)'
                                    }
                                    erreur={erreurs[`seuils.${type}.${niveau}`]}
                                >
                                    <input
                                        type="number"
                                        required
                                        min={0}
                                        step="0.01"
                                        value={form.data.seuils[type][niveau]}
                                        onChange={(e) =>
                                            form.setData('seuils', {
                                                ...form.data.seuils,
                                                [type]: {
                                                    ...form.data.seuils[type],
                                                    [niveau]: e.target.value,
                                                },
                                            })
                                        }
                                        className={champ}
                                    />
                                </Champ>
                            ))}
                        </fieldset>
                    ))}
                </div>
                <label className="flex items-center gap-2 text-sm font-medium">
                    <input
                        type="checkbox"
                        checked={form.data.valide_par_direction}
                        onChange={(e) =>
                            form.setData(
                                'valide_par_direction',
                                e.target.checked,
                            )
                        }
                    />
                    La Direction a validé cette grille
                </label>
                {erreurs.valide_par_direction && (
                    <p role="alert" className="text-sm text-red-600">
                        {erreurs.valide_par_direction}
                    </p>
                )}
                <button
                    type="submit"
                    disabled={
                        form.processing || !form.data.valide_par_direction
                    }
                    className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
                >
                    Enregistrer les seuils
                </button>
            </form>
        </Section>
    );
}
