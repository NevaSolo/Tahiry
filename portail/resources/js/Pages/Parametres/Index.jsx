import { Head, router, useForm, usePage } from '@inertiajs/react';
import { confirmer } from '../../Components/Confirmation';
import { useRef, useState } from 'react';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { tailleLisible } from '../../lib/format';

const styleSaisie = 'h-10 w-full rounded-champ border bg-white px-3 text-sm text-encre focus:outline-none';
const styleCourt = styleSaisie.replace('w-full', 'w-40');
const bordure = (erreur) => (erreur ? 'border-erreur' : 'border-bordure focus:border-primaire');

function Champ({ id, libelle, erreur, aide, ...props }) {
    return (
        <div>
            <label htmlFor={id} className="block text-xs font-semibold text-texte">{libelle}</label>
            <input id={id} {...props} className={`mt-1 ${styleSaisie} ${bordure(erreur)}`} />
            {aide && !erreur && <p className="mt-1 text-xs text-secondaire">{aide}</p>}
            {erreur && <p className="mt-1 text-xs font-medium text-erreur">{erreur}</p>}
        </div>
    );
}

function Carte({ titre, description, children }) {
    return (
        <section className="rounded-carte border border-bordure bg-white">
            <div className="border-b border-bordure px-5 py-4">
                <h2 className="text-base font-bold text-encre">{titre}</h2>
                {description && <p className="mt-0.5 text-sm text-secondaire">{description}</p>}
            </div>
            <div className="p-5">{children}</div>
        </section>
    );
}

function Profil({ organisation, fuseaux }) {
    const { data, setData, patch, processing, errors, isDirty } = useForm({
        nom: organisation.nom,
        nif: organisation.nif ?? '',
        stat: organisation.stat ?? '',
        adresse: organisation.adresse ?? '',
        telephone: organisation.telephone ?? '',
        email: organisation.email ?? '',
        fuseau_horaire: organisation.fuseauHoraire,
    });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                patch('/parametres/profil', { preserveScroll: true });
            }}
            noValidate
            className="space-y-4"
        >
            <Champ id="pa-nom" libelle="Raison sociale" value={data.nom} erreur={errors.nom} onChange={(e) => setData('nom', e.target.value)} aide="Reprise sur les factures et dans les outils." />
            <div className="grid gap-3 sm:grid-cols-2">
                <Champ id="pa-nif" libelle="NIF" inputMode="numeric" value={data.nif} erreur={errors.nif} onChange={(e) => setData('nif', e.target.value)} />
                <Champ id="pa-stat" libelle="STAT" inputMode="numeric" value={data.stat} erreur={errors.stat} onChange={(e) => setData('stat', e.target.value)} />
            </div>
            <Champ id="pa-adresse" libelle="Adresse" value={data.adresse} erreur={errors.adresse} onChange={(e) => setData('adresse', e.target.value)} />
            <div className="grid gap-3 sm:grid-cols-2">
                <Champ id="pa-tel" libelle="Téléphone" type="tel" value={data.telephone} erreur={errors.telephone} onChange={(e) => setData('telephone', e.target.value)} placeholder="+261 20 22 000 00" />
                <Champ id="pa-email" libelle="E-mail de contact" type="email" value={data.email} erreur={errors.email} onChange={(e) => setData('email', e.target.value)} />
            </div>
            <div>
                <label htmlFor="pa-fuseau" className="block text-xs font-semibold text-texte">Fuseau horaire</label>
                <select id="pa-fuseau" className={`mt-1 ${styleSaisie} ${bordure(errors.fuseau_horaire)}`} value={data.fuseau_horaire} onChange={(e) => setData('fuseau_horaire', e.target.value)}>
                    {Object.entries(fuseaux).map(([code, libelle]) => (
                        <option key={code} value={code}>{libelle}</option>
                    ))}
                </select>
                <p className="mt-1 text-xs text-secondaire">Transmis aux outils pour l’affichage des dates et heures.</p>
            </div>
            <div className="flex items-center gap-3">
                <button type="submit" disabled={processing || !isDirty} className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-50">
                    {processing ? 'Enregistrement…' : 'Enregistrer'}
                </button>
                <span className="text-xs text-secondaire">Code {organisation.code} · le type d’organisation se change auprès de Tahiry.</span>
            </div>
        </form>
    );
}

