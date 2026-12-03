import { Head, Link, useForm } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import Icone from '../../Components/Icone';
import Pagination from '../../Components/Pagination';
import { ChampPiece, imageCollee, StatutSupport } from '../../Components/support/Fil';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { ilYa, suggererArticles } from '../../lib/format';
import { useTraduction } from '../../lib/traduction';

const styleSaisie = 'w-full rounded-champ border bg-white px-3 text-sm text-encre focus:outline-none';
const bordure = (e) => (e ? 'border-erreur' : 'border-bordure focus:border-primaire');

/** Coordonnées directes du support : WhatsApp en premier (canal le plus utilisé à Madagascar). */
export function Contacts({ contact }) {
    const t = useTraduction();
    return (
        <section className="rounded-carte border border-bordure bg-white p-5">
            <h2 className="text-sm font-bold text-encre">{t('Besoin d’une réponse rapide ?')}</h2>
            <div className="mt-3 space-y-2 text-sm">
                {contact.lienWhatsapp && (
                    <a href={contact.lienWhatsapp} target="_blank" rel="noopener" className="flex items-center gap-3 rounded-champ bg-[#25d366]/10 px-3 py-2.5 font-semibold text-[#128c4a] hover:bg-[#25d366]/20">
                        <span aria-hidden className="text-lg">💬</span>
                        <span>
                            WhatsApp
                            <span className="block text-xs font-normal">{contact.whatsapp}</span>
                        </span>
                    </a>
                )}
                <a href={`tel:${contact.telephone.replace(/\s/g, '')}`} className="flex items-center gap-3 rounded-champ px-3 py-2 text-texte hover:bg-fond">
                    <span aria-hidden className="text-lg">📞</span>
                    {contact.telephone}
                </a>
                <a href={`mailto:${contact.email}`} className="flex items-center gap-3 rounded-champ px-3 py-2 text-texte hover:bg-fond">
                    <span aria-hidden className="text-lg">✉️</span>
                    {contact.email}
                </a>
            </div>
            <p className="mt-3 text-xs text-secondaire">{contact.horaires}</p>
            {contact.fictif && <p className="mt-2 text-xs font-medium text-accent-fonce">{t('Coordonnées de démonstration.')}</p>}
        </section>
    );
}

