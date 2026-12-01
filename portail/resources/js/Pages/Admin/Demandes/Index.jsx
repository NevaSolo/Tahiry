import { Head, Link, router, useForm } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import Badge from '../../../Components/Badge';
import Icone from '../../../Components/Icone';
import Pagination from '../../../Components/Pagination';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { formaterDate, ilYa } from '../../../lib/format';

export const STATUTS = {
    nouvelle: ['Nouvelle', 'info'],
    contactee: ['Contactée', 'avertissement'],
    demo_faite: ['Démo faite', 'accent'],
    gagnee: ['Gagnée', 'succes'],
    perdue: ['Perdue', 'neutre'],
    en_cours: ['En cours', 'avertissement'],
    traitee: ['Traitée', 'succes'],
    refusee: ['Refusée', 'neutre'],
};

const styleSaisie = 'w-full rounded-champ border border-bordure bg-white px-3 text-sm text-encre focus:border-primaire focus:outline-none';
const styleFiltre = 'h-10 rounded-champ border border-bordure bg-white px-3 text-sm text-encre focus:border-primaire focus:outline-none';

function StatutBadge({ statut }) {
    const [libelle, type] = STATUTS[statut] ?? [statut, 'neutre'];
    return <Badge type={type}>{libelle}</Badge>;
}

