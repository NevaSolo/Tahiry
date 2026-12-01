import { Head, Link, router, useForm } from '@inertiajs/react';
import { confirmer } from '../../../Components/Confirmation';
import { useCallback, useState } from 'react';
import Badge from '../../../Components/Badge';
import FacturesAdmin from '../../../Components/admin/FacturesAdmin';
import Modale, { Champ, styleSaisie } from '../../../Components/admin/Modale';
import ModaleAbonnement from '../../../Components/admin/ModaleAbonnement';
import ModaleInvitation from '../../../Components/ModaleInvitation';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { formaterAriary, formaterDate, ilYa } from '../../../lib/format';
import { LIBELLES_ROLES_PORTAIL, LIBELLES_STATUTS } from '../../../lib/roles';
import { ChampTexte, LIBELLES_TYPES } from './Index';

const ETATS_ABONNEMENT = {
    en_cours: ['En cours', 'succes'],
    a_venir: ['À venir', 'info'],
    expire: ['Expiré', 'neutre'],
    suspendu: ['Suspendu', 'erreur'],
    resilie: ['Résilié', 'neutre'],
};
const TYPES_STATUT_UTILISATEUR = { actif: 'succes', invite: 'accent', desactive: 'neutre' };

function Carte({ titre, action, children }) {
    return (
        <section className="rounded-carte border border-bordure bg-white">
            <div className="flex items-center justify-between gap-3 border-b border-bordure px-5 py-3">
                <h2 className="text-sm font-bold text-encre">{titre}</h2>
                {action}
            </div>
            <div className="p-5">{children}</div>
        </section>
    );
}

function ModaleSuspensionAbonnement({ abonnement, onFermer }) {
    const { data, setData, post, processing, errors } = useForm({ motif: '' });
    return (
        <Modale
            titre={`Suspendre l’abonnement ${abonnement.offre} ?`}
            sousTitre="Les outils se ferment aussitôt pour toute l’organisation (le portail reste accessible). Réactivable à tout moment."
            onFermer={onFermer}
            onValider={() => post(`/admin/abonnements/${abonnement.id}/suspendre`, { preserveScroll: true, onSuccess: onFermer })}
            libelleValider="Suspendre"
            enCours={processing}
            danger
        >
            <Champ id="su-motif" libelle="Motif" erreur={errors.motif}>
                <input id="su-motif" className={styleSaisie} value={data.motif} onChange={(e) => setData('motif', e.target.value)} placeholder="Ex. impayé de la facture FAC-2026-0011" maxLength={255} />
            </Champ>
        </Modale>
    );
}

function ActionsAbonnement({ a, onSuspendre }) {
    const poster = async (action, confirmation) => (await confirmer(confirmation)) && router.post(`/admin/abonnements/${a.id}/${action}`, {}, { preserveScroll: true });
    const bouton = 'rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold hover:bg-fond';
    const ouvert = a.etat === 'en_cours' || a.etat === 'a_venir';

    return (
        <span className="flex flex-wrap justify-end gap-1.5">
            {a.statut === 'actif' && ouvert && (
                <button type="button" onClick={() => onSuspendre(a)} className={`${bouton} text-erreur`}>Suspendre…</button>
            )}
            {a.statut === 'suspendu' && (
                <button type="button" onClick={() => poster('reactiver', { titre: `Réactiver l’abonnement ${a.offre} ?`, message: 'Les outils de l’offre se rouvrent aussitôt pour toute l’organisation.', libelle: 'Réactiver' })} className={`${bouton} text-primaire`}>Réactiver</button>
            )}
            {(a.statut === 'actif' || a.statut === 'suspendu') && a.factures === 0 && (
                <button type="button" onClick={() => poster('annuler', { titre: `Annuler l’abonnement ${a.offre} ?`, message: 'À utiliser pour un abonnement saisi par erreur : il n’a aucune facture. Il restera visible dans l’historique avec la mention « annulé ».', libelle: 'Annuler l’abonnement', danger: true })} className={`${bouton} text-secondaire`}>Annuler</button>
            )}
        </span>
    );
}

