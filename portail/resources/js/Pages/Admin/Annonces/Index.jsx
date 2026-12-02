import { Head, router, useForm } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import Modale, { Champ, styleSaisie } from '../../../Components/admin/Modale';
import Badge from '../../../Components/Badge';
import { Annonce, NIVEAUX_ANNONCE } from '../../../Components/BandeauAnnonces';
import { confirmer } from '../../../Components/Confirmation';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { formaterDate, heure } from '../../../lib/format';
import { LIBELLES_ROLES_PORTAIL } from '../../../lib/roles';

const ETATS = { en_cours: ['En ligne', 'succes'], programmee: ['Programmée', 'info'], terminee: ['Terminée', 'neutre'], retiree: ['Retirée', 'neutre'] };

/** « 2026-12-05T09:00 » pour un champ datetime-local. */
function local(iso) {
    const d = iso ? new Date(iso) : new Date();
    const p = (x) => String(x).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
}

function ModaleAnnonce({ annonce, organisations, roles, onFermer }) {
    const creation = !annonce;
    const { data, setData, post, patch, processing, errors } = useForm({
        titre: annonce?.titre ?? '',
        texte: annonce?.texte ?? '',
        niveau: annonce?.niveau ?? 'nouveaute',
        lien: annonce?.lien ?? '',
        libelle_lien: annonce?.libelleLien ?? '',
        debut_le: local(annonce?.debutLe),
        fin_le: annonce?.finLe ? local(annonce.finLe) : '',
        organisation_ids: annonce?.organisationIds ?? [],
        roles: annonce?.roles ?? [],
        dans_la_cloche: annonce?.dansLaCloche ?? true,
    });
    const [cibleOrganisations, setCibleOrganisations] = useState((annonce?.organisationIds ?? []).length > 0);
    const basculer = (champ, valeur) => setData(champ, data[champ].includes(valeur) ? data[champ].filter((v) => v !== valeur) : [...data[champ], valeur]);
    const options = {
        preserveScroll: true,
        onSuccess: onFermer,
        transform: (d) => ({ ...d, lien: d.lien || null, libelle_lien: d.lien ? d.libelle_lien : null, fin_le: d.fin_le || null, organisation_ids: cibleOrganisations ? d.organisation_ids : [] }),
    };

    return (
        <Modale
            titre={creation ? 'Nouvelle annonce' : 'Modifier l’annonce'}
            sousTitre="Affichée en bandeau sur le lanceur des personnes visées."
            onFermer={onFermer}
            onValider={() => (creation ? post('/admin/annonces', options) : patch(`/admin/annonces/${annonce.id}`, options))}
            libelleValider={creation ? 'Publier' : 'Enregistrer'}
            enCours={processing}
            largeur="max-w-2xl"
        >
            <fieldset>
                <legend className="text-xs font-semibold text-texte">Niveau</legend>
                <div className="mt-2 flex flex-wrap gap-2">
                    {Object.entries(NIVEAUX_ANNONCE).map(([code, n]) => (
                        <label key={code} className={`cursor-pointer rounded-full border px-3 py-1.5 text-xs font-semibold ${data.niveau === code ? n.classes : 'border-bordure text-texte hover:bg-fond'}`}>
                            <input type="radio" name="niveau" value={code} checked={data.niveau === code} onChange={() => setData('niveau', code)} className="sr-only" />
                            {n.libelle}
                        </label>
                    ))}
                </div>
            </fieldset>
            <Champ id="an-titre" libelle="Titre" erreur={errors.titre}>
                <input id="an-titre" className={styleSaisie} value={data.titre} maxLength={150} onChange={(e) => setData('titre', e.target.value)} placeholder="Ex. Nouveau : l’export CSV des impayés" />
            </Champ>
            <Champ id="an-texte" libelle="Texte" erreur={errors.texte}>
                <textarea id="an-texte" rows={3} className={`${styleSaisie} h-auto py-2`} value={data.texte} maxLength={1000} onChange={(e) => setData('texte', e.target.value)} />
            </Champ>
            <div className="grid gap-3 sm:grid-cols-2">
                <Champ id="an-lien" libelle="Lien (facultatif)" erreur={errors.lien} aide="Page du portail (/abonnements) ou adresse https.">
                    <input id="an-lien" className={styleSaisie} value={data.lien} onChange={(e) => setData('lien', e.target.value)} placeholder="/support" />
                </Champ>
                <Champ id="an-libelle" libelle="Texte du lien" erreur={errors.libelle_lien}>
                    <input id="an-libelle" className={styleSaisie} value={data.libelle_lien} maxLength={60} disabled={!data.lien} onChange={(e) => setData('libelle_lien', e.target.value)} placeholder="En savoir plus" />
                </Champ>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                <Champ id="an-debut" libelle="Affichée à partir du" erreur={errors.debut_le}>
                    <input id="an-debut" type="datetime-local" className={styleSaisie} value={data.debut_le} onChange={(e) => setData('debut_le', e.target.value)} />
                </Champ>
                <Champ id="an-fin" libelle="Jusqu’au (facultatif)" erreur={errors.fin_le} aide="Vide : jusqu’au retrait.">
                    <input id="an-fin" type="datetime-local" className={styleSaisie} value={data.fin_le} min={data.debut_le} onChange={(e) => setData('fin_le', e.target.value)} />
                </Champ>
            </div>

            <fieldset className="space-y-3 rounded-carte border border-bordure p-4">
                <legend className="px-1 text-xs font-semibold text-texte">Destinataires</legend>
                <div className="flex flex-wrap gap-4 text-sm">
                    <label className="flex items-center gap-2"><input type="radio" checked={!cibleOrganisations} onChange={() => setCibleOrganisations(false)} /> Toutes les organisations</label>
                    <label className="flex items-center gap-2"><input type="radio" checked={cibleOrganisations} onChange={() => setCibleOrganisations(true)} /> Certaines organisations</label>
                </div>
                {cibleOrganisations && (
                    <div className="grid max-h-40 gap-1 overflow-y-auto rounded-champ bg-fond p-2 sm:grid-cols-2">
                        {organisations.map((o) => (
                            <label key={o.id} className="flex items-center gap-2 text-sm text-texte">
                                <input type="checkbox" checked={data.organisation_ids.includes(o.id)} onChange={() => basculer('organisation_ids', o.id)} /> {o.nom}
                            </label>
                        ))}
                    </div>
                )}
                <div>
                    <p className="text-xs text-secondaire">Rôles (aucun coché : tout le monde)</p>
                    <div className="mt-1 flex flex-wrap gap-4 text-sm">
                        {roles.map((r) => (
                            <label key={r} className="flex items-center gap-2 text-texte">
                                <input type="checkbox" checked={data.roles.includes(r)} onChange={() => basculer('roles', r)} /> {LIBELLES_ROLES_PORTAIL[r] ?? r}
                            </label>
                        ))}
                    </div>
                </div>
                {(errors.organisation_ids || errors.roles) && <p className="text-xs font-medium text-erreur">{errors.organisation_ids || errors.roles}</p>}
                <label className="flex items-center gap-2 text-sm text-texte">
                    <input type="checkbox" checked={data.dans_la_cloche} disabled={Boolean(annonce?.diffuseeLe)} onChange={(e) => setData('dans_la_cloche', e.target.checked)} />
                    Envoyer aussi dans la cloche {annonce?.diffuseeLe ? '(déjà envoyée)' : '(au début de l’affichage)'}
                </label>
            </fieldset>

            <div>
                <p className="mb-2 text-xs font-semibold text-texte">Aperçu</p>
                <Annonce annonce={{ id: 0, titre: data.titre || 'Titre de l’annonce', texte: data.texte || 'Texte de l’annonce.', niveau: data.niveau, lien: data.lien || null, libelleLien: data.libelle_lien || 'En savoir plus', lienExterne: !!data.lien && !data.lien.startsWith('/') }} />
            </div>
        </Modale>
    );
}

