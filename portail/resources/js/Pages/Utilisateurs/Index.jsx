import { Head, Link, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import Badge from '../../Components/Badge';
import Icone from '../../Components/Icone';
import IconeOutil from '../../Components/IconeOutil';
import ModaleInvitation from '../../Components/ModaleInvitation';
import Pagination from '../../Components/Pagination';
import PanneauUtilisateur from '../../Components/PanneauUtilisateur';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { LIBELLES_ROLES_PORTAIL, LIBELLES_STATUTS, libelleRoleOutil, libelleRolePortail, libelleStatut } from '../../lib/roles';
import { useTraduction } from '../../lib/traduction';

const TYPES_STATUT = { actif: 'succes', invite: 'avertissement', desactive: 'neutre' };

function Filtre({ libelle, valeur, onChange, options }) {
    const t = useTraduction();
    return (
        <label className="flex items-center gap-2 rounded-champ border border-bordure bg-white px-3 py-2 text-sm">
            <span className="text-secondaire">{libelle} :</span>
            <select value={valeur ?? ''} onChange={(e) => onChange(e.target.value)} className="bg-transparent font-medium text-encre focus:outline-none">
                <option value="">{t('Tous')}</option>
                {options.map(([v, l]) => (
                    <option key={v} value={v}>{l}</option>
                ))}
            </select>
        </label>
    );
}

function AccesOutils({ acces }) {
    const t = useTraduction();
    if (acces.length === 0) return <span className="text-secondaire">—</span>;
    return (
        <span className="flex flex-wrap gap-1">
            {acces.map((a) => (
                <span key={a.code} title={`${a.nom} : ${libelleRoleOutil(a.role, t)}`}>
                    <IconeOutil code={a.sigle} couleur={a.couleur} taille={24} />
                </span>
            ))}
        </span>
    );
}

/** Écran Utilisateurs de l'organisation (maquette 4). */
export default function Utilisateurs({ utilisateurs, filtres, compteurs, outilsSouscrits, rolesPortail, agences, organisation }) {
    const [recherche, setRecherche] = useState(filtres.recherche ?? '');
    const [selection, setSelection] = useState(null);
    const [invitationOuverte, setInvitationOuverte] = useState(false);
    const premierRendu = useRef(true);
    const t = useTraduction();
    const fermerPanneau = useCallback(() => setSelection(null), []);
    const fermerInvitation = useCallback(() => setInvitationOuverte(false), []);

    const filtrer = useCallback(
        (changements) => {
            const parametres = Object.fromEntries(Object.entries({ ...filtres, ...changements }).filter(([, v]) => v));
            router.get('/utilisateurs', parametres, { preserveState: true, preserveScroll: true, replace: true });
        },
        [filtres],
    );

    // Recherche avec un léger délai pour ne pas recharger à chaque frappe
    useEffect(() => {
        if (premierRendu.current) {
            premierRendu.current = false;
            return;
        }
        const minuterie = setTimeout(() => filtrer({ recherche }), 350);
        return () => clearTimeout(minuterie);
    }, [recherche]); // eslint-disable-line react-hooks/exhaustive-deps

    const liste = utilisateurs.data;
    const filtreActif = Object.values(filtres).some(Boolean);

    return (
        <LayoutPortail>
            <Head title={t('Utilisateurs')} />

            <div className="mx-auto max-w-6xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">{t('Utilisateurs · :organisation', { organisation: organisation.nom })}</h1>
                        <p className="mt-1 text-sm text-secondaire">
                            {t(compteurs.actifs > 1 ? ':n utilisateurs actifs' : ':n utilisateur actif', { n: compteurs.actifs })}
                            {compteurs.limite ? ` ${t('sur :limite autorisés par votre abonnement', { limite: compteurs.limite })}` : ''}
                            {compteurs.invitations > 0 ? ` · ${t(compteurs.invitations > 1 ? ':n invitations en attente' : ':n invitation en attente', { n: compteurs.invitations })}` : ''}
                        </p>
                    </div>
                    <span className="flex flex-wrap gap-2">
                        <Link href="/utilisateurs/import" className="flex items-center gap-2 rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-primaire hover:bg-primaire-clair">
                            {t('Importer (CSV)')}
                        </Link>
                        <button
                            type="button"
                            onClick={() => setInvitationOuverte(true)}
                            className="flex items-center gap-2 rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce"
                        >
                            <span className="text-base leading-none">+</span> {t('Inviter un utilisateur')}
                        </button>
                    </span>
                </div>

                {compteurs.limite && (
                    <div className="mt-4 h-1.5 overflow-hidden rounded-full bg-bordure" aria-hidden="true">
                        <div
                            className={`h-full rounded-full ${compteurs.actifs >= compteurs.limite ? 'bg-accent' : 'bg-primaire'}`}
                            style={{ width: `${Math.min(100, (compteurs.actifs / compteurs.limite) * 100)}%` }}
                        />
                    </div>
                )}

                {/* Recherche et filtres */}
                <div className="mt-6 flex flex-wrap gap-2">
                    <label className="flex min-w-60 flex-1 items-center gap-2 rounded-champ border border-bordure bg-white px-3 py-2 sm:max-w-xs">
                        <Icone nom="recherche" className="h-4 w-4 text-secondaire" />
                        <input
                            type="search"
                            value={recherche}
                            onChange={(e) => setRecherche(e.target.value)}
                            placeholder={t('Nom ou e-mail')}
                            className="w-full bg-transparent text-sm text-encre placeholder:text-secondaire focus:outline-none"
                        />
                    </label>
                    <Filtre libelle={t('Rôle')} valeur={filtres.role} onChange={(v) => filtrer({ role: v })} options={Object.keys(LIBELLES_ROLES_PORTAIL).filter((r) => r !== 'super_admin').map((r) => [r, libelleRolePortail(r, t)])} />
                    <Filtre libelle={t('Outil')} valeur={filtres.outil} onChange={(v) => filtrer({ outil: v })} options={outilsSouscrits.map((o) => [o.code, o.nom])} />
                    <Filtre libelle={t('Statut')} valeur={filtres.statut} onChange={(v) => filtrer({ statut: v })} options={Object.keys(LIBELLES_STATUTS).map((s) => [s, libelleStatut(s, t)])} />
                    {filtreActif && (
                        <button
                            type="button"
                            onClick={() => {
                                setRecherche('');
                                router.get('/utilisateurs', {}, { preserveState: true, replace: true });
                            }}
                            className="px-2 text-sm font-semibold text-primaire"
                        >
                            {t('Effacer les filtres')}
                        </button>
                    )}
                </div>

                {liste.length === 0 ? (
                    <p className="mt-6 rounded-carte border border-dashed border-bordure p-8 text-center text-sm text-secondaire">
                        {t('Aucun utilisateur ne correspond à ces critères.')}
                    </p>
                ) : (
                    <>
                        {/* Tableau (grand écran) */}
                        <div className="mt-4 hidden overflow-hidden rounded-carte border border-bordure md:block">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-fond text-xs font-semibold text-secondaire">
                                    <tr>
                                        <th className="px-4 py-3">{t('Nom')}</th>
                                        <th className="px-4 py-3">{t('E-mail')}</th>
                                        <th className="px-4 py-3">{t('Rôle')}</th>
                                        <th className="px-4 py-3">{t('Accès aux outils')}</th>
                                        <th className="px-4 py-3">{t('Statut')}</th>
                                        <th className="px-4 py-3"><span className="sr-only">{t('Actions')}</span></th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-bordure bg-white">
                                    {liste.map((u) => (
                                        <tr key={u.id} className={u.statut === 'desactive' ? 'text-secondaire' : ''}>
                                            <td className="px-4 py-3">
                                                <div className="flex items-center gap-3">
                                                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primaire-clair text-xs font-bold text-primaire-fonce">
                                                        {u.initiales}
                                                    </span>
                                                    <span>
                                                        <span className="block font-semibold text-encre">
                                                            {u.nomComplet} {u.estMoi && <span className="text-xs font-normal text-secondaire">{t('(vous)')}</span>}
                                                        </span>
                                                        {u.agence && <span className="block text-xs text-secondaire">{u.agence}</span>}
                                                    </span>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3">{u.email}</td>
                                            <td className="px-4 py-3">{libelleRolePortail(u.rolePortail, t)}</td>
                                            <td className="px-4 py-3"><AccesOutils acces={u.acces} /></td>
                                            <td className="px-4 py-3">
                                                <Badge type={TYPES_STATUT[u.statut]}>{libelleStatut(u.statut, t)}</Badge>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {u.modifiable && (
                                                    <button type="button" onClick={() => setSelection(u)} className="text-sm font-semibold text-primaire hover:underline">
                                                        {t('Modifier')}
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* Cartes (mobile) */}
                        <ul className="mt-4 space-y-3 md:hidden">
                            {liste.map((u) => (
                                <li key={u.id}>
                                    <button
                                        type="button"
                                        disabled={!u.modifiable}
                                        onClick={() => setSelection(u)}
                                        className="w-full rounded-carte border border-bordure bg-white p-4 text-left"
                                    >
                                        <div className="flex items-center justify-between gap-3">
                                            <span className="font-semibold text-encre">
                                                {u.nomComplet} {u.estMoi && <span className="text-xs font-normal text-secondaire">{t('(vous)')}</span>}
                                            </span>
                                            <Badge type={TYPES_STATUT[u.statut]}>{libelleStatut(u.statut, t)}</Badge>
                                        </div>
                                        <p className="mt-0.5 truncate text-sm text-secondaire">{u.email}</p>
                                        <div className="mt-3 flex items-center justify-between">
                                            <span className="text-xs text-texte">{libelleRolePortail(u.rolePortail, t)}</span>
                                            <AccesOutils acces={u.acces} />
                                        </div>
                                    </button>
                                </li>
                            ))}
                        </ul>

                        <Pagination pagination={utilisateurs} />
                    </>
                )}
            </div>

            {selection && (
                <PanneauUtilisateur
                    key={selection.id}
                    utilisateur={selection}
                    outilsSouscrits={outilsSouscrits}
                    rolesPortail={rolesPortail}
                    onFermer={fermerPanneau}
                />
            )}

            {invitationOuverte && (
                <ModaleInvitation
                    outilsSouscrits={outilsSouscrits}
                    rolesPortail={rolesPortail}
                    agences={agences}
                    organisation={organisation}
                    onFermer={fermerInvitation}
                />
            )}
        </LayoutPortail>
    );
}
