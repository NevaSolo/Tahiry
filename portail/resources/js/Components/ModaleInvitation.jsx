import { useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import ChoixAcces, { erreurAcces } from './ChoixAcces';
import ChoixRolePortail from './ChoixRolePortail';
import { useTraduction } from '../lib/traduction';
import Icone from './Icone';

function Champ({ id, libelle, erreur, facultatif, ...props }) {
    const t = useTraduction();
    return (
        <div>
            <label htmlFor={id} className="block text-xs font-semibold text-texte">
                {libelle} {facultatif && <span className="font-normal text-secondaire">{t('(facultatif)')}</span>}
            </label>
            <input
                id={id}
                {...props}
                aria-invalid={erreur ? 'true' : undefined}
                className={`mt-1 h-10 w-full rounded-champ border px-3 text-sm text-encre focus:ring-1 focus:outline-none ${
                    erreur ? 'border-erreur focus:ring-erreur' : 'border-bordure focus:border-primaire focus:ring-primaire'
                }`}
            />
            {erreur && <p className="mt-1 text-xs font-medium text-erreur">{erreur}</p>}
        </div>
    );
}

/** Formulaire « Inviter un utilisateur » (F-21), en panneau latéral comme la modification. */
export default function ModaleInvitation({ outilsSouscrits, rolesPortail, agences, organisation, onFermer, adresse = '/invitations', roleInitial = 'utilisateur' }) {
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        prenom: '',
        nom: '',
        email: '',
        telephone: '',
        agence_id: agences.length === 1 ? agences[0].id : '',
        role_portail: roleInitial,
        acces: {},
    });
    const premierChamp = useRef(null);
    const t = useTraduction();

    useEffect(() => {
        premierChamp.current?.focus();
        const echap = (e) => e.key === 'Escape' && onFermer();
        document.addEventListener('keydown', echap);
        return () => document.removeEventListener('keydown', echap);
    }, [onFermer]);

    const envoyer = (e) => {
        e.preventDefault();
        post(adresse, {
            preserveScroll: true,
            onSuccess: onFermer,
            transform: (d) => ({ ...d, agence_id: d.agence_id || null, telephone: d.telephone || null }),
        });
    };

    const modifier = (champ) => (e) => {
        setData(champ, e.target.value);
        if (errors[champ]) clearErrors(champ);
    };

    return (
        <div className="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="titre-invitation">
            <div className="absolute inset-0 bg-encre/40" onClick={onFermer} />

            <form onSubmit={envoyer} noValidate className="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-white shadow-2xl">
                <div className="flex items-start justify-between gap-3 border-b border-bordure p-5">
                    <div>
                        <h2 id="titre-invitation" className="text-lg font-bold text-encre">{t('Inviter un utilisateur')}</h2>
                        <p className="mt-1 text-sm text-secondaire">{t('Un e-mail lui permettra de choisir son mot de passe (lien valable 72 h).')}</p>
                    </div>
                    <button type="button" onClick={onFermer} className="text-secondaire hover:text-encre" aria-label={t('Fermer')}>
                        <Icone nom="fermer" className="h-5 w-5" />
                    </button>
                </div>

                <div className="flex-1 space-y-7 overflow-y-auto p-5">
                    {/* Organisation d'arrivée : toujours celle de la personne qui invite */}
                    <div className="rounded-carte border border-bordure bg-fond px-4 py-3 text-sm">
                        <span className="text-secondaire">{t("La personne rejoindra l'organisation")} </span>
                        <strong className="text-encre">{organisation.nom}</strong>
                        {organisation.type === 'editeur' && (
                            <p className="mt-1 text-xs font-medium text-accent-fonce">
                                {t("Il s'agit de l'équipe de l'éditeur Tahiry. Pour un utilisateur d'une organisation cliente, l'invitation doit venir d'un administrateur de cette organisation.")}
                            </p>
                        )}
                    </div>

                    <fieldset className="space-y-4">
                        <legend className="text-sm font-bold text-encre">{t('Identité')}</legend>
                        <div className="grid grid-cols-2 gap-3">
                            <Champ id="inv-prenom" libelle={t('Prénom')} value={data.prenom} onChange={modifier('prenom')} erreur={errors.prenom} ref={premierChamp} autoComplete="off" />
                            <Champ id="inv-nom" libelle={t('Nom')} value={data.nom} onChange={modifier('nom')} erreur={errors.nom} autoComplete="off" />
                        </div>
                        <Champ id="inv-email" libelle={t('Adresse e-mail')} type="email" value={data.email} onChange={modifier('email')} erreur={errors.email} placeholder="nom@exemple.mg" autoComplete="off" />
                        <Champ id="inv-tel" libelle={t('Téléphone')} facultatif type="tel" value={data.telephone} onChange={modifier('telephone')} erreur={errors.telephone} placeholder="+261 34 00 000 00" />
                        {agences.length > 0 && (
                            <div>
                                <label htmlFor="inv-agence" className="block text-xs font-semibold text-texte">
                                    {t('Agence')} <span className="font-normal text-secondaire">{t('(facultatif)')}</span>
                                </label>
                                <select
                                    id="inv-agence"
                                    value={data.agence_id}
                                    onChange={modifier('agence_id')}
                                    className="mt-1 h-10 w-full rounded-champ border border-bordure bg-white px-3 text-sm text-encre focus:border-primaire focus:outline-none"
                                >
                                    <option value="">{t('Aucune')}</option>
                                    {agences.map((a) => (
                                        <option key={a.id} value={a.id}>{a.nom}</option>
                                    ))}
                                </select>
                                {errors.agence_id && <p className="mt-1 text-xs font-medium text-erreur">{errors.agence_id}</p>}
                            </div>
                        )}
                    </fieldset>

                    <ChoixRolePortail roles={rolesPortail} valeur={data.role_portail} onChange={(r) => setData('role_portail', r)} erreur={errors.role_portail} />

                    <ChoixAcces outilsSouscrits={outilsSouscrits} valeur={data.acces} onChange={(acces) => setData('acces', acces)} erreur={erreurAcces(errors)} prefixeId="inv-acces" />
                </div>

                <div className="flex gap-2 border-t border-bordure p-4">
                    <button
                        type="submit"
                        disabled={processing}
                        className="flex-1 rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-60"
                    >
                        {processing ? t('Envoi de l’invitation…') : t('Envoyer l’invitation')}
                    </button>
                    <button type="button" onClick={onFermer} className="rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-encre hover:bg-fond">
                        {t('Annuler')}
                    </button>
                </div>
            </form>
        </div>
    );
}
