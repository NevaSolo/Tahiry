import { Head, Link, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Badge from '../../Components/Badge';
import { confirmer } from '../../Components/Confirmation';
import Icone from '../../Components/Icone';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { libelleRoleOutil, libelleRolePortail } from '../../lib/roles';
import { useTraduction } from '../../lib/traduction';

const RESULTATS = { invite: ['Invité', 'succes'], erreur: ['Échec', 'erreur'], ignoree: ['Non importée', 'neutre'] };

function Etapes({ courante }) {
    const t = useTraduction();
    const etapes = [t('Fichier'), t('Vérification'), t('Résultat')];
    return (
        <ol className="mt-5 flex flex-wrap gap-2 text-xs font-semibold">
            {etapes.map((e, i) => (
                <li key={e} className={`flex items-center gap-2 rounded-full px-3 py-1.5 ${i === courante ? 'bg-primaire text-white' : i < courante ? 'bg-primaire-clair text-primaire-fonce' : 'bg-fond text-secondaire'}`}>
                    <span>{i + 1}</span> {e}
                </li>
            ))}
        </ol>
    );
}

function EnvoiFichier({ lignesMax, placesRestantes, agences, outils }) {
    const { setData, post, processing, errors, progress } = useForm({ fichier: null });
    const entree = useRef(null);
    const [survol, setSurvol] = useState(false);
    const t = useTraduction();

    const envoyer = (fichier) => {
        if (!fichier) return;
        setData('fichier', fichier);
        // useForm n'a pas encore la valeur dans ce rendu : envoi direct
        router.post('/utilisateurs/import', { fichier }, { forceFormData: true, onFinish: () => entree.current && (entree.current.value = '') });
    };

    return (
        <div className="mt-6 grid gap-6 lg:grid-cols-3">
            <div className="lg:col-span-2">
                <label
                    htmlFor="fichier-import"
                    onDragOver={(e) => { e.preventDefault(); setSurvol(true); }}
                    onDragLeave={() => setSurvol(false)}
                    onDrop={(e) => { e.preventDefault(); setSurvol(false); envoyer(e.dataTransfer.files[0]); }}
                    className={`flex cursor-pointer flex-col items-center justify-center rounded-carte border-2 border-dashed px-6 py-12 text-center ${survol ? 'border-primaire bg-primaire-clair/40' : 'border-bordure bg-fond hover:border-primaire'}`}
                >
                    <Icone nom="utilisateurs" className="h-8 w-8 text-primaire" />
                    <span className="mt-3 text-sm font-semibold text-encre">{processing ? `${t('Analyse du fichier…')}${progress ? ` ${progress.percentage} %` : ''}` : t('Déposez votre fichier CSV ici, ou cliquez pour le choisir')}</span>
                    <span className="mt-1 text-xs text-secondaire">{t(':max lignes au maximum · rien n’est créé avant votre confirmation', { max: lignesMax })}</span>
                    <input ref={entree} id="fichier-import" type="file" accept=".csv,text/csv" className="sr-only" onChange={(e) => envoyer(e.target.files[0])} />
                </label>
                {errors.fichier && <p role="alert" className="mt-3 rounded-carte border-l-4 border-erreur bg-erreur-clair px-4 py-3 text-sm font-medium text-erreur">{errors.fichier}</p>}

                <div className="mt-6 rounded-carte border border-bordure bg-white p-5 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="font-bold text-encre">{t('Format attendu')}</h2>
                        <a href="/utilisateurs/import/modele" className="inline-flex items-center gap-1.5 rounded-champ border border-bordure px-3 py-2 text-sm font-semibold text-primaire hover:bg-primaire-clair">
                            <Icone nom="facture" className="h-4 w-4" /> {t('Télécharger le modèle')}
                        </a>
                    </div>
                    <p className="mt-2 text-secondaire">{t('Une ligne par personne, séparateur « ; » (Excel : Fichier › Enregistrer sous › CSV UTF-8).')}</p>
                    <table className="mt-3 w-full text-left text-xs">
                        <tbody className="divide-y divide-bordure">
                            {[
                                ['prenom, nom, email', t('Obligatoires.')],
                                ['telephone', t('Facultatif.')],
                                ['agence', agences.length ? t('Nom de l’agence : :agences.', { agences: agences.join(', ') }) : t('Facultatif (aucune agence créée).')],
                                ['role', t('utilisateur (par défaut), administrateur ou facturation.')],
                                ['outils', t('code:rôle séparés par « | », ex. recouvrement:agent|credit:analyste.')],
                            ].map(([c, d]) => (
                                <tr key={c}><td className="py-2 pr-3 font-mono font-semibold text-encre">{c}</td><td className="py-2 text-texte">{d}</td></tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            <aside className="space-y-4">
                <section className="rounded-carte border border-bordure bg-white p-5 text-sm">
                    <h2 className="font-bold text-encre">{t('Places disponibles')}</h2>
                    <p className="mt-1 text-2xl font-bold text-encre">{placesRestantes ?? t('Illimité')}</p>
                    <p className="text-xs text-secondaire">{t('selon votre abonnement (invitations en attente comprises)')}</p>
                </section>
                {outils.length > 0 && (
                    <section className="rounded-carte border border-bordure bg-white p-5 text-sm">
                        <h2 className="font-bold text-encre">{t('Codes des outils')}</h2>
                        <ul className="mt-2 space-y-2 text-xs">
                            {outils.map((o) => (
                                <li key={o.code}>
                                    <span className="font-mono font-semibold text-encre">{o.code}</span> <span className="text-secondaire">({o.nom})</span>
                                    <span className="block text-secondaire">{t('rôles : :roles', { roles: o.roles.join(', ') })}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </aside>
        </div>
    );
}

function TableauLignes({ lignes, importe }) {
    const t = useTraduction();
    return (
        <div className="mt-4 overflow-x-auto rounded-carte border border-bordure">
            <table className="w-full min-w-[860px] text-left text-sm">
                <thead className="bg-fond text-xs font-semibold text-secondaire">
                    <tr>
                        <th className="px-3 py-3">{t('Ligne')}</th>
                        <th className="px-3 py-3">{t('Personne')}</th>
                        <th className="px-3 py-3">{t('Rôle et agence')}</th>
                        <th className="px-3 py-3">{t('Accès')}</th>
                        <th className="px-3 py-3">{importe ? t('Résultat') : t('Vérification')}</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-bordure bg-white align-top">
                    {lignes.map((l) => {
                        const ok = importe ? l.resultat === 'invite' : l.erreurs.length === 0;
                        const [libelle, type] = importe ? RESULTATS[l.resultat] : ok ? ['Prête', 'succes'] : ['À corriger', 'erreur'];
                        const details = importe ? (l.resultat === 'invite' ? [] : [l.detail]) : l.erreurs;
                        return (
                            <tr key={l.numero} className={ok ? '' : 'bg-erreur-clair/20'}>
                                <td className="px-3 py-3 text-xs text-secondaire">{l.numero}</td>
                                <td className="px-3 py-3">
                                    <span className="block font-semibold text-encre">{`${l.prenom} ${l.nom}`.trim() || '—'}</span>
                                    <span className="text-xs text-secondaire">{l.email || '—'}</span>
                                </td>
                                <td className="px-3 py-3 text-xs">
                                    <span className="block text-texte">{libelleRolePortail(l.role_portail, t)}</span>
                                    <span className="text-secondaire">{l.agence ?? t('sans agence')}</span>
                                </td>
                                <td className="px-3 py-3 text-xs text-texte">
                                    {Object.keys(l.acces).length ? Object.entries(l.acces).map(([c, r]) => `${c} (${libelleRoleOutil(r, t)})`).join(', ') : <span className="text-secondaire">{t('aucun')}</span>}
                                </td>
                                <td className="px-3 py-3">
                                    <Badge type={type}>{t(libelle)}</Badge>
                                    {details.map((d) => (
                                        <span key={d} className="mt-1 block max-w-xs text-xs font-medium text-erreur">{d}</span>
                                    ))}
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

/** Import CSV des utilisateurs (F-25). */
export default function ImportUtilisateurs({ analyse, placesRestantes, lignesMax, agences, outils }) {
    const [envoi, setEnvoi] = useState(false);
    const t = useTraduction();
    const lignes = analyse?.lignes ?? [];
    const pretes = analyse && !analyse.importe ? lignes.filter((l) => l.erreurs.length === 0).length : 0;
    const invites = analyse?.importe ? lignes.filter((l) => l.resultat === 'invite').length : 0;

    const confirmerImport = async () => {
        const ok = await confirmer({
            titre: t('Inviter :n personne(s) ?', { n: pretes }),
            message: [
                t('Chacune reçoit un e-mail pour choisir son mot de passe (lien valable 72 h).'),
                lignes.length - pretes === 1 ? t('La ligne à corriger sera ignorée.') : lignes.length > pretes ? t('Les :n lignes à corriger seront ignorées.', { n: lignes.length - pretes }) : '',
            ].filter(Boolean).join(' '),
            libelle: t('Inviter :n personne(s)', { n: pretes }),
        });
        if (ok) router.post(`/utilisateurs/import/${analyse.jeton}`, {}, { onStart: () => setEnvoi(true), onFinish: () => setEnvoi(false) });
    };

    return (
        <LayoutPortail>
            <Head title={t('Importer des utilisateurs')} />
            <div className="mx-auto max-w-6xl">
                <Link href="/utilisateurs" className="text-sm font-semibold text-primaire">{t('← Utilisateurs')}</Link>
                <h1 className="mt-3 text-2xl font-bold text-encre">{t('Importer des utilisateurs')}</h1>
                <p className="mt-1 text-sm text-secondaire">{t('Invitez plusieurs personnes à partir d’un fichier CSV (Excel). Chaque ligne est vérifiée avant tout envoi.')}</p>
                <Etapes courante={!analyse ? 0 : analyse.importe ? 2 : 1} />

                {!analyse && <EnvoiFichier lignesMax={lignesMax} placesRestantes={placesRestantes} agences={agences} outils={outils} />}

                {analyse && (
                    <>
                        <div className="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-carte border border-bordure bg-white p-4">
                            <p className="text-sm text-texte">
                                <span className="font-semibold text-encre">{analyse.fichier}</span> · {t(':n ligne(s)', { n: lignes.length })}
                                {analyse.importe ? (
                                    <> · <span className="font-semibold text-succes">{t(':n invitée(s)', { n: invites })}</span>{lignes.length > invites && <> · <span className="font-semibold text-erreur">{t(':n non importée(s)', { n: lignes.length - invites })}</span></>}</>
                                ) : (
                                    <> · <span className="font-semibold text-succes">{t(':n prête(s)', { n: pretes })}</span>{lignes.length > pretes && <> · <span className="font-semibold text-erreur">{t(':n à corriger', { n: lignes.length - pretes })}</span></>}</>
                                )}
                            </p>
                            <span className="flex flex-wrap gap-2">
                                <a href={`/utilisateurs/import/${analyse.jeton}/rapport`} className="rounded-champ border border-bordure px-3 py-2 text-sm font-semibold text-primaire hover:bg-primaire-clair">
                                    {analyse.importe ? t('Télécharger le rapport') : t('Télécharger les erreurs')}
                                </a>
                                {!analyse.importe && (
                                    <>
                                        <Link href="/utilisateurs/import" className="rounded-champ border border-bordure px-3 py-2 text-sm font-semibold text-encre hover:bg-fond">{t('Autre fichier')}</Link>
                                        <button type="button" disabled={pretes === 0 || envoi} onClick={confirmerImport} className="rounded-champ bg-primaire px-4 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-50">
                                            {envoi ? t('Invitations en cours…') : t('Inviter :n personne(s)', { n: pretes })}
                                        </button>
                                    </>
                                )}
                                {analyse.importe && <Link href="/utilisateurs" className="rounded-champ bg-primaire px-4 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce">{t('Voir les utilisateurs')}</Link>}
                            </span>
                        </div>
                        {!analyse.importe && lignes.length > pretes && pretes > 0 && (
                            <p className="mt-3 text-sm text-secondaire">{t('Vous pouvez inviter les lignes prêtes maintenant, puis corriger les autres dans votre fichier et l’importer de nouveau.')}</p>
                        )}
                        <TableauLignes lignes={lignes} importe={analyse.importe} />
                    </>
                )}
            </div>
        </LayoutPortail>
    );
}
