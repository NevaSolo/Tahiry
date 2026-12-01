import { Head, Link, router } from '@inertiajs/react';
import Pagination from '../../../Components/Pagination';
import { StatutSupport } from '../../../Components/support/Fil';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { ilYa } from '../../../lib/format';

const styleFiltre = 'h-10 rounded-champ border border-bordure bg-white px-3 text-sm text-encre focus:border-primaire focus:outline-none';

function Total({ libelle, valeur, alerte }) {
    return (
        <div className={`rounded-carte border p-4 ${alerte ? 'border-erreur/30 bg-erreur-clair/40' : 'border-bordure bg-white'}`}>
            <p className="text-xs text-secondaire">{libelle}</p>
            <p className={`mt-1 text-xl font-bold ${alerte ? 'text-erreur' : 'text-encre'}`}>{valeur}</p>
        </div>
    );
}

/** Back-office : file des demandes d'assistance (F-41). */
export default function SupportBackOffice({ tickets, filtres, compteurs, organisations, equipe }) {
    const filtrer = (changements) => {
        const p = Object.fromEntries(Object.entries({ ...filtres, ...changements }).filter(([, v]) => v));
        router.get('/admin/support', p, { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <LayoutPortail espace="admin">
            <Head title="Support" />
            <div className="mx-auto max-w-6xl">
                <h1 className="text-2xl font-bold text-encre">Support</h1>
                <p className="mt-1 text-sm text-secondaire">Demandes d’assistance des clients : bloquantes et plus anciennes en premier. Engagement : réponse sous 24 h ouvrées.</p>

                <div className="mt-6 grid gap-3 sm:grid-cols-3">
                    <Total libelle="À traiter (attendent une réponse)" valeur={compteurs.ouverts} alerte={compteurs.ouverts > 0} />
                    <Total libelle="Bloquantes en cours" valeur={compteurs.bloquants} alerte={compteurs.bloquants > 0} />
                    <Total libelle="En attente du client" valeur={compteurs.enAttenteClient} />
                </div>

                <div className="mt-6 flex flex-wrap gap-2">
                    <select value={filtres.statut} onChange={(e) => filtrer({ statut: e.target.value })} className={styleFiltre} aria-label="Statut">
                        <option value="a_traiter">À traiter</option>
                        <option value="attente_client">En attente du client</option>
                        <option value="resolu">Résolues</option>
                        <option value="tous">Toutes</option>
                    </select>
                    <select value={filtres.assignee ?? ''} onChange={(e) => filtrer({ assignee: e.target.value })} className={styleFiltre} aria-label="Prise en charge">
                        <option value="">Toute l’équipe</option>
                        <option value="moi">Mes demandes</option>
                        <option value="personne">Non prises en charge</option>
                        {equipe.filter((m) => !m.moi).map((m) => (
                            <option key={m.id} value={m.id}>{m.nom}</option>
                        ))}
                    </select>
                    {organisations.length > 0 && (
                        <select value={filtres.organisation ?? ''} onChange={(e) => filtrer({ organisation: e.target.value })} className={styleFiltre} aria-label="Organisation">
                            <option value="">Toutes les organisations</option>
                            {organisations.map((o) => (
                                <option key={o.id} value={o.id}>{o.nom}</option>
                            ))}
                        </select>
                    )}
                </div>

                <p className="mt-4 mb-3 text-sm text-secondaire">{tickets.total} demande(s)</p>
                {tickets.data.length === 0 ? (
                    <p className="rounded-carte border border-dashed border-bordure p-8 text-center text-sm text-secondaire">Aucune demande pour ces critères.</p>
                ) : (
                    <ul className="divide-y divide-bordure overflow-hidden rounded-carte border border-bordure bg-white">
                        {tickets.data.map((t) => (
                            <li key={t.id}>
                                <Link href={`/admin/support/${t.id}`} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-fond">
                                    <span className="min-w-0">
                                        <span className="flex flex-wrap items-center gap-2">
                                            {t.bloquant && t.statut !== 'resolu' && <span className="rounded-full bg-erreur px-2 py-0.5 text-[10px] font-bold text-white">BLOQUANT</span>}
                                            <span className="font-semibold text-encre">{t.organisation.nom}</span>
                                            <span className="text-texte">{t.sujet}</span>
                                        </span>
                                        <span className="block text-xs text-secondaire">
                                            {t.reference} · {t.libelleCategorie}{t.outil ? ` · ${t.outil}` : ''} · {t.auteur ?? 'Demandeur supprimé'} · dernier message {ilYa(t.dernierMessageLe)}
                                        </span>
                                    </span>
                                    <span className="flex items-center gap-3">
                                        <span className={`text-xs ${t.assignee ? 'text-texte' : 'font-semibold text-accent-fonce'}`}>{t.assignee ?? 'Non prise en charge'}</span>
                                        <StatutSupport statut={t.statut} vueEquipe />
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination pagination={tickets} />
            </div>
        </LayoutPortail>
    );
}
