import { useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { formaterAriary } from '../lib/format';
import { useTraduction } from '../lib/traduction';
import Badge from './Badge';
import Icone from './Icone';
import IconeOutil from './IconeOutil';

/**
 * Fiche d'un outil non souscrit ou non attribué (maquette 3), en fenêtre modale.
 */
export default function FicheOutil({ outil, onFermer }) {
    const { data, setData, post, processing, errors } = useForm({ message: '' });
    const boutonFermer = useRef(null);
    const t = useTraduction();

    useEffect(() => {
        boutonFermer.current?.focus();
        const echap = (e) => e.key === 'Escape' && onFermer();
        document.addEventListener('keydown', echap);
        return () => document.removeEventListener('keydown', echap);
    }, [onFermer]);

    const demanderDemo = (e) => {
        e.preventDefault();
        post(`/outils/${outil.code}/demande-demo`, { preserveScroll: true, onSuccess: onFermer });
    };

    const nonSouscrit = outil.etat === 'non_souscrit';

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="titre-fiche">
            <div className="absolute inset-0 bg-encre/55" onClick={onFermer} />

            <div className="relative w-full max-w-lg rounded-modale bg-white p-6 shadow-2xl">
                <button ref={boutonFermer} type="button" onClick={onFermer} className="absolute top-4 right-4 text-secondaire hover:text-encre" aria-label={t('Fermer')}>
                    <Icone nom="fermer" className="h-5 w-5" />
                </button>

                <div className="flex items-center gap-4">
                    <IconeOutil code={outil.sigle} couleur={outil.couleur} taille={52} />
                    <div>
                        <h2 id="titre-fiche" className="text-xl font-bold text-encre">{outil.nom}</h2>
                        <div className="mt-1">
                            {nonSouscrit ? <Badge>{t('Non inclus dans votre abonnement')}</Badge> : <Badge>{t('Accès non attribué')}</Badge>}
                        </div>
                    </div>
                </div>

                <p className="mt-5 text-sm leading-relaxed text-texte">{outil.presentation ?? outil.description}</p>

                {nonSouscrit ? (
                    <form onSubmit={demanderDemo}>
                        {outil.prixIndicatif && (
                            <div className="mt-5 flex items-end justify-between rounded-carte bg-fond px-4 py-3">
                                <div>
                                    <p className="text-xs text-secondaire">{t('À partir de')}</p>
                                    <p className="montant text-lg font-bold text-encre">{t(':prix / mois HT', { prix: formaterAriary(outil.prixIndicatif) })}</p>
                                </div>
                                <p className="text-xs font-semibold text-primaire">{t('Essai pilote 30 jours')}</p>
                            </div>
                        )}

                        <label htmlFor="message-demo" className="mt-5 block text-xs font-semibold text-texte">
                            {t('Votre besoin (facultatif)')}
                        </label>
                        <textarea
                            id="message-demo"
                            rows={3}
                            value={data.message}
                            onChange={(e) => setData('message', e.target.value)}
                            maxLength={1000}
                            placeholder={t("Ex. : nombre d'agents concernés, date souhaitée…")}
                            className="mt-1 w-full rounded-champ border border-bordure px-3 py-2 text-sm text-encre placeholder:text-secondaire focus:border-primaire focus:ring-1 focus:ring-primaire focus:outline-none"
                        />
                        {errors.message && <p className="mt-1 text-xs text-erreur">{errors.message}</p>}

                        <div className="mt-5 flex flex-col gap-2 sm:flex-row">
                            <button
                                type="submit"
                                disabled={processing}
                                className="flex-1 rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-60"
                            >
                                {processing ? t('Envoi…') : t('Demander une démo')}
                            </button>
                            <button type="button" onClick={onFermer} className="flex-1 rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-encre hover:bg-fond">
                                {t('Plus tard')}
                            </button>
                        </div>
                        <p className="mt-3 text-center text-xs text-secondaire">{t('Un conseiller vous recontacte sous 24 h ouvrées.')}</p>
                    </form>
                ) : (
                    <div className="mt-5 rounded-carte bg-accent-clair px-4 py-3 text-sm text-accent-fonce">
                        {t('Votre organisation dispose de cet outil, mais il ne vous a pas encore été attribué.')}{' '}
                        {t("Demandez l'accès à l'administrateur de votre organisation.")}
                    </div>
                )}
            </div>
        </div>
    );
}
