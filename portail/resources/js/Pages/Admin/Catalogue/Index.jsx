import { Head, router, useForm } from '@inertiajs/react';
import { confirmer } from '../../../Components/Confirmation';
import { useCallback, useState } from 'react';
import Modale, { Champ, styleSaisie } from '../../../Components/admin/Modale';
import Badge from '../../../Components/Badge';
import IconeOutil from '../../../Components/IconeOutil';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { formaterAriary } from '../../../lib/format';

const STATUTS = {
    actif: ['Actif', 'succes'],
    beta: ['Bêta', 'info'],
    bientot: ['Bientôt', 'accent'],
    maintenance: ['Maintenance', 'avertissement'],
    inactif: ['Inactif', 'neutre'],
};

const sansAccents = (t) => t.normalize('NFD').replace(/[̀-ͯ]/g, '');

/** Saisie des rôles d'un outil : pastilles + champ d'ajout. */
function Roles({ valeur, onChange, verrouilles = [], erreur }) {
    const [saisie, setSaisie] = useState('');
    const ajouter = () => {
        const role = sansAccents(saisie.trim().toLowerCase()).replace(/[^a-z0-9_]+/g, '_').replace(/^_+|_+$/g, '');
        if (role && !valeur.includes(role)) onChange([...valeur, role]);
        setSaisie('');
    };

    return (
        <div>
            <div className="flex flex-wrap gap-1.5">
                {valeur.map((r) => (
                    <span key={r} className="inline-flex items-center gap-1 rounded-full bg-fond px-2.5 py-1 text-xs font-medium text-encre">
                        {r}
                        <button type="button" onClick={() => onChange(valeur.filter((x) => x !== r))} className="text-secondaire hover:text-erreur" aria-label={`Retirer le rôle ${r}`}>
                            ×
                        </button>
                    </span>
                ))}
            </div>
            <div className="mt-2 flex gap-2">
                <input
                    id="ou-role"
                    className={`${styleSaisie} h-9`}
                    value={saisie}
                    placeholder="Nouveau rôle (ex. superviseur)"
                    onChange={(e) => setSaisie(e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            ajouter();
                        }
                    }}
                />
                <button type="button" onClick={ajouter} className="shrink-0 rounded-champ border border-bordure px-3 text-sm font-semibold text-primaire hover:bg-primaire-clair">
                    Ajouter
                </button>
            </div>
            <p className="mt-1 text-xs text-secondaire">
                Chaque rôle crée le groupe Keycloak /outils/&lt;code&gt;/&lt;rôle&gt;. {verrouilles.length > 0 && 'Un rôle encore attribué à des utilisateurs ne peut pas être retiré.'}
            </p>
            {erreur && <p className="mt-1 text-xs font-medium text-erreur">{erreur}</p>}
        </div>
    );
}

