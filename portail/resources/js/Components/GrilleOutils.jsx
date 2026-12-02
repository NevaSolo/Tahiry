import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import CarteOutil from './CarteOutil';
import Icone from './Icone';
import IconeOutil from './IconeOutil';
import { useTraduction } from '../lib/traduction';

/** Étoile de favori, posée sur la carte (pas à l'intérieur du lien : un bouton ne s'imbrique pas dans un lien). */
function Etoile({ outil }) {
    const [envoi, setEnvoi] = useState(false);
    const t = useTraduction();
    return (
        <button
            type="button"
            disabled={envoi}
            onClick={() => router.post(`/outils/${outil.code}/epingle`, {}, { preserveScroll: true, onStart: () => setEnvoi(true), onFinish: () => setEnvoi(false) })}
            className={`absolute top-3 right-3 z-10 flex h-8 w-8 items-center justify-center rounded-full transition hover:bg-fond focus:outline-none focus-visible:ring-2 focus-visible:ring-primaire ${outil.epingle ? 'text-accent' : 'text-bordure hover:text-accent'}`}
            aria-pressed={outil.epingle}
            aria-label={outil.epingle ? t('Retirer :outil des favoris', { outil: outil.nom }) : t('Ajouter :outil aux favoris', { outil: outil.nom })}
            title={outil.epingle ? t('Retirer des favoris') : t('Ajouter aux favoris')}
        >
            <svg viewBox="0 0 24 24" className="h-5 w-5" fill={outil.epingle ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <path strokeLinejoin="round" d="m12 3.5 2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9L12 3.5Z" />
            </svg>
        </button>
    );
}

function Grille({ outils, onOuvrirFiche }) {
    return (
        <ul className="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {outils.map((outil) => (
                <li key={outil.code} className="relative">
                    <CarteOutil outil={outil} onOuvrirFiche={onOuvrirFiche} />
                    {outil.etat === 'actif' && <Etoile outil={outil} />}
                </li>
            ))}
        </ul>
    );
}

