import { Head, Link, router } from '@inertiajs/react';
import { confirmer } from '../../Components/Confirmation';
import { Fil, FormulaireReponse, StatutSupport } from '../../Components/support/Fil';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { formaterDate } from '../../lib/format';
import { useTraduction } from '../../lib/traduction';
import { Contacts } from './Index';

/** Demande d'assistance : fil d'échange avec l'équipe Tahiry. */
export default function DemandeSupport({ ticket, messages, contact, contraintesPiece }) {
    const resolue = ticket.statut === 'resolu';
    const t = useTraduction();

    return (
        <LayoutPortail>
            <Head title={`${ticket.reference} · ${t('Support')}`} />
            <div className="mx-auto max-w-6xl">
                <Link href="/support" className="text-sm font-semibold text-primaire">{t('← Support')}</Link>

                <div className="mt-3 flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-bold break-words text-encre">{ticket.sujet}</h1>
                            <StatutSupport statut={ticket.statut} />
                        </div>
                        <p className="mt-1 text-sm text-secondaire">
                            {ticket.reference} · {ticket.libelleCategorie}{ticket.outil ? ` · ${ticket.outil}` : ''} ·{' '}
                            {ticket.auteur ? t('ouverte le :date par :auteur', { date: formaterDate(ticket.creeLe), auteur: ticket.auteur }) : t('ouverte le :date', { date: formaterDate(ticket.creeLe) })}
                        </p>
                    </div>
                    {!resolue && (
                        <button
                            type="button"
                            onClick={async () => (await confirmer({ titre: t('Votre problème est réglé ?'), message: t('La demande sera close. Un nouveau message la rouvrira si le problème revient.'), libelle: t('Oui, c’est résolu') })) && router.post(`/support/${ticket.id}/resolu`, {}, { preserveScroll: true })}
                            className="rounded-champ border border-succes/40 px-4 py-2.5 text-sm font-semibold text-succes hover:bg-succes-clair"
                        >
                            {t('✓ Mon problème est résolu')}
                        </button>
                    )}
                </div>

                <div className="mt-6 grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <Fil messages={messages} />
                        {resolue && (
                            <p className="rounded-carte bg-succes-clair px-4 py-3 text-sm text-succes">
                                {ticket.resoluLe ? t('Demande résolue le :date.', { date: formaterDate(ticket.resoluLe) }) : t('Demande résolue.')} {t('Un nouveau message la rouvre.')}
                            </p>
                        )}
                        <FormulaireReponse
                            adresse={`/support/${ticket.id}/messages`}
                            contraintes={contraintesPiece}
                            placeholder={resolue ? t('Le problème revient ? Écrivez ici pour rouvrir la demande…') : t('Ajouter une précision, répondre à l’équipe…')}
                        />
                    </div>
                    <Contacts contact={contact} />
                </div>
            </div>
        </LayoutPortail>
    );
}