/** Back-office : annonces du lanceur (F-15). */
export default function Annonces({ annonces, organisations, roles }) {
    const [edition, setEdition] = useState(undefined); // undefined : fermé ; null : création ; objet : modification
    const fermer = useCallback(() => setEdition(undefined), []);

    const cible = (a) => [
        a.organisations ? a.organisations.join(', ') : 'Toutes les organisations',
        a.roles.length ? a.roles.map((r) => LIBELLES_ROLES_PORTAIL[r] ?? r).join(', ') : null,
    ].filter(Boolean).join(' · ');

    return (
        <LayoutPortail espace="admin">
            <Head title="Annonces" />
            <div className="mx-auto max-w-5xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">Annonces</h1>
                        <p className="mt-1 text-sm text-secondaire">Nouveautés et informations affichées sur le lanceur des clients. Chacun peut masquer celles qu’il a lues.</p>
                    </div>
                    <button type="button" onClick={() => setEdition(null)} className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce">
                        + Nouvelle annonce
                    </button>
                </div>

                {annonces.length === 0 ? (
                    <p className="mt-6 rounded-carte border border-dashed border-bordure p-8 text-center text-sm text-secondaire">Aucune annonce publiée.</p>
                ) : (
                    <ul className="mt-6 space-y-3">
                        {annonces.map((a) => {
                            const [libelle, type] = ETATS[a.etat];
                            return (
                                <li key={a.id} className={`rounded-carte border border-bordure bg-white p-4 ${a.etat === 'retiree' || a.etat === 'terminee' ? 'opacity-60' : ''}`}>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge type={type}>{libelle}</Badge>
                                                <span className="text-xs font-semibold text-secondaire uppercase">{NIVEAUX_ANNONCE[a.niveau]?.libelle}</span>
                                                <span className="font-semibold text-encre">{a.titre}</span>
                                            </div>
                                            <p className="mt-1 line-clamp-2 text-sm text-texte">{a.texte}</p>
                                            <p className="mt-2 text-xs text-secondaire">
                                                Du {formaterDate(a.debutLe)} {heure(a.debutLe)}{a.finLe ? ` au ${formaterDate(a.finLe)} ${heure(a.finLe)}` : ', sans date de fin'} · {cible(a)}
                                                {a.dansLaCloche && (a.diffuseeLe ? ' · envoyée dans la cloche' : ' · cloche au début')} · masquée par {a.fermetures} personne(s)
                                            </p>
                                        </div>
                                        {a.etat !== 'retiree' && a.etat !== 'terminee' && (
                                            <span className="flex gap-1.5">
                                                <button type="button" onClick={() => setEdition(a)} className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-primaire hover:bg-primaire-clair">Modifier</button>
                                                <button
                                                    type="button"
                                                    onClick={async () => (await confirmer({ titre: `Retirer « ${a.titre} » ?`, message: 'Elle disparaît aussitôt du lanceur. Les notifications déjà envoyées dans la cloche restent dans l’historique.', libelle: 'Retirer l’annonce', danger: true })) && router.post(`/admin/annonces/${a.id}/retirer`, {}, { preserveScroll: true })}
                                                    className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-erreur hover:bg-erreur-clair"
                                                >
                                                    Retirer
                                                </button>
                                            </span>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>
            {edition !== undefined && <ModaleAnnonce annonce={edition} organisations={organisations} roles={roles} onFermer={fermer} />}
        </LayoutPortail>
    );
}