/** Liste réordonnable : glisser-déposer à la souris, boutons ↑ ↓ au clavier et au doigt. */
function ListeReordonnable({ titre, codes, parCode, onChange }) {
    const [glisse, setGlisse] = useState(null);
    const t = useTraduction();

    const deplacer = (code, vers) => {
        const de = codes.indexOf(code);
        if (vers < 0 || vers >= codes.length || de === vers) return;
        const copie = [...codes];
        copie.splice(de, 1);
        copie.splice(vers, 0, code);
        onChange(copie);
    };

    if (codes.length === 0) return null;

    return (
        <div className="mt-4">
            <h3 className="text-xs font-semibold tracking-wide text-secondaire uppercase">{titre}</h3>
            <ol className="mt-2 space-y-2">
                {codes.map((code, i) => {
                    const o = parCode[code];
                    return (
                        <li
                            key={code}
                            draggable
                            onDragStart={(e) => {
                                setGlisse(code);
                                e.dataTransfer.effectAllowed = 'move';
                            }}
                            onDragOver={(e) => {
                                e.preventDefault();
                                if (glisse && glisse !== code) deplacer(glisse, i);
                            }}
                            onDragEnd={() => setGlisse(null)}
                            className={`flex cursor-grab items-center gap-3 rounded-carte border bg-white px-3 py-2.5 active:cursor-grabbing ${glisse === code ? 'border-primaire opacity-60 shadow-md' : 'border-bordure'}`}
                        >
                            <span className="text-secondaire" aria-hidden="true">⋮⋮</span>
                            <IconeOutil code={o.sigle} couleur={o.couleur} taille={28} attenue={o.etat !== 'actif'} />
                            <span className="flex-1 text-sm font-semibold text-encre">{o.nom}</span>
                            <span className="flex gap-1">
                                <button type="button" onClick={() => deplacer(code, i - 1)} disabled={i === 0} aria-label={t('Monter :outil', { outil: o.nom })} className="flex h-8 w-8 items-center justify-center rounded-champ border border-bordure text-texte hover:bg-fond disabled:opacity-30">↑</button>
                                <button type="button" onClick={() => deplacer(code, i + 1)} disabled={i === codes.length - 1} aria-label={t('Descendre :outil', { outil: o.nom })} className="flex h-8 w-8 items-center justify-center rounded-champ border border-bordure text-texte hover:bg-fond disabled:opacity-30">↓</button>
                            </span>
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}

/**
 * Outils du lanceur (F-13) : favoris en tête, ordre personnel mémorisé, mode « Réorganiser ».
 * Les favoris restent groupés en tête ; on réordonne à l'intérieur de chaque groupe.
 */
export default function GrilleOutils({ outils, recherche, onOuvrirFiche }) {
    const [edition, setEdition] = useState(null); // { favoris: codes[], autres: codes[] } pendant la réorganisation
    const [enregistrement, setEnregistrement] = useState(false);
    const t = useTraduction();
    const parCode = useMemo(() => Object.fromEntries(outils.map((o) => [o.code, o])), [outils]);

    const terme = recherche.trim().toLowerCase();
    const filtres = terme ? outils.filter((o) => `${o.nom} ${o.description}`.toLowerCase().includes(terme)) : outils;
    const favoris = filtres.filter((o) => o.epingle);
    const autres = filtres.filter((o) => !o.epingle);

    const commencer = () => setEdition({ favoris: outils.filter((o) => o.epingle).map((o) => o.code), autres: outils.filter((o) => !o.epingle).map((o) => o.code) });
    const terminer = () =>
        router.put('/outils/ordre', { codes: [...edition.favoris, ...edition.autres] }, {
            preserveScroll: true,
            onStart: () => setEnregistrement(true),
            onFinish: () => setEnregistrement(false),
            onSuccess: () => setEdition(null),
        });

    if (edition) {
        return (
            <div className="mt-3 rounded-carte border border-primaire/30 bg-primaire-clair/30 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-texte">{t('Faites glisser les outils, ou utilisez les flèches. Les favoris restent en tête.')}</p>
                    <span className="flex gap-2">
                        <button type="button" onClick={() => router.delete('/outils/ordre', { preserveScroll: true, onSuccess: () => setEdition(null) })} className="rounded-champ px-3 py-2 text-sm font-semibold text-secondaire hover:text-encre">
                            {t('Ordre par défaut')}
                        </button>
                        <button type="button" onClick={() => setEdition(null)} className="rounded-champ border border-bordure bg-white px-3 py-2 text-sm font-semibold text-encre hover:bg-fond">
                            {t('Annuler')}
                        </button>
                        <button type="button" onClick={terminer} disabled={enregistrement} className="rounded-champ bg-primaire px-4 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-60">
                            {enregistrement ? t('Enregistrement…') : t('Terminé')}
                        </button>
                    </span>
                </div>
                <ListeReordonnable titre={t('Favoris')} codes={edition.favoris} parCode={parCode} onChange={(c) => setEdition((e) => ({ ...e, favoris: c }))} />
                <ListeReordonnable titre={edition.favoris.length ? t('Autres outils') : t('Outils')} codes={edition.autres} parCode={parCode} onChange={(c) => setEdition((e) => ({ ...e, autres: c }))} />
            </div>
        );
    }

    if (filtres.length === 0) {
        return <p className="mt-6 rounded-carte border border-dashed border-bordure p-6 text-center text-sm text-secondaire">{t('Aucun outil ne correspond à « :recherche ».', { recherche })}</p>;
    }

    return (
        <>
            <div className="mt-2 flex justify-end">
                {!terme && outils.length > 1 && (
                    <button type="button" onClick={commencer} className="inline-flex items-center gap-1.5 text-xs font-semibold text-primaire hover:underline">
                        <Icone nom="grille" className="h-3.5 w-3.5" /> {t('Réorganiser')}
                    </button>
                )}
            </div>
            {favoris.length > 0 && (
                <>
                    <h3 className="mt-1 text-xs font-semibold tracking-wide text-secondaire uppercase">{t('Favoris')}</h3>
                    <Grille outils={favoris} onOuvrirFiche={onOuvrirFiche} />
                    {autres.length > 0 && <h3 className="mt-6 text-xs font-semibold tracking-wide text-secondaire uppercase">{t('Autres outils')}</h3>}
                </>
            )}
            {autres.length > 0 && <Grille outils={autres} onOuvrirFiche={onOuvrirFiche} />}
            {favoris.length === 0 && outils.some((o) => o.etat === 'actif') && !terme && (
                <p className="mt-3 text-xs text-secondaire">{t('Astuce : cliquez sur l’étoile d’un outil pour l’épingler en tête de liste.')}</p>
            )}
        </>
    );
}
