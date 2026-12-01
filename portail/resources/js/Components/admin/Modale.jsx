import { useEffect, useRef } from 'react';
import Icone from '../Icone';

/** Fenêtre de dialogue centrée avec formulaire (back-office). */
export default function Modale({ titre, sousTitre, onFermer, onValider, libelleValider, enCours, danger = false, largeur = 'max-w-lg', children }) {
    const boite = useRef(null);

    useEffect(() => {
        boite.current?.querySelector('input, select, textarea')?.focus();
        const echap = (e) => e.key === 'Escape' && onFermer();
        document.addEventListener('keydown', echap);
        return () => document.removeEventListener('keydown', echap);
    }, [onFermer]);

    return (
        <div className="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="titre-modale">
            <div className="fixed inset-0 bg-encre/40" onClick={onFermer} />
            <form
                ref={boite}
                onSubmit={(e) => {
                    e.preventDefault();
                    onValider();
                }}
                noValidate
                className={`relative w-full ${largeur} rounded-carte bg-white shadow-2xl`}
            >
                <div className="flex items-start justify-between gap-3 border-b border-bordure p-5">
                    <div>
                        <h2 id="titre-modale" className="text-lg font-bold text-encre">{titre}</h2>
                        {sousTitre && <p className="mt-1 text-sm text-secondaire">{sousTitre}</p>}
                    </div>
                    <button type="button" onClick={onFermer} className="text-secondaire hover:text-encre" aria-label="Fermer">
                        <Icone nom="fermer" className="h-5 w-5" />
                    </button>
                </div>
                <div className="space-y-4 p-5">{children}</div>
                <div className="flex justify-end gap-2 border-t border-bordure p-4">
                    <button type="button" onClick={onFermer} className="rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-encre hover:bg-fond">
                        Annuler
                    </button>
                    <button
                        type="submit"
                        disabled={enCours}
                        className={`rounded-champ px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60 ${danger ? 'bg-erreur hover:opacity-90' : 'bg-primaire hover:bg-primaire-fonce'}`}
                    >
                        {enCours ? 'Enregistrement…' : libelleValider}
                    </button>
                </div>
            </form>
        </div>
    );
}

export function Champ({ id, libelle, erreur, aide, children }) {
    return (
        <div>
            <label htmlFor={id} className="block text-xs font-semibold text-texte">{libelle}</label>
            <div className="mt-1">{children}</div>
            {aide && !erreur && <p className="mt-1 text-xs text-secondaire">{aide}</p>}
            {erreur && <p className="mt-1 text-xs font-medium text-erreur">{erreur}</p>}
        </div>
    );
}

export const styleSaisie = 'h-10 w-full rounded-champ border border-bordure bg-white px-3 text-sm text-encre focus:border-primaire focus:outline-none';
