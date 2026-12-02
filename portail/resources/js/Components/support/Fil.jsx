import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Badge from '../Badge';
import { ilYa, tailleLisible } from '../../lib/format';
import { useTraduction } from '../../lib/traduction';

export const STATUTS_SUPPORT = {
    ouvert: ['En attente de réponse', 'info'],
    en_cours: ['En cours', 'avertissement'],
    attente_client: ['Réponse reçue', 'accent'],
    resolu: ['Résolue', 'succes'],
};

export function StatutSupport({ statut, vueEquipe = false }) {
    const t = useTraduction();
    const [libelle, type] = STATUTS_SUPPORT[statut] ?? [statut, 'neutre'];
    // Côté équipe, « ouvert » = c'est à nous de répondre
    const texte = vueEquipe ? { ouvert: 'À traiter', attente_client: 'Attente client' }[statut] ?? libelle : libelle;
    return <Badge type={type}>{t(texte)}</Badge>;
}

const taille = (o) => (o > 1048576 ? `${(o / 1048576).toFixed(1)} Mo` : `${Math.max(1, Math.round(o / 1024))} Ko`);

/** Fil d'échange d'une demande d'assistance. */
export function Fil({ messages, vueEquipe = false }) {
    const t = useTraduction();
    return (
        <ol className="space-y-4">
            {messages.map((m) => {
                const aDroite = vueEquipe ? m.deLEquipe : !m.deLEquipe;
                const couleurs = m.interne
                    ? 'border-dashed border-accent bg-accent-clair/50'
                    : m.deLEquipe
                      ? 'border-primaire/30 bg-primaire-clair/40'
                      : 'border-bordure bg-white';
                return (
                    <li key={m.id} className={`flex ${aDroite ? 'justify-end' : 'justify-start'}`}>
                        <article className={`w-full max-w-[42rem] rounded-carte border p-4 ${couleurs}`}>
                            <header className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <span className="font-semibold text-encre">
                                    {m.auteur}
                                    {m.interne && <span className="ml-2 font-bold text-accent-fonce">{t('Note interne · invisible du client')}</span>}
                                </span>
                                <time dateTime={m.creeLe} className="text-secondaire" title={new Date(m.creeLe).toLocaleString('fr-FR')}>{ilYa(m.creeLe, t.langue)}</time>
                            </header>
                            <p className="mt-2 text-sm whitespace-pre-line break-words text-texte">{m.corps}</p>
                            {m.piece && (
                                <a href={m.piece.url} target="_blank" rel="noopener" className="mt-3 block">
                                    {m.piece.image ? (
                                        <img src={m.piece.url} alt={m.piece.nom} className="max-h-72 rounded-champ border border-bordure object-contain" loading="lazy" />
                                    ) : null}
                                    <span className="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-primaire hover:underline">
                                        📎 {m.piece.nom} ({taille(m.piece.taille)})
                                    </span>
                                </a>
                            )}
                        </article>
                    </li>
                );
            })}
        </ol>
    );
}