function ModaleOutil({ outil, statuts, onFermer }) {
    const creation = !outil;
    const { data, setData, post, patch, processing, errors } = useForm({
        code: outil?.code ?? '',
        sigle: outil?.sigle ?? '',
        nom: outil?.nom ?? '',
        description: outil?.description ?? '',
        presentation: outil?.presentation ?? '',
        prix_indicatif: outil?.prixIndicatif ?? '',
        url: outil?.url ?? '',
        couleur: outil?.couleur ?? '#0f766e',
        roles: outil?.roles ?? ['administrateur', 'agent'],
        client_oidc_id: outil?.clientOidcId ?? '',
        url_sante: outil?.urlSante ?? '',
        url_webhook: outil?.urlWebhook ?? '',
        ordre: outil?.ordre ?? 50,
        statut: outil?.statut ?? 'bientot',
    });
    const options = {
        preserveScroll: true,
        onSuccess: onFermer,
        transform: (d) => ({ ...d, prix_indicatif: d.prix_indicatif === '' ? null : d.prix_indicatif }),
    };
    const erreurRoles = errors.roles ?? Object.entries(errors).find(([k]) => k.startsWith('roles.'))?.[1];

    return (
        <Modale
            titre={creation ? 'Nouvel outil' : `Modifier « ${outil.nom} »`}
            sousTitre={creation ? 'L’outil apparaît dans le lanceur selon son statut. Son client de connexion se déclare ensuite dans Keycloak.' : `Code ${outil.code} (non modifiable)`}
            onFermer={onFermer}
            onValider={() => (creation ? post('/admin/catalogue/outils', options) : patch(`/admin/catalogue/outils/${outil.id}`, options))}
            libelleValider={creation ? 'Ajouter l’outil' : 'Enregistrer'}
            enCours={processing}
            largeur="max-w-2xl"
        >
            <div className="flex items-center gap-3 rounded-carte bg-fond p-3">
                <IconeOutil code={data.sigle || '?'} couleur={/^#[0-9a-f]{6}$/i.test(data.couleur) ? data.couleur : '#64748b'} taille={40} />
                <span>
                    <span className="block font-semibold text-encre">{data.nom || 'Nom de l’outil'}</span>
                    <span className="text-xs text-secondaire">{data.description || 'Description courte affichée sur la carte'}</span>
                </span>
            </div>

            <div className="grid gap-3 sm:grid-cols-3">
                {creation && (
                    <Champ id="ou-code" libelle="Code" erreur={errors.code} aide="Définitif.">
                        <input id="ou-code" className={`${styleSaisie} h-10`} value={data.code} onChange={(e) => setData('code', e.target.value)} placeholder="gestion-stock" />
                    </Champ>
                )}
                <Champ id="ou-nom" libelle="Nom" erreur={errors.nom}>
                    <input id="ou-nom" className={`${styleSaisie} h-10`} value={data.nom} onChange={(e) => setData('nom', e.target.value)} />
                </Champ>
                <Champ id="ou-sigle" libelle="Sigle" erreur={errors.sigle}>
                    <input id="ou-sigle" className={`${styleSaisie} h-10 uppercase`} value={data.sigle} maxLength={4} onChange={(e) => setData('sigle', e.target.value.toUpperCase())} />
                </Champ>
                <Champ id="ou-couleur" libelle="Couleur" erreur={errors.couleur}>
                    <span className="flex gap-2">
                        <input type="color" aria-label="Choisir la couleur" className="h-10 w-12 shrink-0 cursor-pointer rounded-champ border border-bordure" value={/^#[0-9a-f]{6}$/i.test(data.couleur) ? data.couleur : '#000000'} onChange={(e) => setData('couleur', e.target.value)} />
                        <input id="ou-couleur" className={`${styleSaisie} h-10 font-mono`} value={data.couleur} onChange={(e) => setData('couleur', e.target.value)} />
                    </span>
                </Champ>
            </div>

            <Champ id="ou-description" libelle="Description courte" erreur={errors.description}>
                <input id="ou-description" className={`${styleSaisie} h-10`} value={data.description} maxLength={255} onChange={(e) => setData('description', e.target.value)} />
            </Champ>
            <Champ id="ou-presentation" libelle="Présentation (fiche « outil non souscrit »)" erreur={errors.presentation}>
                <textarea id="ou-presentation" rows={3} className={`${styleSaisie} py-2`} value={data.presentation} onChange={(e) => setData('presentation', e.target.value)} />
            </Champ>

            <div className="grid gap-3 sm:grid-cols-3">
                <Champ id="ou-statut" libelle="Statut" erreur={errors.statut}>
                    <select id="ou-statut" className={`${styleSaisie} h-10`} value={data.statut} onChange={(e) => setData('statut', e.target.value)}>
                        {statuts.map((s) => (
                            <option key={s} value={s}>{STATUTS[s]?.[0] ?? s}</option>
                        ))}
                    </select>
                </Champ>
                <Champ id="ou-prix" libelle="Prix indicatif (Ar HT / mois)" erreur={errors.prix_indicatif}>
                    <input id="ou-prix" type="number" min="0" className={`${styleSaisie} h-10`} value={data.prix_indicatif} onChange={(e) => setData('prix_indicatif', e.target.value)} />
                </Champ>
                <Champ id="ou-ordre" libelle="Ordre d’affichage" erreur={errors.ordre}>
                    <input id="ou-ordre" type="number" min="0" max="999" className={`${styleSaisie} h-10`} value={data.ordre} onChange={(e) => setData('ordre', e.target.value)} />
                </Champ>
            </div>

            <Champ id="ou-role" libelle="Rôles dans l’outil" erreur={null}>
                <Roles valeur={data.roles} onChange={(r) => setData('roles', r)} verrouilles={outil ? outil.roles : []} erreur={erreurRoles} />
            </Champ>

            <fieldset className="space-y-3 rounded-carte border border-bordure p-4">
                <legend className="px-1 text-xs font-semibold text-texte">Raccordement technique</legend>
                <Champ id="ou-url" libelle="Adresse de l’outil" erreur={errors.url}>
                    <input id="ou-url" className={`${styleSaisie} h-10`} value={data.url} onChange={(e) => setData('url', e.target.value)} placeholder="https://stock.tahiry.mg" />
                </Champ>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Champ id="ou-client" libelle="Client Keycloak" erreur={errors.client_oidc_id}>
                        <input id="ou-client" className={`${styleSaisie} h-10`} value={data.client_oidc_id} onChange={(e) => setData('client_oidc_id', e.target.value)} placeholder="app-stock" />
                    </Champ>
                    <Champ id="ou-sante" libelle="Adresse de santé" erreur={errors.url_sante}>
                        <input id="ou-sante" className={`${styleSaisie} h-10`} value={data.url_sante} onChange={(e) => setData('url_sante', e.target.value)} placeholder="https://stock.tahiry.mg/up" />
                    </Champ>
                </div>
                <Champ id="ou-webhook" libelle="Adresse du webhook" erreur={errors.url_webhook} aide="Vide : l’outil ne reçoit aucun événement. Le secret se génère depuis la liste, après enregistrement.">
                    <input id="ou-webhook" className={`${styleSaisie} h-10`} value={data.url_webhook} onChange={(e) => setData('url_webhook', e.target.value)} placeholder="https://stock.tahiry.mg/api/webhooks/tahiry" />
                </Champ>
            </fieldset>
        </Modale>
    );
}

function ModaleOffre({ offre, outils, onFermer }) {
    const creation = !offre;
    const { data, setData, post, patch, processing, errors } = useForm({
        code: offre?.code ?? '',
        nom: offre?.nom ?? '',
        prix_mensuel: offre?.prixMensuel ?? '',
        cycle_facturation: offre?.cycle ?? 'mensuel',
        max_utilisateurs: offre?.maxUtilisateurs ?? '',
        est_active: offre?.active ?? true,
        outils: offre?.outils ?? [],
    });
    const options = { preserveScroll: true, onSuccess: onFermer, transform: (d) => ({ ...d, max_utilisateurs: d.max_utilisateurs || null }) };
    const basculer = (id) => setData('outils', data.outils.includes(id) ? data.outils.filter((x) => x !== id) : [...data.outils, id]);
    const prixModifie = offre && Number(data.prix_mensuel) !== offre.prixMensuel;

    return (
        <Modale
            titre={creation ? 'Nouvelle offre' : `Modifier « ${offre.nom} »`}
            sousTitre={creation ? null : `Code ${offre.code} (non modifiable)`}
            onFermer={onFermer}
            onValider={() => (creation ? post('/admin/catalogue/offres', options) : patch(`/admin/catalogue/offres/${offre.id}`, options))}
            libelleValider={creation ? 'Créer l’offre' : 'Enregistrer'}
            enCours={processing}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                {creation && (
                    <Champ id="of-code" libelle="Code" erreur={errors.code} aide="Définitif.">
                        <input id="of-code" className={`${styleSaisie} h-10`} value={data.code} onChange={(e) => setData('code', e.target.value)} placeholder="pack-ecole" />
                    </Champ>
                )}
                <Champ id="of-nom" libelle="Nom" erreur={errors.nom}>
                    <input id="of-nom" className={`${styleSaisie} h-10`} value={data.nom} onChange={(e) => setData('nom', e.target.value)} />
                </Champ>
                <Champ id="of-prix" libelle="Prix mensuel (Ar HT)" erreur={errors.prix_mensuel}>
                    <input id="of-prix" type="number" min="0" step="1000" className={`${styleSaisie} h-10`} value={data.prix_mensuel} onChange={(e) => setData('prix_mensuel', e.target.value)} />
                </Champ>
                <Champ id="of-cycle" libelle="Facturation" erreur={errors.cycle_facturation}>
                    <select id="of-cycle" className={`${styleSaisie} h-10`} value={data.cycle_facturation} onChange={(e) => setData('cycle_facturation', e.target.value)}>
                        <option value="mensuel">Mensuelle</option>
                        <option value="annuel">Annuelle (12 × prix mensuel)</option>
                    </select>
                </Champ>
                <Champ id="of-max" libelle="Utilisateurs maximum" erreur={errors.max_utilisateurs} aide="Vide : illimité.">
                    <input id="of-max" type="number" min="1" className={`${styleSaisie} h-10`} value={data.max_utilisateurs} onChange={(e) => setData('max_utilisateurs', e.target.value)} />
                </Champ>
            </div>
            {prixModifie && offre.abonnementsEnVigueur > 0 && (
                <p className="rounded-carte border-l-4 border-accent bg-accent-clair px-4 py-3 text-xs font-medium text-accent-fonce">
                    {offre.abonnementsEnVigueur} abonnement(s) en cours paieront le nouveau prix dès la prochaine facture. Les factures déjà émises ne changent pas.
                </p>
            )}

            <fieldset>
                <legend className="text-xs font-semibold text-texte">Outils inclus</legend>
                <div className="mt-2 grid gap-2 sm:grid-cols-2">
                    {outils.map((o) => (
                        <label key={o.id} className={`flex cursor-pointer items-center gap-2 rounded-champ border px-3 py-2 text-sm ${data.outils.includes(o.id) ? 'border-primaire bg-primaire-clair/50' : 'border-bordure'}`}>
                            <input type="checkbox" checked={data.outils.includes(o.id)} onChange={() => basculer(o.id)} className="accent-primaire" />
                            <IconeOutil code={o.sigle} couleur={o.couleur} taille={22} />
                            <span className="text-encre">{o.nom}</span>
                        </label>
                    ))}
                </div>
                {errors.outils && <p className="mt-1 text-xs font-medium text-erreur">{errors.outils}</p>}
            </fieldset>

            <label className="flex items-center gap-3 text-sm text-texte">
                <input type="checkbox" checked={data.est_active} onChange={(e) => setData('est_active', e.target.checked)} />
                Proposée aux clients (désactivée : les abonnements en cours continuent, mais on ne peut plus la choisir)
            </label>
        </Modale>
    );
}

function SecretGenere({ secret }) {
    const [copie, setCopie] = useState(false);
    if (!secret) return null;

    return (
        <section className="mt-6 rounded-carte border-2 border-accent bg-accent-clair/60 p-4">
            <p className="text-sm font-bold text-accent-fonce">Secret de webhook de « {secret.outil} » : affiché une seule fois</p>
            <p className="mt-1 text-xs text-accent-fonce">Recopiez-le dans la configuration de l’outil (variable TAHIRY_WEBHOOK_SECRET), puis lancez « Tester ».</p>
            <div className="mt-3 flex flex-wrap gap-2">
                <code className="flex-1 rounded-champ border border-bordure bg-white px-3 py-2 font-mono text-sm break-all text-encre">{secret.valeur}</code>
                <button
                    type="button"
                    onClick={() => navigator.clipboard?.writeText(secret.valeur).then(() => setCopie(true))}
                    className="rounded-champ bg-primaire px-4 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce"
                >
                    {copie ? 'Copié ✓' : 'Copier'}
                </button>
            </div>
        </section>
    );
}

/** Back-office : catalogue des outils et des offres (F-65). */
export default function Catalogue({ outils, offres, statutsOutil, secretGenere }) {
    const [edition, setEdition] = useState(null); // { type: 'outil' | 'offre', element | null }
    const fermer = useCallback(() => setEdition(null), []);
    const poster = async (url, confirmation) => (!confirmation || (await confirmer(confirmation))) && router.post(url, {}, { preserveScroll: true });
    const petitBouton = 'rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold hover:bg-fond';

    return (
        <LayoutPortail espace="admin">
            <Head title="Catalogue" />
            <div className="mx-auto max-w-6xl">
                <h1 className="text-2xl font-bold text-encre">Catalogue</h1>
                <p className="mt-1 text-sm text-secondaire">Outils proposés dans le lanceur et offres d’abonnement.</p>

                <SecretGenere secret={secretGenere} />

                {/* Outils */}
                <div className="mt-8 flex items-center justify-between gap-3">
                    <h2 className="text-base font-bold text-encre">Outils ({outils.length})</h2>
                    <button type="button" onClick={() => setEdition({ type: 'outil', element: null })} className="rounded-champ bg-primaire px-3.5 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce">
                        + Nouvel outil
                    </button>
                </div>
                <div className="mt-3 overflow-x-auto rounded-carte border border-bordure">
                    <table className="w-full min-w-[860px] text-left text-sm">
                        <thead className="bg-fond text-xs font-semibold text-secondaire">
                            <tr>
                                <th className="px-4 py-3">Outil</th>
                                <th className="px-4 py-3">Statut</th>
                                <th className="px-4 py-3">Offres</th>
                                <th className="px-4 py-3 text-right">Accès</th>
                                <th className="px-4 py-3">Webhook (30 j)</th>
                                <th className="px-4 py-3"><span className="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-bordure bg-white align-top">
                            {outils.map((o) => (
                                <tr key={o.id}>
                                    <td className="px-4 py-3">
                                        <span className="flex items-center gap-3">
                                            <IconeOutil code={o.sigle} couleur={o.couleur} taille={32} />
                                            <span>
                                                <span className="block font-semibold text-encre">{o.nom}</span>
                                                <span className="text-xs text-secondaire">{o.code} · {o.roles.join(', ')}</span>
                                            </span>
                                        </span>
                                    </td>
                                    <td className="px-4 py-3"><Badge type={STATUTS[o.statut]?.[1] ?? 'neutre'}>{STATUTS[o.statut]?.[0] ?? o.statut}</Badge></td>
                                    <td className="px-4 py-3 text-xs text-texte">{o.offres.join(', ') || <span className="text-secondaire">aucune</span>}</td>
                                    <td className="px-4 py-3 text-right">{o.utilisateurs}</td>
                                    <td className="px-4 py-3 text-xs">
                                        {o.urlWebhook ? (
                                            <>
                                                <span className={`block ${o.secretConfigure ? 'text-texte' : 'font-semibold text-erreur'}`}>{o.secretConfigure ? 'Configuré' : 'Secret manquant'}</span>
                                                <span className="text-secondaire">{o.webhooks.livres} livré(s){o.webhooks.enEchec ? <span className="font-semibold text-erreur"> · {o.webhooks.enEchec} en échec</span> : ''}</span>
                                            </>
                                        ) : (
                                            <span className="text-secondaire">Non branché</span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right whitespace-nowrap">
                                        <span className="inline-flex gap-1.5">
                                            <button type="button" onClick={() => setEdition({ type: 'outil', element: o })} className={`${petitBouton} text-primaire`}>Modifier</button>
                                            {o.urlWebhook && (
                                                <>
                                                    <button type="button" onClick={() => poster(`/admin/catalogue/outils/${o.id}/secret`, o.secretConfigure ? { titre: `Nouveau secret pour « ${o.nom} » ?`, message: 'L’ancien cesse aussitôt de fonctionner : l’outil refusera les webhooks tant que le nouveau secret n’aura pas été recopié dans sa configuration.', libelle: 'Générer un nouveau secret', danger: true } : null)} className={`${petitBouton} text-texte`}>
                                                        {o.secretConfigure ? 'Nouveau secret' : 'Générer le secret'}
                                                    </button>
                                                    {o.secretConfigure && <button type="button" onClick={() => poster(`/admin/catalogue/outils/${o.id}/test`)} className={`${petitBouton} text-texte`}>Tester</button>}
                                                </>
                                            )}
                                        </span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {/* Offres */}
                <div className="mt-10 flex items-center justify-between gap-3">
                    <h2 className="text-base font-bold text-encre">Offres ({offres.length})</h2>
                    <button type="button" onClick={() => setEdition({ type: 'offre', element: null })} className="rounded-champ bg-primaire px-3.5 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce">
                        + Nouvelle offre
                    </button>
                </div>
                <div className="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {offres.map((o) => (
                        <section key={o.id} className={`flex flex-col rounded-carte border bg-white p-5 ${o.active ? 'border-bordure' : 'border-dashed border-bordure opacity-70'}`}>
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <h3 className="font-bold text-encre">{o.nom}</h3>
                                    <p className="text-xs text-secondaire">{o.code}</p>
                                </div>
                                {!o.active && <Badge type="neutre">Retirée</Badge>}
                            </div>
                            <p className="montant mt-3 text-xl font-bold text-encre">
                                {formaterAriary(o.prixMensuel)} <span className="text-xs font-normal text-secondaire">HT / mois{o.cycle === 'annuel' ? ', facturé à l’année' : ''}</span>
                            </p>
                            <p className="mt-1 text-xs text-secondaire">{o.maxUtilisateurs ? `${o.maxUtilisateurs} utilisateurs` : 'Utilisateurs illimités'} · {o.abonnementsEnVigueur} abonnement(s) en cours</p>
                            <div className="mt-3 flex flex-1 flex-wrap content-start gap-1.5">
                                {outils.filter((t) => o.outils.includes(t.id)).map((t) => (
                                    <span key={t.id} className="inline-flex items-center gap-1.5 rounded-full bg-fond px-2 py-0.5 text-xs text-encre">
                                        <IconeOutil code={t.sigle} couleur={t.couleur} taille={16} />
                                        {t.nom}
                                    </span>
                                ))}
                            </div>
                            <button type="button" onClick={() => setEdition({ type: 'offre', element: o })} className={`${petitBouton} mt-4 self-start text-primaire`}>Modifier</button>
                        </section>
                    ))}
                </div>
            </div>

            {edition?.type === 'outil' && <ModaleOutil outil={edition.element} statuts={statutsOutil} onFermer={fermer} />}
            {edition?.type === 'offre' && <ModaleOffre offre={edition.element} outils={outils} onFermer={fermer} />}
        </LayoutPortail>
    );
}