function FormulaireInformations({ organisation, types }) {
    const { data, setData, patch, processing, errors, isDirty } = useForm({
        nom: organisation.nom,
        type: organisation.type,
        nif: organisation.nif ?? '',
        stat: organisation.stat ?? '',
        adresse: organisation.adresse ?? '',
        telephone: organisation.telephone ?? '',
        email: organisation.email ?? '',
    });
    const editeur = organisation.type === 'editeur';

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                patch(`/admin/organisations/${organisation.id}`, { preserveScroll: true });
            }}
            noValidate
            className="space-y-4"
        >
            <ChampTexte id="fo-nom" libelle="Nom" value={data.nom} erreur={errors.nom} onChange={(e) => setData('nom', e.target.value)} />
            <div className="grid gap-3 sm:grid-cols-2">
                <div>
                    <p className="block text-xs font-semibold text-texte">Code</p>
                    <p className="mt-1 flex h-10 items-center rounded-champ bg-fond px-3 font-mono text-sm text-secondaire" title="Le code ne peut plus être modifié">{organisation.code}</p>
                </div>
                <div>
                    <label htmlFor="fo-type" className="block text-xs font-semibold text-texte">Type</label>
                    <select id="fo-type" value={data.type} disabled={editeur} onChange={(e) => setData('type', e.target.value)} className="mt-1 h-10 w-full rounded-champ border border-bordure bg-white px-3 text-sm text-encre disabled:bg-fond">
                        {types.filter((t) => editeur || t !== 'editeur').map((t) => (
                            <option key={t} value={t}>{LIBELLES_TYPES[t]}</option>
                        ))}
                    </select>
                    {errors.type && <p className="mt-1 text-xs font-medium text-erreur">{errors.type}</p>}
                </div>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                <ChampTexte id="fo-nif" libelle="NIF" value={data.nif} erreur={errors.nif} onChange={(e) => setData('nif', e.target.value)} />
                <ChampTexte id="fo-stat" libelle="STAT" value={data.stat} erreur={errors.stat} onChange={(e) => setData('stat', e.target.value)} />
            </div>
            <ChampTexte id="fo-adresse" libelle="Adresse" value={data.adresse} erreur={errors.adresse} onChange={(e) => setData('adresse', e.target.value)} />
            <div className="grid gap-3 sm:grid-cols-2">
                <ChampTexte id="fo-tel" libelle="Téléphone" value={data.telephone} erreur={errors.telephone} onChange={(e) => setData('telephone', e.target.value)} />
                <ChampTexte id="fo-email" libelle="E-mail" type="email" value={data.email} erreur={errors.email} onChange={(e) => setData('email', e.target.value)} />
            </div>
            {!editeur && (
                <button type="submit" disabled={processing || !isDirty} className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-50">
                    {processing ? 'Enregistrement…' : 'Enregistrer'}
                </button>
            )}
        </form>
    );
}

