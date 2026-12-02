import { Head, router, useForm } from '@inertiajs/react';
import Badge from '../../../Components/Badge';
import { confirmer } from '../../../Components/Confirmation';
import IconeOutil from '../../../Components/IconeOutil';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { ilYa, periode } from '../../../lib/format';

const ETATS = {
    en_ligne: ['En ligne', 'succes'],
    hors_ligne: ['Indisponible', 'erreur'],
    maintenance: ['Maintenance', 'avertissement'],
    inconnu: ['Non surveillé', 'neutre'],
};
const STATUTS_MAINTENANCE = { a_venir: ['À venir', 'info'], en_cours: ['En cours', 'avertissement'], terminee: ['Terminée', 'neutre'], annulee: ['Annulée', 'neutre'] };
const styleSaisie = 'h-10 w-full rounded-champ border border-bordure bg-white px-3 text-sm text-encre focus:border-primaire focus:outline-none';

/** « 2026-12-05T22:00 » pour un champ datetime-local, à partir de maintenant + N heures (arrondi à l'heure). */
function dansHeures(n) {
    const d = new Date(Date.now() + n * 3600000);
    d.setMinutes(0, 0, 0);
    const p = (x) => String(x).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:00`;
}

function FormulaireMaintenance({ outils }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        outil_id: outils[0]?.id ?? '',
        debut_le: dansHeures(24),
        fin_le: dansHeures(25),
        message: '',
        prevenir: true,
    });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                post('/admin/supervision/maintenances', { preserveScroll: true, onSuccess: () => reset('message') });
            }}
            noValidate
            className="grid gap-3 rounded-carte border border-bordure bg-white p-5 sm:grid-cols-2"
        >
            <div>
                <label htmlFor="ma-outil" className="block text-xs font-semibold text-texte">Outil</label>
                <select id="ma-outil" className={`mt-1 ${styleSaisie}`} value={data.outil_id} onChange={(e) => setData('outil_id', e.target.value)}>
                    {outils.map((o) => (
                        <option key={o.id} value={o.id}>{o.nom}</option>
                    ))}
                </select>
            </div>
            <div className="grid grid-cols-2 gap-2">
                <div>
                    <label htmlFor="ma-debut" className="block text-xs font-semibold text-texte">Début</label>
                    <input id="ma-debut" type="datetime-local" className={`mt-1 ${styleSaisie}`} value={data.debut_le} onChange={(e) => setData('debut_le', e.target.value)} />
                </div>
                <div>
                    <label htmlFor="ma-fin" className="block text-xs font-semibold text-texte">Fin</label>
                    <input id="ma-fin" type="datetime-local" className={`mt-1 ${styleSaisie}`} value={data.fin_le} min={data.debut_le} onChange={(e) => setData('fin_le', e.target.value)} />
                </div>
                {(errors.debut_le || errors.fin_le) && <p className="col-span-2 text-xs font-medium text-erreur">{errors.debut_le || errors.fin_le}</p>}
            </div>
            <div className="sm:col-span-2">
                <label htmlFor="ma-message" className="block text-xs font-semibold text-texte">Message aux utilisateurs</label>
                <input id="ma-message" className={`mt-1 ${styleSaisie}`} value={data.message} maxLength={500} onChange={(e) => setData('message', e.target.value)} placeholder="Ex. Mise à jour de sécurité : l’outil sera indisponible environ une heure." />
                {errors.message && <p className="mt-1 text-xs font-medium text-erreur">{errors.message}</p>}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3 sm:col-span-2">
                <label className="flex items-center gap-2 text-sm text-texte">
                    <input type="checkbox" checked={data.prevenir} onChange={(e) => setData('prevenir', e.target.checked)} />
                    Prévenir les administrateurs des organisations concernées (e-mail et cloche)
                </label>
                <button type="submit" disabled={processing} className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-60">
                    Planifier la maintenance
                </button>
            </div>
        </form>
    );
}

/** Back-office : état des outils, incidents et maintenances (F-14). */
export default function Supervision({ outils, incidents, maintenances }) {
    const indisponibles = outils.filter((o) => o.etat === 'hors_ligne');

    return (
        <LayoutPortail espace="admin">
            <Head title="Supervision" />
            <div className="mx-auto max-w-6xl">
                <h1 className="text-2xl font-bold text-encre">Supervision</h1>
                <p className="mt-1 text-sm text-secondaire">Contrôle de santé de chaque outil toutes les minutes. Un outil est déclaré indisponible après 2 échecs consécutifs ; l’équipe est alors prévenue.</p>

                {indisponibles.length > 0 && (
                    <p role="alert" className="mt-4 rounded-carte border-l-4 border-erreur bg-erreur-clair px-4 py-3 text-sm font-semibold text-erreur">
                        Indisponible : {indisponibles.map((o) => o.nom).join(', ')}
                    </p>
                )}

                <div className="mt-6 overflow-x-auto rounded-carte border border-bordure">
                    <table className="w-full min-w-[820px] text-left text-sm">
                        <thead className="bg-fond text-xs font-semibold text-secondaire">
                            <tr>
                                <th className="px-4 py-3">Outil</th>
                                <th className="px-4 py-3">État</th>
                                <th className="px-4 py-3">Dernier contrôle</th>
                                <th className="px-4 py-3 text-right">Disponibilité 30 j</th>
                                <th className="px-4 py-3"><span className="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-bordure bg-white align-top">
                            {outils.map((o) => {
                                const [libelle, type] = ETATS[o.etat] ?? [o.etat, 'neutre'];
                                return (
                                    <tr key={o.id}>
                                        <td className="px-4 py-3">
                                            <span className="flex items-center gap-3">
                                                <IconeOutil code={o.sigle} couleur={o.couleur} taille={28} />
                                                <span>
                                                    <span className="block font-semibold text-encre">{o.nom}</span>
                                                    <span className="text-xs text-secondaire">{o.urlSante ?? 'pas d’adresse de santé'}</span>
                                                </span>
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge type={type}>{libelle}</Badge>
                                            {o.depuisLe && o.etat !== 'inconnu' && <span className="block text-xs text-secondaire">depuis {ilYa(o.depuisLe).replace('il y a ', '')}</span>}
                                        </td>
                                        <td className="px-4 py-3 text-xs">
                                            {o.verifieLe ? (
                                                <>
                                                    <span className="block text-texte">{ilYa(o.verifieLe)}</span>
                                                    <span className={o.erreur ? 'font-semibold text-erreur' : 'text-secondaire'}>{o.erreur ?? `${o.dureeMs} ms`}</span>
                                                </>
                                            ) : (
                                                <span className="text-secondaire">—</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right font-semibold">
                                            {o.disponibilite30j === null ? <span className="font-normal text-secondaire">—</span> : (
                                                <span className={o.disponibilite30j < 99 ? 'text-erreur' : 'text-encre'}>{String(o.disponibilite30j).replace('.', ',')} %</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {o.urlSante && (
                                                <button type="button" onClick={() => router.post(`/admin/supervision/outils/${o.id}/verifier`, {}, { preserveScroll: true })} className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-primaire hover:bg-primaire-clair">
                                                    Vérifier maintenant
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                <h2 className="mt-10 text-base font-bold text-encre">Maintenances planifiées</h2>
                <p className="mt-1 text-sm text-secondaire">Les utilisateurs voient un bandeau 72 h avant ; pendant la maintenance, l’outil ne s’ouvre pas depuis le portail.</p>
                <div className="mt-3">
                    <FormulaireMaintenance outils={outils} />
                </div>
                {maintenances.length > 0 && (
                    <ul className="mt-4 divide-y divide-bordure rounded-carte border border-bordure bg-white">
                        {maintenances.map((m) => {
                            const [libelle, type] = STATUTS_MAINTENANCE[m.statut];
                            return (
                                <li key={m.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                                    <span className="min-w-0">
                                        <span className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold text-encre">{m.outil}</span>
                                            <Badge type={type}>{libelle}</Badge>
                                            <span className="text-texte">{periode(m.debutLe, m.finLe)}</span>
                                        </span>
                                        <span className="block text-xs text-secondaire">{m.message}</span>
                                    </span>
                                    {(m.statut === 'a_venir' || m.statut === 'en_cours') && (
                                        <button
                                            type="button"
                                            onClick={async () => (await confirmer({ titre: `Annuler la maintenance de ${m.outil} ?`, message: 'Le bandeau disparaît et l’outil s’ouvre de nouveau normalement.', libelle: 'Annuler la maintenance', danger: true })) && router.post(`/admin/supervision/maintenances/${m.id}/annuler`, {}, { preserveScroll: true })}
                                            className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-erreur hover:bg-erreur-clair"
                                        >
                                            Annuler
                                        </button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}

                <h2 className="mt-10 text-base font-bold text-encre">Incidents des 30 derniers jours</h2>
                {incidents.length === 0 ? (
                    <p className="mt-3 rounded-carte border border-dashed border-bordure p-6 text-center text-sm text-secondaire">Aucun incident.</p>
                ) : (
                    <ul className="mt-3 divide-y divide-bordure rounded-carte border border-bordure bg-white">
                        {incidents.map((i) => (
                            <li key={i.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                                <span>
                                    <span className="font-semibold text-encre">{i.outil}</span>
                                    <span className="text-texte"> · {periode(i.debutLe, i.finLe ?? new Date().toISOString())}</span>
                                    {i.cause && <span className="block text-xs text-secondaire">{i.cause}</span>}
                                </span>
                                {i.finLe ? <span className="text-xs text-secondaire">{i.minutes} min</span> : <Badge type="erreur">En cours · {i.minutes} min</Badge>}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </LayoutPortail>
    );
}
