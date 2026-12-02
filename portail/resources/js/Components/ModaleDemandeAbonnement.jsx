import { useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { formaterAriary } from '../lib/format';
import { useTraduction } from '../lib/traduction';
import Icone from './Icone';
import IconeOutil from './IconeOutil';

export const TYPES_DEMANDE = {
    renouvellement: { libelle: 'Renouveler mon abonnement', aide: 'Prolonger votre offre actuelle pour une nouvelle période.' },
    ajout_outil: { libelle: 'Ajouter un outil', aide: 'Recevoir une proposition pour un outil qui n’est pas encore inclus.' },
    changement_offre: { libelle: 'Changer d’offre', aide: 'Passer à une autre offre du catalogue.' },
    utilisateurs_supplementaires: { libelle: 'Ajouter des utilisateurs', aide: 'Augmenter le nombre de comptes autorisés.' },
};

/** Formulaire de demande d'évolution d'abonnement (F-34), en panneau latéral. */
export default function ModaleDemandeAbonnement({ typeInitial, outilsNonSouscrits, offres, onFermer }) {
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        type: typeInitial ?? 'renouvellement',
        outil: '',
        offre: '',
        nombre_utilisateurs: 5,
        message: '',
    });
    const boutonFermer = useRef(null);
    const t = useTraduction();

    useEffect(() => {
        boutonFermer.current?.focus();
        const echap = (e) => e.key === 'Escape' && onFermer();
        document.addEventListener('keydown', echap);
        return () => document.removeEventListener('keydown', echap);
    }, [onFermer]);

    const envoyer = (e) => {
        e.preventDefault();
        post('/abonnements/demandes', { preserveScroll: true, onSuccess: onFermer });
    };

    const choisir = (champ, valeur) => {
        setData(champ, valeur);
        clearErrors();
    };

    const carteChoix = (actif) =>
        `flex w-full cursor-pointer items-center gap-3 rounded-carte border p-3 text-left ${actif ? 'border-primaire bg-primaire-clair/40' : 'border-bordure hover:bg-fond'}`;

    return (
        <div className="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="titre-demande">
            <div className="absolute inset-0 bg-encre/40" onClick={onFermer} />

            <form onSubmit={envoyer} noValidate className="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-white shadow-2xl">
                <div className="flex items-start justify-between gap-3 border-b border-bordure p-5">
                    <div>
                        <h2 id="titre-demande" className="text-lg font-bold text-encre">{t('Faire évoluer mon abonnement')}</h2>
                        <p className="mt-1 text-sm text-secondaire">{t('Un conseiller Tahiry vous recontacte sous 24 h ouvrées avec une proposition.')}</p>
                    </div>
                    <button ref={boutonFermer} type="button" onClick={onFermer} className="text-secondaire hover:text-encre" aria-label={t('Fermer')}>
                        <Icone nom="fermer" className="h-5 w-5" />
                    </button>
                </div>

                <div className="flex-1 space-y-6 overflow-y-auto p-5">
                    <fieldset>
                        <legend className="text-sm font-bold text-encre">{t('Votre demande')}</legend>
                        <div className="mt-3 space-y-2">
                            {Object.entries(TYPES_DEMANDE).map(([type, { libelle, aide }]) => (
                                <label key={type} className={carteChoix(data.type === type)}>
                                    <input type="radio" name="type" value={type} checked={data.type === type} onChange={() => choisir('type', type)} className="accent-primaire" />
                                    <span>
                                        <span className="block text-sm font-semibold text-encre">{t(libelle)}</span>
                                        <span className="block text-xs text-secondaire">{t(aide)}</span>
                                    </span>
                                </label>
                            ))}
                        </div>
                        {errors.type && <p className="mt-2 text-xs font-medium text-erreur">{errors.type}</p>}
                    </fieldset>

                    {data.type === 'ajout_outil' && (
                        <fieldset>
                            <legend className="text-sm font-bold text-encre">{t('Outil souhaité')}</legend>
                            {outilsNonSouscrits.length === 0 ? (
                                <p className="mt-3 rounded-carte bg-fond p-3 text-sm text-secondaire">{t('Tous les outils sont déjà inclus dans votre abonnement.')}</p>
                            ) : (
                                <div className="mt-3 space-y-2">
                                    {outilsNonSouscrits.map((o) => (
                                        <label key={o.code} className={carteChoix(data.outil === o.code)}>
                                            <input type="radio" name="outil" value={o.code} checked={data.outil === o.code} onChange={() => choisir('outil', o.code)} className="accent-primaire" />
                                            <IconeOutil code={o.sigle} couleur={o.couleur} taille={28} />
                                            <span className="flex-1 text-sm font-semibold text-encre">{o.nom}</span>
                                            {o.prixIndicatif && <span className="montant text-xs text-secondaire">{t('dès :prix / mois', { prix: formaterAriary(o.prixIndicatif) })}</span>}
                                        </label>
                                    ))}
                                </div>
                            )}
                            {errors.outil && <p className="mt-2 text-xs font-medium text-erreur">{errors.outil}</p>}
                        </fieldset>
                    )}

                    {data.type === 'changement_offre' && (
                        <fieldset>
                            <legend className="text-sm font-bold text-encre">{t('Offre souhaitée')}</legend>
                            <div className="mt-3 space-y-2">
                                {offres.filter((o) => !o.actuelle).map((o) => (
                                    <label key={o.code} className={carteChoix(data.offre === o.code)}>
                                        <input type="radio" name="offre" value={o.code} checked={data.offre === o.code} onChange={() => choisir('offre', o.code)} className="accent-primaire" />
                                        <span className="flex-1">
                                            <span className="flex justify-between gap-2">
                                                <span className="text-sm font-semibold text-encre">{o.nom}</span>
                                                <span className="montant text-xs font-semibold text-texte">{t(':prix / mois HT', { prix: formaterAriary(o.prixHt) })}</span>
                                            </span>
                                            <span className="block text-xs text-secondaire">
                                                {o.outils.join(', ')}
                                                {o.utilisateursMax ? ` · ${t('jusqu’à :n utilisateurs', { n: o.utilisateursMax })}` : ''}
                                            </span>
                                        </span>
                                    </label>
                                ))}
                            </div>
                            {errors.offre && <p className="mt-2 text-xs font-medium text-erreur">{errors.offre}</p>}
                        </fieldset>
                    )}

                    {data.type === 'utilisateurs_supplementaires' && (
                        <div>
                            <label htmlFor="nb-utilisateurs" className="block text-sm font-bold text-encre">{t("Nombre d'utilisateurs supplémentaires")}</label>
                            <input
                                id="nb-utilisateurs"
                                type="number"
                                min={1}
                                max={500}
                                value={data.nombre_utilisateurs}
                                onChange={(e) => choisir('nombre_utilisateurs', e.target.value)}
                                className="mt-2 h-10 w-32 rounded-champ border border-bordure px-3 text-sm text-encre focus:border-primaire focus:outline-none"
                            />
                            {errors.nombre_utilisateurs && <p className="mt-2 text-xs font-medium text-erreur">{errors.nombre_utilisateurs}</p>}
                        </div>
                    )}

                    <div>
                        <label htmlFor="message-demande" className="block text-sm font-bold text-encre">
                            {t('Précisions')} <span className="font-normal text-secondaire">{t('(facultatif)')}</span>
                        </label>
                        <textarea
                            id="message-demande"
                            rows={3}
                            maxLength={1000}
                            value={data.message}
                            onChange={(e) => setData('message', e.target.value)}
                            placeholder={t("Ex. : date souhaitée, nombre d'agences concernées…")}
                            className="mt-2 w-full rounded-champ border border-bordure px-3 py-2 text-sm text-encre placeholder:text-secondaire focus:border-primaire focus:outline-none"
                        />
                        {errors.message && <p className="mt-1 text-xs font-medium text-erreur">{errors.message}</p>}
                    </div>
                </div>

                <div className="flex gap-2 border-t border-bordure p-4">
                    <button type="submit" disabled={processing} className="flex-1 rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-60">
                        {processing ? t('Envoi…') : t('Envoyer la demande')}
                    </button>
                    <button type="button" onClick={onFermer} className="rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-encre hover:bg-fond">
                        {t('Annuler')}
                    </button>
                </div>
            </form>
        </div>
    );
}