/** Fiche d'une organisation dans le back-office (F-60). */
export default function FicheOrganisation({ organisation, abonnement, historique, utilisateurs, synthese, outilsSouscrits, agences, rolesPortail, types, factures, offres, durees, prochainDebut, moyensPaiement, aTraiter }) {
    const [invitation, setInvitation] = useState(false);
    const [modaleAbonnement, setModaleAbonnement] = useState(Boolean(aTraiter));
    const [suspension, setSuspension] = useState(null);
    const fermer = useCallback(() => setInvitation(false), []);
    const fermerAbonnement = useCallback(() => setModaleAbonnement(false), []);
    const fermerSuspension = useCallback(() => setSuspension(null), []);
    const courant = historique.find((a) => a.statut === 'actif' && a.etat === 'en_cours');
    const suspendue = organisation.statut === 'suspendu';
    const editeur = organisation.type === 'editeur';
    const actifs = utilisateurs.filter((u) => u.statut === 'actif').length;

    const basculerStatut = async () => {
        const confirmation = suspendue
            ? { titre: `Réactiver « ${organisation.nom} » ?`, message: 'Ses utilisateurs retrouvent l’accès au portail et aux outils.', libelle: 'Réactiver' }
            : { titre: `Suspendre « ${organisation.nom} » ?`, message: 'Ses utilisateurs perdent immédiatement l’accès au portail et aux outils. Les données sont conservées et la suspension se lève à tout moment.', libelle: 'Suspendre l’organisation', danger: true };
        if (await confirmer(confirmation)) {
            router.post(`/admin/organisations/${organisation.id}/${suspendue ? 'reactiver' : 'suspendre'}`, {}, { preserveScroll: true });
        }
    };

    return (
        <LayoutPortail espace="admin">
            <Head title={organisation.nom} />
            <div className="mx-auto max-w-6xl">
                <Link href="/admin/organisations" className="text-sm font-semibold text-primaire">← Organisations</Link>

                <div className="mt-3 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-bold text-encre">{organisation.nom}</h1>
                            <Badge type={suspendue ? 'erreur' : 'succes'}>{suspendue ? 'Suspendue' : 'Active'}</Badge>
                        </div>
                        <p className="mt-1 text-sm text-secondaire">
                            {LIBELLES_TYPES[organisation.type]} · code <span className="font-mono">{organisation.code}</span>
                            {organisation.creeLe && <> · cliente depuis le {formaterDate(organisation.creeLe)}</>}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <button type="button" onClick={() => setInvitation(true)} disabled={suspendue} className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-50">
                            Inviter un utilisateur
                        </button>
                        {!editeur && (
                            <button
                                type="button"
                                onClick={basculerStatut}
                                className={`rounded-champ border px-4 py-2.5 text-sm font-semibold ${suspendue ? 'border-bordure text-encre hover:bg-fond' : 'border-erreur/40 text-erreur hover:bg-erreur-clair'}`}
                            >
                                {suspendue ? 'Réactiver' : 'Suspendre'}
                            </button>
                        )}
                    </div>
                </div>

                {suspendue && (
                    <p className="mt-4 rounded-carte border-l-4 border-erreur bg-erreur-clair px-4 py-3 text-sm font-medium text-erreur">
                        Organisation suspendue : ses utilisateurs ne peuvent plus se connecter au portail ni ouvrir les outils.
                    </p>
                )}

                {/* Synthèse */}
                <div className="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-carte border border-bordure bg-white p-4">
                        <p className="text-xs text-secondaire">Abonnement</p>
                        {abonnement ? (
                            <>
                                <p className="mt-1 text-lg font-bold text-encre">{abonnement.offre}</p>
                                <p className={`text-xs ${abonnement.joursRestants <= 30 ? 'font-semibold text-accent-fonce' : 'text-secondaire'}`}>
                                    jusqu'au {formaterDate(abonnement.finLe)}
                                </p>
                            </>
                        ) : (
                            <p className="mt-1 text-lg font-bold text-secondaire">Aucun</p>
                        )}
                    </div>
                    <div className="rounded-carte border border-bordure bg-white p-4">
                        <p className="text-xs text-secondaire">Utilisateurs actifs</p>
                        <p className="mt-1 text-lg font-bold text-encre">
                            {actifs}
                            {abonnement?.utilisateursMax ? <span className="text-sm font-normal text-secondaire"> / {abonnement.utilisateursMax}</span> : null}
                        </p>
                    </div>
                    <div className="rounded-carte border border-bordure bg-white p-4">
                        <p className="text-xs text-secondaire">Factures à régler</p>
                        <p className="montant mt-1 text-lg font-bold text-encre">{formaterAriary(synthese.aReglerTtc)}</p>
                        <p className="text-xs text-secondaire">{synthese.facturesARegler} facture(s)</p>
                    </div>
                    <div className="rounded-carte border border-bordure bg-white p-4">
                        <p className="text-xs text-secondaire">Demandes ouvertes</p>
                        <p className="mt-1 text-lg font-bold text-encre">{synthese.demandesOuvertes}</p>
                    </div>
                </div>

                <div className="mt-6 grid gap-6 lg:grid-cols-5">
                    <div className="space-y-6 lg:col-span-3">
                        <Carte titre={`Utilisateurs (${utilisateurs.length})`}>
                            {utilisateurs.length === 0 ? (
                                <p className="text-sm text-secondaire">
                                    Aucun utilisateur. Invitez d'abord l'administrateur de l'organisation : il pourra ensuite inviter ses collègues.
                                </p>
                            ) : (
                                <ul className="-my-2 divide-y divide-bordure">
                                    {utilisateurs.map((u) => (
                                        <li key={u.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                            <span className="min-w-0">
                                                <span className="block font-semibold text-encre">{u.nomComplet}</span>
                                                <span className="block truncate text-xs text-secondaire">{u.email}</span>
                                            </span>
                                            <span className="flex items-center gap-2 text-xs text-secondaire">
                                                <span>{LIBELLES_ROLES_PORTAIL[u.rolePortail] ?? u.rolePortail}</span>
                                                <Badge type={TYPES_STATUT_UTILISATEUR[u.statut] ?? 'neutre'}>{LIBELLES_STATUTS[u.statut] ?? u.statut}</Badge>
                                                <span className="hidden w-28 text-right sm:inline">{u.derniereConnexion ? ilYa(u.derniereConnexion) : 'jamais connecté'}</span>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Carte>

                        <Carte
                            titre="Abonnements"
                            action={
                                !editeur && (
                                    <button type="button" onClick={() => setModaleAbonnement(true)} className="rounded-champ bg-primaire px-3 py-1.5 text-xs font-semibold text-white hover:bg-primaire-fonce">
                                        {historique.some((a) => a.statut === 'actif') ? 'Renouveler ou changer…' : 'Attribuer un abonnement…'}
                                    </button>
                                )
                            }
                        >
                            {historique.length === 0 ? (
                                <p className="text-sm text-secondaire">Aucun abonnement : les outils restent fermés pour cette organisation.</p>
                            ) : (
                                <ul className="-my-2 divide-y divide-bordure">
                                    {historique.map((a) => {
                                        const [libelle, type] = ETATS_ABONNEMENT[a.etat] ?? [a.etat, 'neutre'];
                                        return (
                                            <li key={a.id} className="flex flex-wrap items-center justify-between gap-3 py-2.5 text-sm">
                                                <span>
                                                    <span className="flex items-center gap-2">
                                                        <span className="font-semibold text-encre">{a.offre}</span>
                                                        <Badge type={type}>{libelle}</Badge>
                                                    </span>
                                                    <span className="text-xs text-secondaire">
                                                        du {formaterDate(a.debutLe)} au {formaterDate(a.finLe)} · {a.utilisateursMax ? `${a.utilisateursMax} utilisateurs` : 'illimité'} · grâce {a.joursGrace} j
                                                    </span>
                                                </span>
                                                <ActionsAbonnement a={a} onSuspendre={setSuspension} />
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </Carte>
                    </div>

                    <div className="lg:col-span-2">
                        <Carte titre="Informations">
                            <FormulaireInformations organisation={organisation} types={types} />
                        </Carte>
                    </div>
                </div>
            </div>

            <div className="mx-auto mt-6 max-w-6xl">
                <div className="mb-3 flex items-center justify-between gap-3">
                    <h2 className="text-base font-bold text-encre">Factures récentes</h2>
                    {factures.length > 0 && (
                        <Link href={`/admin/factures?organisation=${organisation.id}`} className="text-sm font-semibold text-primaire">Toutes ses factures →</Link>
                    )}
                </div>
                <FacturesAdmin factures={factures} moyens={moyensPaiement} avecOrganisation={false} />
            </div>

            {modaleAbonnement && (
                <ModaleAbonnement
                    organisation={organisation}
                    offres={offres}
                    durees={durees}
                    prochainDebut={prochainDebut}
                    courant={courant}
                    offreInitiale={offres.find((o) => o.nom === courant?.offre)?.id}
                    aTraiter={aTraiter}
                    onFermer={fermerAbonnement}
                />
            )}
            {suspension && <ModaleSuspensionAbonnement abonnement={suspension} onFermer={fermerSuspension} />}

            {invitation && (
                <ModaleInvitation
                    outilsSouscrits={outilsSouscrits}
                    rolesPortail={rolesPortail}
                    agences={agences}
                    organisation={organisation}
                    onFermer={fermer}
                    adresse={`/admin/organisations/${organisation.id}/invitations`}
                    roleInitial={utilisateurs.length === 0 && rolesPortail.includes('admin_organisation') ? 'admin_organisation' : 'utilisateur'}
                />
            )}
        </LayoutPortail>
    );
}