function ModaleDemande({ categories, outils, contraintes, articles = [], onFermer }) {
    const t = useTraduction();
    const { data, setData, post, processing, errors, progress } = useForm({
        categorie: '',
        outil_id: '',
        sujet: '',
        description: '',
        bloquant: false,
        piece: null,
    });

    useEffect(() => {
        const echap = (e) => e.key === 'Escape' && onFermer();
        document.addEventListener('keydown', echap);
        return () => document.removeEventListener('keydown', echap);
    }, [onFermer]);

    return (
        <div className="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="titre-demande">
            <div className="absolute inset-0 bg-encre/40" onClick={onFermer} />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    post('/support', { forceFormData: true, transform: (d) => ({ ...d, outil_id: d.outil_id || null, bloquant: d.bloquant ? 1 : 0 }) });
                }}
                noValidate
                className="absolute inset-y-0 right-0 flex w-full max-w-lg flex-col bg-white shadow-2xl"
            >
                <div className="flex items-start justify-between gap-3 border-b border-bordure p-5">
                    <div>
                        <h2 id="titre-demande" className="text-lg font-bold text-encre">{t('Nouvelle demande d’assistance')}</h2>
                        <p className="mt-1 text-sm text-secondaire">{t('L’équipe Tahiry vous répond ici et par e-mail.')}</p>
                    </div>
                    <button type="button" onClick={onFermer} className="text-secondaire hover:text-encre" aria-label={t('Fermer')}>
                        <Icone nom="fermer" className="h-5 w-5" />
                    </button>
                </div>

                <div className="flex-1 space-y-5 overflow-y-auto p-5">
                    <fieldset>
                        <legend className="text-xs font-semibold text-texte">{t('Votre demande concerne')}</legend>
                        <div className="mt-2 grid gap-2 sm:grid-cols-2">
                            {Object.entries(categories).map(([code, libelle]) => (
                                <label key={code} className={`flex cursor-pointer items-center gap-2 rounded-champ border px-3 py-2 text-sm ${data.categorie === code ? 'border-primaire bg-primaire-clair/50 font-semibold text-primaire-fonce' : 'border-bordure text-texte hover:bg-fond'}`}>
                                    <input type="radio" name="categorie" value={code} checked={data.categorie === code} onChange={() => setData('categorie', code)} className="accent-primaire" />
                                    {libelle}
                                </label>
                            ))}
                        </div>
                        {errors.categorie && <p className="mt-1 text-xs font-medium text-erreur">{errors.categorie}</p>}
                    </fieldset>

                    {outils.length > 0 && (
                        <div>
                            <label htmlFor="su-outil" className="block text-xs font-semibold text-texte">{t('Outil concerné')} <span className="font-normal text-secondaire">{t('(facultatif)')}</span></label>
                            <select id="su-outil" className={`mt-1 h-10 ${styleSaisie} ${bordure(errors.outil_id)}`} value={data.outil_id} onChange={(e) => setData('outil_id', e.target.value)}>
                                <option value="">{t('Aucun en particulier / le portail')}</option>
                                {outils.map((o) => (
                                    <option key={o.id} value={o.id}>{o.nom}</option>
                                ))}
                            </select>
                        </div>
                    )}

                    <div>
                        <label htmlFor="su-sujet" className="block text-xs font-semibold text-texte">{t('Sujet')}</label>
                        <input id="su-sujet" className={`mt-1 h-10 ${styleSaisie} ${bordure(errors.sujet)}`} value={data.sujet} maxLength={150} onChange={(e) => setData('sujet', e.target.value)} placeholder={t('Ex. Impossible d’exporter la liste des impayés')} />
                        {errors.sujet && <p className="mt-1 text-xs font-medium text-erreur">{errors.sujet}</p>}
                        <SuggestionsAide articles={articles} recherche={data.sujet} />
                    </div>

                    <div>
                        <label htmlFor="su-description" className="block text-xs font-semibold text-texte">{t('Description')}</label>
                        <textarea
                            id="su-description"
                            rows={6}
                            className={`mt-1 py-2 ${styleSaisie} ${bordure(errors.description)}`}
                            value={data.description}
                            maxLength={5000}
                            onChange={(e) => setData('description', e.target.value)}
                            onPaste={(e) => {
                                const image = imageCollee(e);
                                if (image) {
                                    e.preventDefault();
                                    setData('piece', image);
                                }
                            }}
                            placeholder={t('Ce que vous faisiez, ce qui s’est passé, le message d’erreur éventuel…')}
                        />
                        {errors.description && <p className="mt-1 text-xs font-medium text-erreur">{errors.description}</p>}
                    </div>

                    <ChampPiece piece={data.piece} onChange={(f) => setData('piece', f)} erreur={errors.piece} contraintes={contraintes} id="su-piece" />

                    <label className="flex items-start gap-3 rounded-carte border border-bordure px-4 py-3 text-sm">
                        <input type="checkbox" className="mt-0.5" checked={data.bloquant} onChange={(e) => setData('bloquant', e.target.checked)} />
                        <span>
                            <strong className="text-encre">{t('Ce problème m’empêche de travailler')}</strong>
                            <span className="block text-xs text-secondaire">{t('Traité en priorité. Pour une urgence, appelez aussi sur WhatsApp.')}</span>
                        </span>
                    </label>
                </div>

                <div className="flex gap-2 border-t border-bordure p-4">
                    <button type="submit" disabled={processing} className="flex-1 rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-60">
                        {processing ? `${t('Envoi…')}${progress ? ` ${progress.percentage} %` : ''}` : t('Envoyer la demande')}
                    </button>
                    <button type="button" onClick={onFermer} className="rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-encre hover:bg-fond">
                        {t('Annuler')}
                    </button>
                </div>
            </form>
        </div>
    );
}