/** Panneau de suivi d'une demande : prise en charge, statut, note interne, réponse au client. */
function PanneauDemande({ demande, statuts, equipe, onFermer }) {
    const abonnement = demande.genre === 'abonnement';
    const moi = equipe.find((m) => m.moi);
    const { data, setData, patch, processing, errors, isDirty } = useForm({
        statut: demande.statut,
        assignee_a: demande.assignee?.id ?? '',
        note_interne: demande.noteInterne ?? '',
        ...(abonnement ? { reponse: demande.reponse ?? '' } : {}),
    });
    const clotureAbonnement = abonnement && ['traitee', 'refusee'].includes(data.statut) && !['traitee', 'refusee'].includes(demande.statut);

    useEffect(() => {
        const echap = (e) => e.key === 'Escape' && onFermer();
        document.addEventListener('keydown', echap);
        return () => document.removeEventListener('keydown', echap);
    }, [onFermer]);

    const enregistrer = (e) => {
        e.preventDefault();
        patch(`/admin/demandes/${abonnement ? 'abonnement' : 'demos'}/${demande.id}`, {
            preserveScroll: true,
            onSuccess: onFermer,
            transform: (d) => ({ ...d, assignee_a: d.assignee_a || null }),
        });
    };

    return (
        <div className="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="titre-demande">
            <div className="absolute inset-0 bg-encre/40" onClick={onFermer} />
            <form onSubmit={enregistrer} noValidate className="absolute inset-y-0 right-0 flex w-full max-w-lg flex-col bg-white shadow-2xl">
                <div className="flex items-start justify-between gap-3 border-b border-bordure p-5">
                    <div className="min-w-0">
                        <h2 id="titre-demande" className="text-lg font-bold text-encre">{demande.libelle}</h2>
                        <p className="mt-1 text-sm text-secondaire">
                            <Link href={`/admin/organisations/${demande.organisation.id}`} className="font-semibold text-primaire">{demande.organisation.nom}</Link>
                            {' · '}reçue le {formaterDate(demande.creeLe)} ({ilYa(demande.creeLe)})
                        </p>
                    </div>
                    <button type="button" onClick={onFermer} className="text-secondaire hover:text-encre" aria-label="Fermer">
                        <Icone nom="fermer" className="h-5 w-5" />
                    </button>
                </div>

                <div className="flex-1 space-y-6 overflow-y-auto p-5">
                    {/* Contact */}
                    <section className="rounded-carte border border-bordure bg-fond p-4 text-sm">
                        {demande.demandeur ? (
                            <>
                                <p className="font-semibold text-encre">{demande.demandeur.nom}</p>
                                <p className="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                                    <a href={`mailto:${demande.demandeur.email}`} className="text-primaire hover:underline">{demande.demandeur.email}</a>
                                    {demande.demandeur.telephone && <a href={`tel:${demande.demandeur.telephone.replace(/\s/g, '')}`} className="text-primaire hover:underline">{demande.demandeur.telephone}</a>}
                                </p>
                            </>
                        ) : (
                            <p className="text-secondaire">Demandeur supprimé.</p>
                        )}
                        {demande.message && <p className="mt-3 border-t border-bordure pt-3 whitespace-pre-line text-texte">« {demande.message} »</p>}
                    </section>

                    {/* Prise en charge */}
                    <div>
                        <label htmlFor="de-assignee" className="block text-xs font-semibold text-texte">Prise en charge</label>
                        <div className="mt-1 flex gap-2">
                            <select id="de-assignee" className={`${styleSaisie} h-10`} value={data.assignee_a} onChange={(e) => setData('assignee_a', e.target.value)}>
                                <option value="">Personne</option>
                                {equipe.map((m) => (
                                    <option key={m.id} value={m.id}>{m.nom}{m.moi ? ' (moi)' : ''}</option>
                                ))}
                            </select>
                            {moi && Number(data.assignee_a) !== moi.id && (
                                <button type="button" onClick={() => setData('assignee_a', moi.id)} className="shrink-0 rounded-champ border border-bordure px-3 text-sm font-semibold text-primaire hover:bg-primaire-clair">
                                    Je m’en occupe
                                </button>
                            )}
                        </div>
                        {errors.assignee_a && <p className="mt-1 text-xs font-medium text-erreur">{errors.assignee_a}</p>}
                    </div>

                    {/* Statut */}
                    <fieldset>
                        <legend className="text-xs font-semibold text-texte">Statut</legend>
                        <div className="mt-2 flex flex-wrap gap-2">
                            {statuts.map((s) => (
                                <label key={s} className={`cursor-pointer rounded-full border px-3 py-1.5 text-xs font-semibold ${data.statut === s ? 'border-primaire bg-primaire text-white' : 'border-bordure text-texte hover:bg-fond'}`}>
                                    <input type="radio" name="statut" value={s} checked={data.statut === s} onChange={() => setData('statut', s)} className="sr-only" />
                                    {STATUTS[s]?.[0] ?? s}
                                </label>
                            ))}
                        </div>
                        {errors.statut && <p className="mt-1 text-xs font-medium text-erreur">{errors.statut}</p>}
                    </fieldset>

                    {abonnement && (
                        <div>
                            <label htmlFor="de-reponse" className="block text-xs font-semibold text-texte">
                                Réponse au client {data.statut === 'refusee' ? '(obligatoire)' : ''}
                            </label>
                            <textarea id="de-reponse" rows={4} className={`${styleSaisie} mt-1 py-2`} value={data.reponse} onChange={(e) => setData('reponse', e.target.value)} maxLength={2000}
                                placeholder={data.statut === 'refusee' ? 'Expliquez pourquoi et proposez une alternative.' : 'Ex. Votre offre passe au Pack Institution à partir du 15/12.'} />
                            <p className="mt-1 text-xs text-secondaire">Visible dans l’espace Abonnements du client{clotureAbonnement ? ', et envoyée par e-mail au demandeur à l’enregistrement' : ''}.</p>
                            {errors.reponse && <p className="mt-1 text-xs font-medium text-erreur">{errors.reponse}</p>}
                        </div>
                    )}

                    <div>
                        <label htmlFor="de-note" className="block text-xs font-semibold text-texte">Note interne</label>
                        <textarea id="de-note" rows={4} className={`${styleSaisie} mt-1 py-2`} value={data.note_interne} onChange={(e) => setData('note_interne', e.target.value)} maxLength={5000}
                            placeholder="Appel du 02/12 : rappeler lundi, décideur = DG…" />
                        <p className="mt-1 text-xs text-secondaire">Réservée à l’équipe Tahiry : jamais montrée au client.</p>
                    </div>

                    {/* Raccourcis */}
                    {abonnement && demande.ouverte && (
                        <Link href={`/admin/organisations/${demande.organisation.id}?demande=${demande.id}`} className="flex items-center justify-between rounded-carte border border-primaire/40 bg-primaire-clair/50 px-4 py-3 text-sm font-semibold text-primaire-fonce hover:bg-primaire-clair">
                            Traiter : ouvrir le formulaire d’abonnement prérempli
                            <span aria-hidden>→</span>
                        </Link>
                    )}
                    {!abonnement && data.statut === 'gagnee' && (
                        <Link href={`/admin/organisations/${demande.organisation.id}`} className="flex items-center justify-between rounded-carte border border-primaire/40 bg-primaire-clair/50 px-4 py-3 text-sm font-semibold text-primaire-fonce hover:bg-primaire-clair">
                            Attribuer ou changer l’abonnement de {demande.organisation.nom}
                            <span aria-hidden>→</span>
                        </Link>
                    )}
                </div>

                <div className="flex gap-2 border-t border-bordure p-4">
                    <button type="submit" disabled={processing || !isDirty} className="flex-1 rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-50">
                        {processing ? 'Enregistrement…' : clotureAbonnement ? 'Enregistrer et prévenir le client' : 'Enregistrer'}
                    </button>
                    <button type="button" onClick={onFermer} className="rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-encre hover:bg-fond">
                        Fermer
                    </button>
                </div>
            </form>
        </div>
    );
}