function Logo({ organisation, tailleMaxKo }) {
    const fichier = useRef(null);
    const { errors } = usePage().props;
    const [processing, setProcessing] = useState(false);
    const [progress, setProgress] = useState(null);
    const [erreurLocale, setErreurLocale] = useState(null);
    const limite = tailleLisible(tailleMaxKo);

    const envoyer = (f) => {
        // Vérifié avant l'envoi : un fichier trop lourd serait refusé par le serveur sans explication
        if (f.size > tailleMaxKo * 1024) {
            setErreurLocale(`Ce fichier pèse ${tailleLisible(Math.ceil(f.size / 1024))} : le logo ne doit pas dépasser ${limite}. Réduisez l’image ou exportez-la en PNG ou WebP.`);
            fichier.current.value = '';
            return;
        }
        if (!['image/png', 'image/jpeg', 'image/webp'].includes(f.type)) {
            setErreurLocale('Format accepté : PNG, JPEG ou WebP.');
            fichier.current.value = '';
            return;
        }
        setErreurLocale(null);
        router.post('/parametres/logo', { logo: f }, {
            preserveScroll: true,
            forceFormData: true,
            onStart: () => setProcessing(true),
            onProgress: (p) => setProgress(p),
            onFinish: () => {
                setProcessing(false);
                setProgress(null);
                fichier.current.value = '';
            },
        });
    };

    return (
        <div>
            <div className="flex h-32 items-center justify-center rounded-carte border border-dashed border-bordure bg-fond p-4">
                {organisation.logo ? (
                    <img src={organisation.logo} alt={`Logo de ${organisation.nom}`} className="max-h-full max-w-full object-contain" />
                ) : (
                    <span className="text-sm text-secondaire">Aucun logo</span>
                )}
            </div>
            <input
                ref={fichier}
                id="pa-logo"
                type="file"
                accept="image/png,image/jpeg,image/webp"
                className="sr-only"
                onChange={(e) => e.target.files[0] && envoyer(e.target.files[0])}
            />
            <div className="mt-3 flex flex-wrap gap-2">
                <label htmlFor="pa-logo" className={`cursor-pointer rounded-champ border border-bordure px-3 py-2 text-sm font-semibold text-primaire hover:bg-primaire-clair ${processing ? 'pointer-events-none opacity-60' : ''}`}>
                    {processing ? `Envoi… ${progress?.percentage ?? ''}%` : organisation.logo ? 'Remplacer' : 'Ajouter un logo'}
                </label>
                {organisation.logo && (
                    <button
                        type="button"
                        onClick={async () => (await confirmer({ titre: 'Retirer le logo ?', message: 'L’en-tête du portail affichera de nouveau le nom de l’organisation seul.', libelle: 'Retirer le logo', danger: true })) && router.delete('/parametres/logo', { preserveScroll: true })}
                        className="rounded-champ border border-bordure px-3 py-2 text-sm font-semibold text-erreur hover:bg-erreur-clair"
                    >
                        Retirer
                    </button>
                )}
            </div>
            <p className="mt-2 text-xs text-secondaire">PNG, JPEG ou WebP, {limite} maximum. Affiché dans l’en-tête du portail.</p>
            {(erreurLocale || errors.logo) && <p role="alert" className="mt-1 text-xs font-medium text-erreur">{erreurLocale || errors.logo}</p>}
        </div>
    );
}