/** Assistance (F-41) : demandes de l'utilisateur (ou de toute l'organisation pour un administrateur). */
/** Articles d'aide qui répondent peut-être déjà à la question (F-42), proposés pendant la saisie du sujet. */
function SuggestionsAide({ articles, recherche }) {
    const t = useTraduction();
    const suggestions = suggererArticles(articles, recherche);
    if (suggestions.length === 0) return null;

    return (
        <div className="mt-2 rounded-champ border border-info/30 bg-info-clair/60 px-3 py-2.5" aria-live="polite">
            <p className="text-xs font-semibold text-info">{t('Ces articles répondent peut-être à votre question :')}</p>
            <ul className="mt-1 space-y-1">
                {suggestions.map((a) => (
                    <li key={a.slug}>
                        <a href={`/aide/${a.slug}`} target="_blank" rel="noopener" className="text-sm font-medium text-primaire hover:underline">{a.titre} ↗</a>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export default function Support({ tickets, voitTouteLOrganisation, contact, categories, outils, contraintesPiece, articles }) {
    const [nouvelle, setNouvelle] = useState(false);
    const fermer = useCallback(() => setNouvelle(false), []);
    const t = useTraduction();

    return (
        <LayoutPortail>
            <Head title={t('Support')} />
            <div className="mx-auto max-w-6xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">{t('Support')}</h1>
                        <p className="mt-1 text-sm text-secondaire">
                            {voitTouteLOrganisation ? t('Demandes d’assistance de votre organisation.') : t('Vos demandes d’assistance.')} {t('Réponse sous 24 h ouvrées.')}
                        </p>
                    </div>
                    <button type="button" onClick={() => setNouvelle(true)} className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce">
                        {t('+ Nouvelle demande')}
                    </button>
                </div>

                <div className="mt-6 grid gap-6 lg:grid-cols-3">
                    <div className="lg:col-span-2">
                        {tickets.data.length === 0 ? (
                            <div className="rounded-carte border border-dashed border-bordure p-8 text-center">
                                <p className="text-sm text-secondaire">{t('Aucune demande pour l’instant.')}</p>
                                <button type="button" onClick={() => setNouvelle(true)} className="mt-3 text-sm font-semibold text-primaire hover:underline">
                                    {t('Poser une question ou signaler un problème →')}
                                </button>
                            </div>
                        ) : (
                            <ul className="divide-y divide-bordure overflow-hidden rounded-carte border border-bordure bg-white">
                                {tickets.data.map((ticket) => (
                                    <li key={ticket.id}>
                                        <Link href={`/support/${ticket.id}`} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-fond">
                                            <span className="min-w-0">
                                                <span className="flex flex-wrap items-center gap-2">
                                                    <span className="font-semibold text-encre">{ticket.sujet}</span>
                                                    {ticket.bloquant && ticket.statut !== 'resolu' && <span className="text-xs font-bold text-erreur">{t('Bloquant')}</span>}
                                                </span>
                                                <span className="block text-xs text-secondaire">
                                                    {ticket.reference} · {ticket.libelleCategorie}{ticket.outil ? ` · ${ticket.outil}` : ''}
                                                    {voitTouteLOrganisation && ticket.auteur ? ` · ${ticket.auteur}` : ''} · {ilYa(ticket.dernierMessageLe, t.langue)}
                                                </span>
                                            </span>
                                            <StatutSupport statut={ticket.statut} />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <Pagination pagination={tickets} />
                    </div>
                    <Contacts contact={contact} />
                </div>
            </div>
            {nouvelle && <ModaleDemande categories={categories} outils={outils} contraintes={contraintesPiece} articles={articles} onFermer={fermer} />}
        </LayoutPortail>
    );
}
