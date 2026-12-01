import { Head, Link, router } from '@inertiajs/react';
import { Fil, FormulaireReponse, STATUTS_SUPPORT, StatutSupport } from '../../../Components/support/Fil';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { formaterDate } from '../../../lib/format';
import { LIBELLES_ROLES_PORTAIL } from '../../../lib/roles';

const styleSaisie = 'h-10 w-full rounded-champ border border-bordure bg-white px-3 text-sm text-encre focus:border-primaire focus:outline-none';

/** Back-office : traitement d'une demande d'assistance. */
export default function TicketBackOffice({ ticket, messages, statuts, equipe, contraintesPiece }) {
    const maj = (donnees) => router.patch(`/admin/support/${ticket.id}`, donnees, { preserveScroll: true });
    const moi = equipe.find((m) => m.moi);

    return (
        <LayoutPortail espace="admin">
            <Head title={`${ticket.reference} · Support`} />
            <div className="mx-auto max-w-6xl">
                <Link href="/admin/support" className="text-sm font-semibold text-primaire">← Support</Link>

                <div className="mt-3 flex flex-wrap items-center gap-3">
                    {ticket.bloquant && <span className="rounded-full bg-erreur px-2 py-0.5 text-[10px] font-bold text-white">BLOQUANT</span>}
                    <h1 className="text-2xl font-bold break-words text-encre">{ticket.sujet}</h1>
                    <StatutSupport statut={ticket.statut} vueEquipe />
                </div>
                <p className="mt-1 text-sm text-secondaire">
                    {ticket.reference} · {ticket.libelleCategorie}{ticket.outil ? ` · ${ticket.outil}` : ''} · ouverte le {formaterDate(ticket.creeLe)}
                </p>

                <div className="mt-6 grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <Fil messages={messages} vueEquipe />
                        <FormulaireReponse adresse={`/admin/support/${ticket.id}/messages`} contraintes={contraintesPiece} vueEquipe placeholder="Votre réponse au client (envoyée aussi par e-mail)…" />
                    </div>

                    <aside className="space-y-4">
                        <section className="rounded-carte border border-bordure bg-white p-5 text-sm">
                            <h2 className="text-xs font-semibold text-secondaire">Client</h2>
                            <Link href={`/admin/organisations/${ticket.organisation.id}`} className="mt-1 block font-semibold text-primaire">{ticket.organisation.nom}</Link>
                            {ticket.demandeur ? (
                                <>
                                    <p className="mt-2 font-semibold text-encre">{ticket.demandeur.nom}</p>
                                    <p className="text-xs text-secondaire">{LIBELLES_ROLES_PORTAIL[ticket.demandeur.rolePortail] ?? ticket.demandeur.rolePortail}</p>
                                    <p className="mt-2 flex flex-col gap-1">
                                        <a href={`mailto:${ticket.demandeur.email}`} className="text-primaire hover:underline">{ticket.demandeur.email}</a>
                                        {ticket.demandeur.telephone && <a href={`tel:${ticket.demandeur.telephone.replace(/\s/g, '')}`} className="text-primaire hover:underline">{ticket.demandeur.telephone}</a>}
                                    </p>
                                </>
                            ) : (
                                <p className="mt-2 text-secondaire">Demandeur supprimé.</p>
                            )}
                        </section>

                        <section className="space-y-4 rounded-carte border border-bordure bg-white p-5">
                            <div>
                                <label htmlFor="ti-assignee" className="block text-xs font-semibold text-texte">Prise en charge</label>
                                <select id="ti-assignee" className={`mt-1 ${styleSaisie}`} value={ticket.assigneeId ?? ''} onChange={(e) => maj({ assignee_a: e.target.value || null })}>
                                    <option value="">Personne</option>
                                    {equipe.map((m) => (
                                        <option key={m.id} value={m.id}>{m.nom}{m.moi ? ' (moi)' : ''}</option>
                                    ))}
                                </select>
                                {moi && ticket.assigneeId !== moi.id && (
                                    <button type="button" onClick={() => maj({ assignee_a: moi.id })} className="mt-2 text-xs font-semibold text-primaire hover:underline">Je m’en occupe</button>
                                )}
                            </div>
                            <div>
                                <label htmlFor="ti-statut" className="block text-xs font-semibold text-texte">Statut</label>
                                <select id="ti-statut" className={`mt-1 ${styleSaisie}`} value={ticket.statut} onChange={(e) => maj({ statut: e.target.value })}>
                                    {statuts.map((s) => (
                                        <option key={s} value={s}>{{ ouvert: 'À traiter', attente_client: 'En attente du client' }[s] ?? STATUTS_SUPPORT[s]?.[0] ?? s}</option>
                                    ))}
                                </select>
                                <p className="mt-1 text-xs text-secondaire">Répondre au client passe la demande en « attente du client » ; sa réponse la remet « à traiter ».</p>
                            </div>
                        </section>
                    </aside>
                </div>
            </div>
        </LayoutPortail>
    );
}