function LigneAgence({ agence }) {
    const [edition, setEdition] = useState(false);
    const { data, setData, patch, processing, errors, reset } = useForm({ nom: agence.nom, region: agence.region ?? '' });

    if (edition) {
        return (
            <li className="py-3">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        patch(`/parametres/agences/${agence.id}`, { preserveScroll: true, onSuccess: () => setEdition(false) });
                    }}
                    className="flex flex-wrap items-start gap-2"
                >
                    <div className="min-w-48 flex-1">
                        <input aria-label="Nom de l’agence" className={`${styleSaisie} ${bordure(errors.nom)}`} value={data.nom} onChange={(e) => setData('nom', e.target.value)} autoFocus />
                        {errors.nom && <p className="mt-1 text-xs font-medium text-erreur">{errors.nom}</p>}
                    </div>
                    <input aria-label="Région" className={`${styleCourt} ${bordure(errors.region)}`} value={data.region} onChange={(e) => setData('region', e.target.value)} placeholder="Région" />
                    <button type="submit" disabled={processing} className="h-10 rounded-champ bg-primaire px-3 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-60">Enregistrer</button>
                    <button type="button" onClick={() => { reset(); setEdition(false); }} className="h-10 rounded-champ border border-bordure px-3 text-sm font-semibold text-encre hover:bg-fond">Annuler</button>
                </form>
            </li>
        );
    }

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
            <span>
                <span className="font-semibold text-encre">{agence.nom}</span>
                {agence.region && <span className="text-secondaire"> · {agence.region}</span>}
                <span className="block text-xs text-secondaire">{agence.utilisateurs} utilisateur(s) rattaché(s)</span>
            </span>
            <span className="flex gap-1.5">
                <button type="button" onClick={() => setEdition(true)} className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-primaire hover:bg-primaire-clair">Renommer</button>
                <button
                    type="button"
                    disabled={agence.utilisateurs > 0}
                    title={agence.utilisateurs > 0 ? 'Rattachez d’abord ses utilisateurs à une autre agence' : undefined}
                    onClick={async () => (await confirmer({ titre: `Supprimer l’agence « ${agence.nom} » ?`, message: 'Aucun utilisateur n’y est rattaché. Cette suppression est définitive.', libelle: 'Supprimer l’agence', danger: true })) && router.delete(`/parametres/agences/${agence.id}`, { preserveScroll: true })}
                    className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-erreur hover:bg-erreur-clair disabled:cursor-not-allowed disabled:opacity-40"
                >
                    Supprimer
                </button>
            </span>
        </li>
    );
}

function Agences({ agences }) {
    const { data, setData, post, processing, errors, reset } = useForm({ nom: '', region: '' });

    return (
        <>
            {agences.length === 0 ? (
                <p className="text-sm text-secondaire">Aucune agence. Les agences permettent de rattacher chaque utilisateur à un site ; les outils les reçoivent.</p>
            ) : (
                <ul className="-my-3 divide-y divide-bordure">
                    {agences.map((a) => (
                        <LigneAgence key={a.id} agence={a} />
                    ))}
                </ul>
            )}
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    post('/parametres/agences', { preserveScroll: true, onSuccess: () => reset() });
                }}
                className="mt-5 flex flex-wrap items-start gap-2 border-t border-bordure pt-5"
            >
                <div className="min-w-48 flex-1">
                    <input id="ag-nom" aria-label="Nom de la nouvelle agence" className={`${styleSaisie} ${bordure(errors.nom)}`} value={data.nom} onChange={(e) => setData('nom', e.target.value)} placeholder="Nouvelle agence (ex. Toamasina)" />
                    {errors.nom && <p className="mt-1 text-xs font-medium text-erreur">{errors.nom}</p>}
                </div>
                <input id="ag-region" aria-label="Région" className={`${styleCourt} ${bordure(errors.region)}`} value={data.region} onChange={(e) => setData('region', e.target.value)} placeholder="Région" />
                <button type="submit" disabled={processing} className="h-10 rounded-champ bg-primaire px-4 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-60">Ajouter</button>
            </form>
        </>
    );
}

/** Paramètres de l'organisation (F-20, F-24) : profil, logo, agences. */
export default function Parametres({ organisation, agences, fuseaux, tailleLogoKo }) {
    return (
        <LayoutPortail>
            <Head title="Paramètres" />
            <div className="mx-auto max-w-5xl">
                <h1 className="text-2xl font-bold text-encre">Paramètres</h1>
                <p className="mt-1 text-sm text-secondaire">Profil de {organisation.nom} et organisation en agences.</p>

                <div className="mt-6 grid gap-6 lg:grid-cols-3">
                    <div className="lg:col-span-2">
                        <Carte titre="Profil de l’organisation" description="Identité légale et contacts.">
                            <Profil organisation={organisation} fuseaux={fuseaux} />
                        </Carte>
                    </div>
                    <Carte titre="Logo">
                        <Logo organisation={organisation} tailleMaxKo={tailleLogoKo} />
                    </Carte>
                </div>

                <div className="mt-6">
                    <Carte titre={`Agences (${agences.length})`} description="Sites ou succursales. Le rattachement d’un utilisateur se fait dans l’écran Utilisateurs.">
                        <Agences agences={agences} />
                    </Carte>
                </div>
            </div>
        </LayoutPortail>
    );
}
