import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    CaseActif,
    Champ,
    champ,
    EtatActif,
    FicheDialog,
} from '@/components/fiche-dialog';
import { useDroits } from '@/hooks/use-droits';

type Loge = {
    id: number;
    atelier: string;
    numero: string;
    type: string;
    capacite: number | null;
    occupation: number | string | null;
    site_id: number | null;
    site?: { code: string; nom: string } | null;
    actif: boolean;
};
type Props = {
    loges: Loge[];
    types: Record<string, string>;
    sites: Array<{ id: number; code: string; nom: string }>;
};

const vide = {
    atelier: '',
    numero: '',
    type: '',
    capacite: '',
    site_id: '',
    actif: true,
};

export default function LogesIndex({ loges, types, sites }: Props) {
    const peut = useDroits();
    const [cible, setCible] = useState<Loge | 'nouvelle' | null>(null);
    const form = useForm(vide);
    const ateliers = [...new Set(loges.map((loge) => loge.atelier))];

    const ouvrir = (loge: Loge | 'nouvelle') => {
        form.clearErrors();
        form.setData(
            loge === 'nouvelle'
                ? vide
                : {
                      atelier: loge.atelier,
                      numero: loge.numero,
                      type: loge.type,
                      capacite: loge.capacite?.toString() ?? '',
                      site_id: loge.site_id?.toString() ?? '',
                      actif: loge.actif,
                  },
        );
        setCible(loge);
    };
    const enregistrer = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => setCible(null),
        };

        if (cible === 'nouvelle') {
            form.post('/loges', options);
        } else if (cible) {
            form.put(`/loges/${cible.id}`, options);
        }
    };

    return (
        <>
            <Head title="Loges" />
            <main className="min-h-screen w-full space-y-6 bg-slate-50 px-4 py-6 text-slate-900 sm:px-6 lg:px-8 dark:bg-slate-950 dark:text-slate-100">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Loges
                        </h1>
                        <p className="mt-1 text-sm text-slate-500">
                            Emplacements d’élevage proposés dans les fiches
                            animales.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => ouvrir('nouvelle')}
                        className="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700"
                    >
                        Nouvelle loge
                    </button>
                </header>
                <section className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <table className="w-full min-w-[760px] text-left text-sm">
                        <thead className="bg-slate-50 text-xs font-semibold text-slate-600 dark:bg-slate-950/60 dark:text-slate-300">
                            <tr>
                                {[
                                    'Atelier',
                                    'Numéro',
                                    'Type',
                                    'Occupation',
                                    'Site',
                                    'État',
                                    '',
                                ].map((titre) => (
                                    <th key={titre} className="px-5 py-4">
                                        {titre}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                            {loges.map((loge) => {
                                const occupation = Number(loge.occupation ?? 0);
                                const surcharge =
                                    loge.capacite !== null &&
                                    occupation > loge.capacite;

                                return (
                                    <tr key={loge.id}>
                                        <td className="px-5 py-4 font-semibold">
                                            {loge.atelier}
                                        </td>
                                        <td className="px-5 py-4 font-semibold">
                                            {loge.numero}
                                        </td>
                                        <td className="px-5 py-4">
                                            {types[loge.type] ?? loge.type}
                                        </td>
                                        <td
                                            className={`px-5 py-4 ${surcharge ? 'font-semibold text-red-600' : ''}`}
                                        >
                                            {occupation}
                                            {loge.capacite !== null &&
                                                ` / ${loge.capacite}`}
                                            {surcharge && ' — surcharge'}
                                        </td>
                                        <td className="px-5 py-4">
                                            {loge.site?.nom ?? '—'}
                                        </td>
                                        <td className="px-5 py-4">
                                            <EtatActif actif={loge.actif} />
                                        </td>
                                        <td className="px-5 py-4 text-right">
                                            {peut('animaux', loge.site_id) && (
                                                <button
                                                    type="button"
                                                    onClick={() => ouvrir(loge)}
                                                    className="font-semibold text-emerald-700 dark:text-emerald-400"
                                                >
                                                    Modifier
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                            {loges.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-5 py-12 text-center text-slate-500"
                                    >
                                        Aucune loge. Créez la première pour
                                        pouvoir y placer des animaux.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </section>
            </main>
            <FicheDialog
                titre={
                    cible === 'nouvelle' ? 'Nouvelle loge' : 'Modifier la loge'
                }
                description="Le numéro est unique dans son atelier."
                ouvert={cible !== null}
                enCours={form.processing}
                fermer={() => setCible(null)}
                enregistrer={enregistrer}
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <Champ label="Atelier" erreur={form.errors.atelier}>
                        <input
                            required
                            list="ateliers"
                            value={form.data.atelier}
                            onChange={(e) =>
                                form.setData('atelier', e.target.value)
                            }
                            className={champ}
                        />
                        <datalist id="ateliers">
                            {ateliers.map((atelier) => (
                                <option key={atelier} value={atelier} />
                            ))}
                        </datalist>
                    </Champ>
                    <Champ label="Numéro" erreur={form.errors.numero}>
                        <input
                            required
                            maxLength={16}
                            value={form.data.numero}
                            onChange={(e) =>
                                form.setData('numero', e.target.value)
                            }
                            className={champ}
                        />
                    </Champ>
                    <Champ label="Type" erreur={form.errors.type}>
                        <select
                            required
                            value={form.data.type}
                            onChange={(e) =>
                                form.setData('type', e.target.value)
                            }
                            className={champ}
                        >
                            <option value="">Choisir…</option>
                            {Object.entries(types).map(([code, libelle]) => (
                                <option key={code} value={code}>
                                    {libelle}
                                </option>
                            ))}
                        </select>
                    </Champ>
                    <Champ
                        label="Capacité (têtes)"
                        erreur={form.errors.capacite}
                    >
                        <input
                            type="number"
                            min={1}
                            value={form.data.capacite}
                            onChange={(e) =>
                                form.setData('capacite', e.target.value)
                            }
                            className={champ}
                        />
                    </Champ>
                </div>
                <Champ label="Site" erreur={form.errors.site_id}>
                    <select
                        value={form.data.site_id}
                        onChange={(e) =>
                            form.setData('site_id', e.target.value)
                        }
                        className={champ}
                    >
                        <option value="">Non précisé</option>
                        {sites
                            .filter((site) => peut('animaux', site.id))
                            .map((site) => (
                                <option key={site.id} value={site.id}>
                                    {site.code} — {site.nom}
                                </option>
                            ))}
                    </select>
                </Champ>
                <CaseActif
                    actif={form.data.actif}
                    changer={(actif) => form.setData('actif', actif)}
                    erreur={form.errors.actif}
                    aide="Une loge inactive n’est plus proposée dans les fiches animales."
                />
            </FicheDialog>
        </>
    );
}