/** Back-office : demandes de démonstration et d'évolution d'abonnement (F-64). */
export default function Demandes({ onglet, demandes, filtres, demandeOuverte, compteurs, statuts, equipe }) {
    // Ouverte d'emblée quand on arrive par le lien de l'e-mail (?demande=…) ; se ferme après enregistrement
    const [ouverte, setOuverte] = useState(demandeOuverte);
    const fermer = useCallback(() => setOuverte(null), []);

    const aller = (changements) => {
        const p = Object.fromEntries(Object.entries({ onglet, ...filtres, ...changements }).filter(([, v]) => v));
        router.get('/admin/demandes', p, { preserveState: true, preserveScroll: true, replace: true });
    };

    const onglets = [
        ['demos', 'Démonstrations', compteurs.demos],
        ['abonnement', 'Évolutions d’abonnement', compteurs.abonnement],
    ];

    return (
        <LayoutPortail espace="admin">
            <Head title="Demandes" />
            <div className="mx-auto max-w-6xl">
                <h1 className="text-2xl font-bold text-encre">Demandes</h1>
                <p className="mt-1 text-sm text-secondaire">Le client attend un appel sous 24 h ouvrées : les nouvelles demandes apparaissent en premier.</p>

                <div className="mt-6 flex gap-1 border-b border-bordure" role="tablist">
                    {onglets.map(([code, libelle, nombre]) => (
                        <button
                            key={code}
                            type="button"
                            role="tab"
                            aria-selected={onglet === code}
                            onClick={() => router.get('/admin/demandes', { onglet: code }, { preserveScroll: true })}
                            className={`-mb-px flex items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-semibold ${onglet === code ? 'border-primaire text-primaire-fonce' : 'border-transparent text-secondaire hover:text-encre'}`}
                        >
                            {libelle}
                            <span className={`rounded-full px-2 py-0.5 text-[11px] ${nombre ? 'bg-accent-clair text-accent-fonce' : 'bg-fond text-secondaire'}`}>{nombre}</span>
                        </button>
                    ))}
                </div>

                <div className="mt-4 flex flex-wrap gap-2">
                    <select value={filtres.statut} onChange={(e) => aller({ statut: e.target.value })} className={styleFiltre} aria-label="Statut">
                        <option value="ouvertes">À traiter</option>
                        <option value="toutes">Toutes</option>
                        {statuts.map((s) => (
                            <option key={s} value={s}>{STATUTS[s]?.[0] ?? s}</option>
                        ))}
                    </select>
                    <select value={filtres.assignee ?? ''} onChange={(e) => aller({ assignee: e.target.value })} className={styleFiltre} aria-label="Prise en charge">
                        <option value="">Toute l’équipe</option>
                        <option value="moi">Mes demandes</option>
                        <option value="personne">Non prises en charge</option>
                        {equipe.filter((m) => !m.moi).map((m) => (
                            <option key={m.id} value={m.id}>{m.nom}</option>
                        ))}
                    </select>
                </div>

                <p className="mt-4 mb-3 text-sm text-secondaire">{demandes.total} demande(s)</p>

                {demandes.data.length === 0 ? (
                    <p className="rounded-carte border border-dashed border-bordure p-8 text-center text-sm text-secondaire">Aucune demande pour ces critères.</p>
                ) : (
                    <ul className="divide-y divide-bordure overflow-hidden rounded-carte border border-bordure bg-white">
                        {demandes.data.map((d) => (
                            <li key={d.id}>
                                <button type="button" onClick={() => setOuverte(d)} className="flex w-full flex-wrap items-center justify-between gap-3 px-4 py-3 text-left text-sm hover:bg-fond">
                                    <span className="min-w-0">
                                        <span className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold text-encre">{d.organisation.nom}</span>
                                            <StatutBadge statut={d.statut} />
                                        </span>
                                        <span className="block text-texte">{d.libelle}</span>
                                        <span className="block text-xs text-secondaire">
                                            {d.demandeur?.nom ?? 'Demandeur supprimé'} · {ilYa(d.creeLe)}
                                            {d.message && <> · « {d.message.length > 70 ? `${d.message.slice(0, 70)}…` : d.message} »</>}
                                        </span>
                                    </span>
                                    <span className={`text-xs ${d.assignee ? 'text-texte' : 'font-semibold text-accent-fonce'}`}>
                                        {d.assignee ? d.assignee.nom : 'Non prise en charge'}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination pagination={demandes} />
            </div>
            {ouverte && <PanneauDemande key={`${ouverte.genre}-${ouverte.id}`} demande={ouverte} statuts={statuts} equipe={equipe} onFermer={fermer} />}
        </LayoutPortail>
    );
}