/** Choix d'une pièce jointe : bouton, ou capture d'écran collée (Ctrl+V) dans le texte. */
export function ChampPiece({ piece, onChange, erreur, contraintes, id = 'piece' }) {
    const entree = useRef(null);
    const t = useTraduction();
    const [refus, setRefus] = useState(null);

    // Choisie ou collée (Ctrl+V) : une pièce trop lourde est retirée avant l'envoi, avec une explication
    useEffect(() => {
        if (piece && piece.size > contraintes.tailleMaxKo * 1024) {
            setRefus(t('« :nom » pèse :taille : la limite est de :limite. Réduisez la capture ou recadrez-la.', { nom: piece.name, taille: taille(piece.size), limite: tailleLisible(contraintes.tailleMaxKo) }));
            onChange(null);
            if (entree.current) entree.current.value = '';
        } else if (piece) {
            setRefus(null);
        }
    }, [piece]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <div>
            <input
                ref={entree}
                id={id}
                type="file"
                className="sr-only"
                accept={contraintes.types.split(',').map((x) => (x === 'pdf' ? 'application/pdf' : `image/${x === 'jpg' ? 'jpeg' : x}`)).join(',')}
                onChange={(e) => onChange(e.target.files[0] ?? null)}
            />
            {piece ? (
                <span className="inline-flex items-center gap-2 rounded-champ bg-fond px-3 py-1.5 text-xs text-encre">
                    📎 {piece.name} ({taille(piece.size)})
                    <button type="button" onClick={() => { onChange(null); entree.current.value = ''; }} className="font-bold text-secondaire hover:text-erreur" aria-label={t('Retirer la pièce jointe')}>
                        ×
                    </button>
                </span>
            ) : (
                <label htmlFor={id} className="cursor-pointer text-xs font-semibold text-primaire hover:underline">
                    {t('+ Joindre une capture d’écran ou un PDF')}
                </label>
            )}
            <span className="ml-2 text-xs text-secondaire">{piece ? '' : t('(ou collez une capture avec Ctrl+V · :limite max.)', { limite: tailleLisible(contraintes.tailleMaxKo) })}</span>
            {(refus || erreur) && <p role="alert" className="mt-1 text-xs font-medium text-erreur">{refus || erreur}</p>}
        </div>
    );
}

/** Récupère une image collée dans un champ de texte. */
export function imageCollee(evenement) {
    const element = [...(evenement.clipboardData?.items ?? [])].find((i) => i.kind === 'file' && i.type.startsWith('image/'));
    const fichier = element?.getAsFile();
    if (!fichier) return null;
    const extension = fichier.type.split('/')[1] === 'jpeg' ? 'jpg' : fichier.type.split('/')[1];
    return new File([fichier], `capture-${new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-')}.${extension}`, { type: fichier.type });
}

/** Formulaire de réponse (client ou équipe). */
export function FormulaireReponse({ adresse, contraintes, vueEquipe = false, placeholder }) {
    const { data, setData, post, processing, errors, reset, progress } = useForm({ corps: '', piece: null, interne: false });
    const [focus, setFocus] = useState(false);
    const t = useTraduction();

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                post(adresse, { preserveScroll: true, forceFormData: true, onSuccess: () => reset() });
            }}
            className={`rounded-carte border bg-white p-4 ${data.interne ? 'border-dashed border-accent' : focus ? 'border-primaire' : 'border-bordure'}`}
        >
            <label htmlFor="reponse" className="sr-only">{t('Votre message')}</label>
            <textarea
                id="reponse"
                rows={4}
                value={data.corps}
                onChange={(e) => setData('corps', e.target.value)}
                onFocus={() => setFocus(true)}
                onBlur={() => setFocus(false)}
                onPaste={(e) => {
                    const image = imageCollee(e);
                    if (image) {
                        e.preventDefault();
                        setData('piece', image);
                    }
                }}
                maxLength={5000}
                placeholder={data.interne ? t('Note pour l’équipe (le client ne la verra pas)…') : placeholder}
                className="w-full resize-y border-0 p-0 text-sm text-encre focus:ring-0 focus:outline-none"
            />
            {errors.corps && <p className="text-xs font-medium text-erreur">{errors.corps}</p>}
            <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-bordure pt-3">
                <ChampPiece piece={data.piece} onChange={(f) => setData('piece', f)} erreur={errors.piece} contraintes={contraintes} id="piece-reponse" />
                <span className="flex items-center gap-3">
                    {vueEquipe && (
                        <label className="flex items-center gap-2 text-xs font-semibold text-accent-fonce">
                            <input type="checkbox" checked={data.interne} onChange={(e) => setData('interne', e.target.checked)} />
                            {t('Note interne')}
                        </label>
                    )}
                    <button type="submit" disabled={processing || !data.corps.trim()} className="rounded-champ bg-primaire px-4 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-50">
                        {processing ? `${t('Envoi…')}${progress ? ` ${progress.percentage} %` : ''}` : data.interne ? t('Ajouter la note') : t('Envoyer')}
                    </button>
                </span>
            </div>
        </form>
    );
}
