import { router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { formaterDate, ilYa } from '../lib/format';
import { useTraduction } from '../lib/traduction';
import Badge from './Badge';
import ChoixAcces, { erreurAcces } from './ChoixAcces';
import ChoixRolePortail from './ChoixRolePortail';
import Icone from './Icone';

/** Bloc « Invitation » d'un compte au statut « invite » : état, renvoi, annulation. */
function BlocInvitation({ utilisateur, onFermer }) {
    const [erreur, setErreur] = useState(null);
    const [enCours, setEnCours] = useState(false);
    const [confirmation, setConfirmation] = useState(false);
    const invitation = utilisateur.invitation;
    const t = useTraduction();

    const agir = (methode, url) => {
        setEnCours(true);
        router[methode](url, {}, {
            preserveScroll: true,
            onSuccess: onFermer,
            onError: (e) => setErreur(e.invitation ?? t('Action impossible.')),
            onFinish: () => setEnCours(false),
        });
    };

    return (
        <section className="rounded-carte border border-avertissement/40 bg-avertissement-clair/40 p-4">
            <div className="flex items-center justify-between gap-3">
                <h3 className="text-sm font-bold text-encre">{t('Invitation')}</h3>
                <Badge type={invitation?.expiree ? 'erreur' : 'avertissement'}>{invitation?.expiree ? t('Expirée') : t('En attente')}</Badge>
            </div>
            {invitation && (
                <p className="mt-1 text-xs text-texte">
                    {t('Envoyée :quand', { quand: ilYa(invitation.envoyeeLe, t.langue) })}
                    {invitation.nombreEnvois > 1 ? ` ${t('(:n envois)', { n: invitation.nombreEnvois })}` : ''} ·{' '}
                    {invitation.expiree ? t('lien expiré le :date', { date: formaterDate(invitation.expireLe) }) : t("lien valable jusqu'au :date", { date: formaterDate(invitation.expireLe) })}
                </p>
            )}
            <p className="mt-1 text-xs text-secondaire">
                {t('La personne reçoit un e-mail pour choisir son mot de passe. Son compte devient actif à sa première connexion.')}
            </p>
            {erreur && <p className="mt-2 text-xs font-medium text-erreur">{erreur}</p>}

            <div className="mt-3 flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    disabled={enCours}
                    onClick={() => agir('post', `/utilisateurs/${utilisateur.id}/invitation/renvoyer`)}
                    className="rounded-champ border border-primaire bg-white px-3 py-1.5 text-sm font-semibold text-primaire hover:bg-primaire-clair disabled:opacity-60"
                >
                    {t("Renvoyer l'invitation")}
                </button>
                {confirmation ? (
                    <>
                        <button
                            type="button"
                            disabled={enCours}
                            onClick={() => agir('delete', `/utilisateurs/${utilisateur.id}/invitation`)}
                            className="rounded-champ bg-erreur px-3 py-1.5 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            {t('Oui, annuler')}
                        </button>
                        <button type="button" onClick={() => setConfirmation(false)} className="px-2 text-sm font-semibold text-secondaire">
                            {t('Non')}
                        </button>
                    </>
                ) : (
                    <button type="button" onClick={() => setConfirmation(true)} className="px-2 py-1.5 text-sm font-semibold text-erreur">
                        {t("Annuler l'invitation")}
                    </button>
                )}
            </div>
        </section>
    );
}

/** Bloc « Double authentification » : état (chargé à l'ouverture) et réinitialisation par l'administrateur. */
function BlocDeuxFacteurs({ utilisateur, onFermer }) {
    const [etat, setEtat] = useState(null);
    const t = useTraduction();
    const [erreur, setErreur] = useState(null);
    const [confirmation, setConfirmation] = useState(false);

    useEffect(() => {
        let actif = true;
        window.axios
            .get(`/utilisateurs/${utilisateur.id}/double-authentification`)
            .then((r) => actif && setEtat(r.data))
            .catch(() => actif && setErreur(t('État indisponible (service de connexion injoignable).')));
        return () => {
            actif = false;
        };
    }, [utilisateur.id]);

    const reinitialiser = () =>
        router.delete(`/utilisateurs/${utilisateur.id}/double-authentification`, {
            preserveScroll: true,
            onSuccess: onFermer,
            onError: (e) => setErreur(e.double_authentification ?? t('Action impossible.')),
        });

    return (
        <section className="rounded-carte border border-bordure p-4">
            <div className="flex items-center justify-between gap-3">
                <h3 className="text-sm font-bold text-encre">{t('Double authentification')}</h3>
                {etat && <Badge type={etat.active ? 'succes' : 'neutre'}>{etat.active ? t('Activée') : t('Non activée')}</Badge>}
            </div>
            {!etat && !erreur && <p className="mt-1 text-xs text-secondaire">{t('Chargement…')}</p>}
            {erreur && <p className="mt-1 text-xs text-erreur">{erreur}</p>}
            {etat && (
                <>
                    <p className="mt-1 text-xs text-secondaire">
                        {!etat.disponible
                            ? t('Ce compte ne s’est encore jamais connecté.')
                            : etat.obligatoire
                              ? t('Obligatoire pour ce rôle. En cas de téléphone perdu, réinitialisez-la : une nouvelle configuration sera demandée à la prochaine connexion.')
                              : t('Facultative pour ce rôle.')}
                    </p>
                    {etat.active &&
                        (confirmation ? (
                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                <span className="text-xs font-semibold text-erreur">{t('Réinitialiser la double authentification ?')}</span>
                                <button type="button" onClick={reinitialiser} className="rounded-champ bg-erreur px-3 py-1.5 text-sm font-semibold text-white">
                                    {t('Oui, réinitialiser')}
                                </button>
                                <button type="button" onClick={() => setConfirmation(false)} className="px-2 text-sm font-semibold text-secondaire">
                                    {t('Annuler')}
                                </button>
                            </div>
                        ) : (
                            <button
                                type="button"
                                onClick={() => setConfirmation(true)}
                                className="mt-3 rounded-champ border border-bordure px-3 py-1.5 text-sm font-semibold text-encre hover:bg-fond"
                            >
                                {t('Réinitialiser (téléphone perdu)')}
                            </button>
                        ))}
                </>
            )}
        </section>
    );
}

/** Bloc « Statut du compte » : désactivation (avec confirmation) ou réactivation. */
function BlocStatut({ utilisateur, onFermer }) {
    const [confirmation, setConfirmation] = useState(false);
    const [erreur, setErreur] = useState(null);
    const [enCours, setEnCours] = useState(false);
    const desactive = utilisateur.statut === 'desactive';
    const t = useTraduction();

    const changer = (action) => {
        setEnCours(true);
        router.post(`/utilisateurs/${utilisateur.id}/${action}`, {}, {
            preserveScroll: true,
            onSuccess: onFermer,
            onError: (e) => setErreur(e.statut ?? t('Action impossible.')),
            onFinish: () => setEnCours(false),
        });
    };

    return (
        <section className="rounded-carte border border-bordure p-4">
            <div className="flex items-center justify-between gap-3">
                <h3 className="text-sm font-bold text-encre">{t('Statut du compte')}</h3>
                <Badge type={desactive ? 'neutre' : 'succes'}>{desactive ? t('Désactivé') : t('Actif')}</Badge>
            </div>
            <p className="mt-1 text-xs text-secondaire">
                {desactive
                    ? t('Le compte ne peut plus se connecter. Ses accès sont conservés et reviennent à la réactivation.')
                    : t('Désactiver coupe immédiatement l’accès au portail et à tous les outils. Les accès sont conservés.')}
            </p>
            {erreur && <p className="mt-2 text-xs font-medium text-erreur">{erreur}</p>}

            {desactive ? (
                <button
                    type="button"
                    disabled={enCours}
                    onClick={() => changer('reactiver')}
                    className="mt-3 rounded-champ border border-primaire px-3 py-1.5 text-sm font-semibold text-primaire hover:bg-primaire-clair disabled:opacity-60"
                >
                    {t('Réactiver le compte')}
                </button>
            ) : confirmation ? (
                <div className="mt-3 flex flex-wrap items-center gap-2">
                    <span className="text-xs font-semibold text-erreur">{t('Confirmer la désactivation ?')}</span>
                    <button type="button" disabled={enCours} onClick={() => changer('desactiver')} className="rounded-champ bg-erreur px-3 py-1.5 text-sm font-semibold text-white disabled:opacity-60">
                        {t('Oui, désactiver')}
                    </button>
                    <button type="button" onClick={() => setConfirmation(false)} className="px-2 py-1.5 text-sm font-semibold text-secondaire">
                        {t('Annuler')}
                    </button>
                </div>
            ) : (
                <button
                    type="button"
                    onClick={() => setConfirmation(true)}
                    className="mt-3 rounded-champ border border-erreur px-3 py-1.5 text-sm font-semibold text-erreur hover:bg-erreur-clair"
                >
                    {t('Désactiver le compte')}
                </button>
            )}
        </section>
    );
}

/**
 * Panneau latéral « Modifier l'utilisateur » : rôle portail, accès par outil, invitation ou statut du compte.
 */
export default function PanneauUtilisateur({ utilisateur, outilsSouscrits, rolesPortail, onFermer }) {
    const accesInitiaux = Object.fromEntries(utilisateur.acces.filter((a) => outilsSouscrits.some((o) => o.code === a.code)).map((a) => [a.code, a.role]));

    const { data, setData, patch, processing, errors, isDirty, clearErrors } = useForm({
        role_portail: utilisateur.rolePortail,
        acces: accesInitiaux,
    });
    const boutonFermer = useRef(null);
    const t = useTraduction();

    useEffect(() => {
        boutonFermer.current?.focus();
        const echap = (e) => e.key === 'Escape' && onFermer();
        document.addEventListener('keydown', echap);
        return () => document.removeEventListener('keydown', echap);
    }, [onFermer]);

    const enregistrer = (e) => {
        e.preventDefault();
        patch(`/utilisateurs/${utilisateur.id}`, { preserveScroll: true, onSuccess: onFermer });
    };

    return (
        <div className="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="titre-panneau">
            <div className="absolute inset-0 bg-encre/40" onClick={onFermer} />

            <form onSubmit={enregistrer} className="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-white shadow-2xl">
                <div className="flex items-start gap-3 border-b border-bordure p-5">
                    <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-primaire-clair text-sm font-bold text-primaire-fonce">
                        {utilisateur.initiales}
                    </span>
                    <div className="min-w-0 flex-1">
                        <h2 id="titre-panneau" className="truncate text-lg font-bold text-encre">{utilisateur.nomComplet}</h2>
                        <p className="truncate text-sm text-secondaire">{utilisateur.email}</p>
                        <p className="mt-1 text-xs text-secondaire">
                            {utilisateur.agence ? `${utilisateur.agence} · ` : ''}
                            {utilisateur.derniereConnexion ? t('Dernière connexion :quand', { quand: ilYa(utilisateur.derniereConnexion, t.langue) }) : t('Jamais connecté')}
                        </p>
                    </div>
                    <button ref={boutonFermer} type="button" onClick={onFermer} className="text-secondaire hover:text-encre" aria-label={t('Fermer')}>
                        <Icone nom="fermer" className="h-5 w-5" />
                    </button>
                </div>

                <div className="flex-1 space-y-7 overflow-y-auto p-5">
                    {utilisateur.statut === 'invite' && <BlocInvitation utilisateur={utilisateur} onFermer={onFermer} />}

                    <ChoixRolePortail roles={rolesPortail} valeur={data.role_portail} onChange={(r) => setData('role_portail', r)} erreur={errors.role_portail} />

                    <ChoixAcces
                        outilsSouscrits={outilsSouscrits}
                        valeur={data.acces}
                        onChange={(acces) => {
                            setData('acces', acces);
                            clearErrors();
                        }}
                        erreur={erreurAcces(errors)}
                    />

                    {utilisateur.statut !== 'invite' && !utilisateur.estMoi && <BlocDeuxFacteurs utilisateur={utilisateur} onFermer={onFermer} />}

                    {!utilisateur.estMoi && utilisateur.statut !== 'invite' && <BlocStatut utilisateur={utilisateur} onFermer={onFermer} />}
                </div>

                <div className="flex gap-2 border-t border-bordure p-4">
                    <button
                        type="submit"
                        disabled={processing || !isDirty}
                        className="flex-1 rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-50"
                    >
                        {processing ? t('Enregistrement…') : t('Enregistrer')}
                    </button>
                    <button type="button" onClick={onFermer} className="rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-encre hover:bg-fond">
                        {t('Annuler')}
                    </button>
                </div>
            </form>
        </div>
    );
}
