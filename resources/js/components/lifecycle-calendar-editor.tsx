import { Head, Link, useForm } from '@inertiajs/react';
import { CalendarDays, CheckCircle2, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

type Line = {
    id: string;
    tache: string;
    jour_debut: number;
    jour_fin: number;
    intervalle: number;
    phase: string;
    instruction: string;
    priorite: string;
};
export type CalendarSubject = {
    id: number;
    nom: string;
    code: string;
    calendrier: Line[] | null;
    calendrier_jours: number | null;
    calendrier_note: string | null;
    calendrier_sources: string[] | null;
    calendrier_version: number;
    calendrier_valide_le: string | null;
    debut_reference?: string;
    actif?: boolean;
};
type Props = {
    subject: CalendarSubject;
    context: 'culture' | 'animal';
    canEdit: boolean;
    importDraft: { lignes: Line[]; duree: number } | null;
    subjectsCount: number;
};
type Data = { version: number; duree: number; note: string; lignes: Line[] };
const input =
    'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/20 disabled:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:disabled:bg-slate-950';
const action =
    'inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50';
const secondary =
    'inline-flex items-center justify-center gap-2 rounded-lg border px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800';
const due = (line: Line, day: number) =>
    day >= line.jour_debut &&
    day <= line.jour_fin &&
    line.intervalle > 0 &&
    (day - line.jour_debut) % line.intervalle === 0;

export default function LifecycleCalendar(props: Props) {
    return (
        <CalendarEditor
            key={`${props.subject.id}-${props.subject.calendrier_version}-${props.importDraft ? 'import' : 'saved'}`}
            {...props}
        />
    );
}

function CalendarEditor({
    subject,
    canEdit,
    importDraft,
    subjectsCount,
    context,
}: Props) {
    const form = useForm<Data>({
        version: subject.calendrier_version,
        duree: importDraft?.duree ?? subject.calendrier_jours ?? 90,
        note: subject.calendrier_note ?? '',
        lignes: importDraft?.lignes ?? subject.calendrier ?? [],
    });
    const validation = useForm({ version: subject.calendrier_version });
    const importer = useForm<{ fichier: File | null; duree: number }>({
        fichier: null,
        duree: form.data.duree,
    });
    const [day, setDay] = useState(1);
    const [query, setQuery] = useState('');
    const [phase, setPhase] = useState('Toutes');
    const collection =
        context === 'culture' ? '/cultures' : '/referentiel-animaux';
    const base = `${collection}/${subject.id}/planning`;
    const duration = Math.max(1, Math.min(3650, form.data.duree || 1));
    const selectedDay = Math.min(day, duration);
    const dailyLines = form.data.lignes.filter((line) =>
        due(line, selectedDay),
    );
    const phases = [...new Set(form.data.lignes.map((line) => line.phase))];
    const rows = form.data.lignes.filter(
        (line) =>
            (phase === 'Toutes' || line.phase === phase) &&
            `${line.tache} ${line.instruction} ${line.phase}`
                .toLowerCase()
                .includes(query.toLowerCase()),
    );
    const missingDays = Array.from(
        { length: duration },
        (_, index) => index + 1,
    ).filter((value) => !form.data.lignes.some((line) => due(line, value)));
    const totalTasks = form.data.lignes.reduce(
        (total, line) =>
            total +
            (line.intervalle > 0 && line.jour_fin >= line.jour_debut
                ? Math.floor(
                      (line.jour_fin - line.jour_debut) / line.intervalle,
                  ) + 1
                : 0),
        0,
    );
    const errors = [
        ...Object.values(form.errors),
        ...Object.values(validation.errors),
        ...Object.values(importer.errors),
    ];
    const updateLine = (id: string, changes: Partial<Line>) =>
        form.setData(
            'lignes',
            form.data.lignes.map((line) =>
                line.id === id ? { ...line, ...changes } : line,
            ),
        );
    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put(base, { preserveScroll: true });
    };
    const add = () =>
        form.setData('lignes', [
            ...form.data.lignes,
            {
                id: crypto.randomUUID(),
                tache: '',
                jour_debut: 1,
                jour_fin: 1,
                intervalle: 1,
                phase: 'Suivi',
                instruction: '',
                priorite: 'normale',
            },
        ]);

    return (
        <>
            <Head title={`Planning — ${subject.nom}`} />
            <main className="min-h-screen space-y-6 bg-slate-50 p-4 text-slate-900 sm:p-6 lg:p-8 dark:bg-slate-950 dark:text-slate-100">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Link
                            href={collection}
                            className="text-sm text-emerald-700 hover:underline dark:text-emerald-400"
                        >
                            ←{' '}
                            {context === 'culture'
                                ? 'Référentiel des cultures'
                                : 'Référentiel des plans animaux'}
                        </Link>
                        <h1 className="mt-3 text-3xl font-bold">
                            {context === 'culture'
                                ? 'Planning cultural'
                                : 'Planning animal'}{' '}
                            · {subject.nom}
                        </h1>
                        <p className="mt-2 text-sm text-slate-500">
                            J1 ={' '}
                            {subject.debut_reference ??
                                'date de début de la plantation'}
                            . Les tâches sont générées à leur échéance, jusqu’à
                            la fin du cycle.
                        </p>
                    </div>
                    <span
                        className={`rounded-full px-4 py-2 text-sm font-semibold ${subject.calendrier_valide_le ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}
                    >
                        {subject.calendrier_valide_le
                            ? 'Plan validé'
                            : 'Brouillon à valider'}{' '}
                        · v{subject.calendrier_version}
                    </span>
                </div>
                {context === 'animal' && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-white p-4 text-sm dark:bg-slate-900">
                        <p>
                            Choisissez ce plan et sa date de J1 sur la fiche de
                            chaque animal ou lot. Un nouveau cycle conserve les
                            tâches du précédent.{' '}
                            {subject.actif === false
                                ? 'Ce plan est désactivé.'
                                : ''}
                        </p>
                        {canEdit && (
                            <Link
                                href={`${collection}/${subject.id}/edit`}
                                className="font-semibold text-emerald-700 hover:underline"
                            >
                                Modifier la fiche du plan →
                            </Link>
                        )}
                    </div>
                )}
                <section className="grid gap-3 sm:grid-cols-3">
                    {[
                        ['Durée du cycle', `J1 → J${duration}`],
                        ['Tâches prévues par cycle', totalTasks],
                        [
                            context === 'culture'
                                ? 'Plantations en cours'
                                : 'Animaux / lots rattachés',
                            subjectsCount,
                        ],
                    ].map(([label, value]) => (
                        <div
                            key={label}
                            className="rounded-xl border bg-white p-5 dark:bg-slate-900"
                        >
                            <p className="text-sm text-slate-500">{label}</p>
                            <p className="mt-2 text-2xl font-bold">{value}</p>
                        </div>
                    ))}
                </section>
                <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    {subject.calendrier_valide_le
                        ? 'Toute modification enregistrée remet le plan en brouillon et suspend la création de nouvelles tâches jusqu’à validation.'
                        : 'La génération automatique reste inactive tant que l’admin n’a pas validé ce plan.'}{' '}
                    Les tâches déjà créées gardent leur historique. Adaptez les
                    dates{' '}
                    {context === 'culture'
                        ? 'à la variété, la saison et les conditions de la ferme.'
                        : 'à la race ou souche, à l’âge, au système d’élevage et au protocole vétérinaire.'}
                </div>
                {importDraft && (
                    <p
                        role="status"
                        className="rounded-lg bg-blue-50 p-4 text-sm text-blue-900"
                    >
                        Import en aperçu : ces lignes remplacent le plan
                        seulement après enregistrement. Vérifiez la durée, les
                        étapes et les consignes.
                    </p>
                )}
                {errors.length > 0 && (
                    <ul
                        role="alert"
                        className="list-inside list-disc rounded-lg bg-red-50 p-4 text-sm text-red-800"
                    >
                        {errors.map((error, index) => (
                            <li key={index}>{error}</li>
                        ))}
                    </ul>
                )}
                {canEdit && (
                    <section className="space-y-4 rounded-xl border bg-white p-5 dark:bg-slate-900">
                        <h2 className="text-lg font-semibold">
                            Importer le plan{' '}
                            {context === 'culture'
                                ? 'de cette culture'
                                : 'animal'}
                        </h2>
                        <p className="text-sm text-slate-500">
                            CSV UTF-8 avec séparateur point-virgule ou virgule.
                            Une ligne décrit une opération ponctuelle ou
                            répétée. Maximum 200 opérations.
                        </p>
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                importer.post(`${base}/import`, {
                                    forceFormData: true,
                                    preserveScroll: true,
                                });
                            }}
                            className="flex flex-wrap items-end gap-3"
                        >
                            <label className="min-w-56 flex-1 text-sm">
                                Fichier CSV
                                <input
                                    type="file"
                                    accept=".csv,.txt"
                                    required
                                    onChange={(event) =>
                                        importer.setData(
                                            'fichier',
                                            event.target.files?.[0] ?? null,
                                        )
                                    }
                                    className={`${input} mt-2`}
                                />
                            </label>
                            <label className="w-36 text-sm">
                                Durée (jours)
                                <input
                                    type="number"
                                    min={1}
                                    max={3650}
                                    required
                                    value={importer.data.duree}
                                    onChange={(event) =>
                                        importer.setData(
                                            'duree',
                                            Number(event.target.value),
                                        )
                                    }
                                    className={`${input} mt-2`}
                                />
                            </label>
                            <button
                                type="submit"
                                disabled={importer.processing}
                                className={action}
                            >
                                Prévisualiser l’import
                            </button>
                            <a
                                href={`${collection}/planning/modele`}
                                className={secondary}
                            >
                                Télécharger le modèle CSV
                            </a>
                        </form>
                    </section>
                )}
                <form onSubmit={save} className="space-y-6">
                    <section className="space-y-4 rounded-xl border bg-white p-5 dark:bg-slate-900">
                        <div className="flex flex-wrap items-end gap-4">
                            <label className="w-40 text-sm font-medium">
                                Durée du cycle (jours)
                                <input
                                    type="number"
                                    required
                                    min={1}
                                    max={3650}
                                    disabled={!canEdit}
                                    value={form.data.duree}
                                    onChange={(event) =>
                                        form.setData(
                                            'duree',
                                            Number(event.target.value),
                                        )
                                    }
                                    className={`${input} mt-2`}
                                />
                            </label>
                            <label className="min-w-64 flex-1 text-sm font-medium">
                                Notes et hypothèses du plan
                                <textarea
                                    disabled={!canEdit}
                                    value={form.data.note}
                                    onChange={(event) =>
                                        form.setData('note', event.target.value)
                                    }
                                    maxLength={5000}
                                    rows={3}
                                    className={`${input} mt-2`}
                                />
                            </label>
                        </div>
                        <h2 className="flex items-center gap-2 text-lg font-semibold">
                            <CalendarDays size={20} /> Aperçu quotidien · J
                            {selectedDay}
                        </h2>
                        <div className="flex items-center gap-3">
                            <button
                                type="button"
                                disabled={selectedDay <= 1}
                                onClick={() => setDay(selectedDay - 1)}
                                className={secondary}
                                aria-label="Jour précédent"
                            >
                                ←
                            </button>
                            <input
                                aria-label="Jour du cycle à consulter"
                                type="range"
                                min={1}
                                max={duration}
                                value={selectedDay}
                                onChange={(event) =>
                                    setDay(Number(event.target.value))
                                }
                                className="min-w-0 flex-1 accent-emerald-700"
                            />
                            <input
                                aria-label="Numéro du jour"
                                type="number"
                                min={1}
                                max={duration}
                                value={selectedDay}
                                onChange={(event) =>
                                    setDay(
                                        Math.max(
                                            1,
                                            Math.min(
                                                duration,
                                                Number(event.target.value),
                                            ),
                                        ),
                                    )
                                }
                                className={`${input} w-20`}
                            />
                            <button
                                type="button"
                                disabled={selectedDay >= duration}
                                onClick={() => setDay(selectedDay + 1)}
                                className={secondary}
                                aria-label="Jour suivant"
                            >
                                →
                            </button>
                        </div>
                        <ul className="grid gap-3 md:grid-cols-2">
                            {dailyLines.map((line) => (
                                <li
                                    key={line.id}
                                    className="rounded-lg border bg-slate-50 p-4 dark:bg-slate-950"
                                >
                                    <p className="text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                                        {line.phase}
                                    </p>
                                    <p className="mt-1 font-semibold">
                                        {line.tache || 'Opération à compléter'}
                                    </p>
                                    <p className="mt-2 text-sm whitespace-pre-wrap text-slate-500">
                                        {line.instruction}
                                    </p>
                                </li>
                            ))}
                        </ul>
                        {dailyLines.length === 0 && (
                            <p className="text-sm text-amber-700">
                                Aucune tâche prévue ce jour. Complétez le plan
                                avant validation.
                            </p>
                        )}
                        <p
                            className={`text-sm ${missingDays.length ? 'text-amber-700' : 'text-emerald-700'}`}
                        >
                            {missingDays.length
                                ? `${missingDays.length} jour(s) sans tâche : ${missingDays
                                      .slice(0, 10)
                                      .map((value) => `J${value}`)
                                      .join(
                                          ', ',
                                      )}${missingDays.length > 10 ? '…' : ''}`
                                : 'Chaque jour du cycle comporte au moins une tâche.'}
                        </p>
                    </section>
                    <section className="space-y-4 rounded-xl border bg-white p-5 dark:bg-slate-900">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2 className="text-lg font-semibold">
                                Toutes les opérations ·{' '}
                                {form.data.lignes.length}
                            </h2>
                            {canEdit && (
                                <button
                                    type="button"
                                    onClick={add}
                                    disabled={form.data.lignes.length >= 200}
                                    className={secondary}
                                >
                                    <Plus size={16} /> Ajouter une opération
                                </button>
                            )}
                        </div>
                        <div className="flex flex-wrap gap-3">
                            <input
                                aria-label="Rechercher une opération"
                                placeholder="Rechercher une tâche ou une consigne…"
                                value={query}
                                onChange={(event) =>
                                    setQuery(event.target.value)
                                }
                                className={`${input} min-w-48 flex-1`}
                            />
                            <select
                                aria-label="Filtrer par phase"
                                value={phase}
                                onChange={(event) =>
                                    setPhase(event.target.value)
                                }
                                className={`${input} w-auto`}
                            >
                                <option>Toutes</option>
                                {phases.map((value) => (
                                    <option key={value}>{value}</option>
                                ))}
                            </select>
                        </div>
                        {rows.map((line) => (
                            <fieldset
                                key={line.id}
                                disabled={!canEdit}
                                className="space-y-3 rounded-xl border p-4"
                            >
                                <legend className="px-2 text-sm font-semibold">
                                    J{line.jour_debut}
                                    {line.jour_fin !== line.jour_debut
                                        ? ` → J${line.jour_fin} · tous les ${line.intervalle} jour(s)`
                                        : ''}
                                </legend>
                                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                                    <label className="text-sm lg:col-span-3">
                                        Tâche
                                        <input
                                            required
                                            maxLength={180}
                                            value={line.tache}
                                            onChange={(event) =>
                                                updateLine(line.id, {
                                                    tache: event.target.value,
                                                })
                                            }
                                            className={`${input} mt-1`}
                                        />
                                    </label>
                                    <label className="text-sm lg:col-span-2">
                                        Phase
                                        <input
                                            required
                                            maxLength={80}
                                            value={line.phase}
                                            onChange={(event) =>
                                                updateLine(line.id, {
                                                    phase: event.target.value,
                                                })
                                            }
                                            className={`${input} mt-1`}
                                        />
                                    </label>
                                    <label className="text-sm">
                                        Priorité
                                        <select
                                            value={line.priorite}
                                            onChange={(event) =>
                                                updateLine(line.id, {
                                                    priorite:
                                                        event.target.value,
                                                })
                                            }
                                            className={`${input} mt-1`}
                                        >
                                            <option value="planifiee">
                                                Planifiée
                                            </option>
                                            <option value="normale">
                                                Normale
                                            </option>
                                            <option value="elevee">
                                                Élevée
                                            </option>
                                            <option value="urgente">
                                                Urgente
                                            </option>
                                        </select>
                                    </label>
                                    <label className="text-sm">
                                        Jour de début
                                        <input
                                            required
                                            type="number"
                                            min={1}
                                            max={duration}
                                            value={line.jour_debut}
                                            onChange={(event) =>
                                                updateLine(line.id, {
                                                    jour_debut: Number(
                                                        event.target.value,
                                                    ),
                                                })
                                            }
                                            className={`${input} mt-1`}
                                        />
                                    </label>
                                    <label className="text-sm">
                                        Jour de fin
                                        <input
                                            required
                                            type="number"
                                            min={line.jour_debut}
                                            max={duration}
                                            value={line.jour_fin}
                                            onChange={(event) =>
                                                updateLine(line.id, {
                                                    jour_fin: Number(
                                                        event.target.value,
                                                    ),
                                                })
                                            }
                                            className={`${input} mt-1`}
                                        />
                                    </label>
                                    <label className="text-sm">
                                        Intervalle (jours)
                                        <input
                                            required
                                            type="number"
                                            min={1}
                                            max={3650}
                                            value={line.intervalle}
                                            onChange={(event) =>
                                                updateLine(line.id, {
                                                    intervalle: Number(
                                                        event.target.value,
                                                    ),
                                                })
                                            }
                                            className={`${input} mt-1`}
                                        />
                                    </label>
                                    <label className="text-sm sm:col-span-2 lg:col-span-6">
                                        Consignes
                                        <textarea
                                            required
                                            maxLength={5000}
                                            rows={2}
                                            value={line.instruction}
                                            onChange={(event) =>
                                                updateLine(line.id, {
                                                    instruction:
                                                        event.target.value,
                                                })
                                            }
                                            className={`${input} mt-1`}
                                        />
                                    </label>
                                </div>
                                {canEdit && (
                                    <button
                                        type="button"
                                        aria-label={`Retirer ${line.tache || 'cette opération'}`}
                                        onClick={() =>
                                            form.setData(
                                                'lignes',
                                                form.data.lignes.filter(
                                                    (item) =>
                                                        item.id !== line.id,
                                                ),
                                            )
                                        }
                                        className="inline-flex items-center gap-2 text-sm text-red-600 hover:underline"
                                    >
                                        <Trash2 size={15} /> Retirer du plan
                                    </button>
                                )}
                            </fieldset>
                        ))}
                        {rows.length === 0 && (
                            <p className="py-6 text-center text-sm text-slate-500">
                                Aucune opération à afficher.
                            </p>
                        )}
                    </section>
                    {canEdit && (
                        <div className="sticky bottom-0 flex flex-wrap items-center gap-3 rounded-xl border bg-white p-4 shadow-lg dark:bg-slate-900">
                            <button
                                type="submit"
                                disabled={
                                    form.processing || validation.processing
                                }
                                className={action}
                            >
                                Enregistrer le brouillon
                            </button>
                            <button
                                type="button"
                                disabled={
                                    form.isDirty ||
                                    !!importDraft ||
                                    form.processing ||
                                    validation.processing ||
                                    subject.calendrier_version < 1 ||
                                    !!subject.calendrier_valide_le ||
                                    subject.actif === false ||
                                    missingDays.length > 0
                                }
                                onClick={() =>
                                    validation.post(`${base}/valider`, {
                                        preserveScroll: true,
                                    })
                                }
                                className={secondary}
                            >
                                <CheckCircle2 size={17} /> Valider et activer le
                                plan
                            </button>
                            <p className="text-xs text-slate-500">
                                Enregistrez les modifications avant de valider.
                                Génération quotidienne à 04 h 30, heure de
                                Kinshasa.
                            </p>
                        </div>
                    )}
                </form>
                {(subject.calendrier_sources?.length ?? 0) > 0 && (
                    <aside className="text-sm text-slate-500">
                        <p className="font-semibold">
                            Documentation pour adapter le plan de départ
                        </p>
                        <ul className="mt-2 list-inside list-disc">
                            {subject.calendrier_sources?.map((url) => (
                                <li key={url}>
                                    <a
                                        href={url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="break-all text-emerald-700 hover:underline dark:text-emerald-400"
                                    >
                                        {url}
                                    </a>
                                </li>
                            ))}
                        </ul>
                        <p className="mt-2">
                            Les échéances proposées sont des hypothèses de
                            travail à valider localement.
                        </p>
                    </aside>
                )}
            </main>
        </>
    );
}
