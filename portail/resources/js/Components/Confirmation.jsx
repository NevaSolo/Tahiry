import { useEffect, useRef, useState } from 'react';
import { useTraduction } from '../lib/traduction';
import Icone from './Icone';

/**
 * Confirmation aux couleurs du portail, à la place de window.confirm().
 *
 *   if (await confirmer({ titre: 'Retirer le logo ?', message: '…', libelle: 'Retirer', danger: true })) { … }
 *
 * Le composant <DialogueConfirmation /> est monté une fois dans LayoutPortail.
 */
let ouvrir = null;

export function confirmer({ titre, message = null, libelle = 'Confirmer', danger = false }) {
    return new Promise((resolve) => {
        // Filet de sécurité si la mise en page n'est pas montée
        if (!ouvrir) return resolve(window.confirm([titre, message].filter(Boolean).join('\n\n')));
        ouvrir({ titre, message, libelle, danger, resolve });
    });
}

export default function DialogueConfirmation() {
    const [demande, setDemande] = useState(null);
    const boutonValider = useRef(null);
    const boutonAnnuler = useRef(null);
    const t = useTraduction();

    useEffect(() => {
        ouvrir = setDemande;
        return () => {
            ouvrir = null;
        };
    }, []);

    const repondre = (valeur) => {
        demande?.resolve(valeur);
        setDemande(null);
    };

    useEffect(() => {
        if (!demande) return;
        // Action risquée : le focus va sur « Annuler » ; sinon sur l'action
        (demande.danger ? boutonAnnuler : boutonValider).current?.focus();
        const clavier = (e) => {
            if (e.key === 'Escape') repondre(false);
            if (e.key === 'Tab') {
                // Le focus reste dans la fenêtre
                const [premier, dernier] = [boutonAnnuler.current, boutonValider.current];
                if (e.shiftKey && document.activeElement === premier) {
                    e.preventDefault();
                    dernier.focus();
                } else if (!e.shiftKey && document.activeElement === dernier) {
                    e.preventDefault();
                    premier.focus();
                }
            }
        };
        document.addEventListener('keydown', clavier);
        return () => document.removeEventListener('keydown', clavier);
    }, [demande]); // eslint-disable-line react-hooks/exhaustive-deps

    if (!demande) return null;

    return (
        <div className="fixed inset-0 z-[60] flex items-center justify-center p-4" role="alertdialog" aria-modal="true" aria-labelledby="titre-confirmation" aria-describedby="texte-confirmation">
            <div className="absolute inset-0 bg-encre/40" onClick={() => repondre(false)} />
            <div className="relative w-full max-w-md rounded-carte bg-white p-6 shadow-2xl">
                <div className="flex items-start gap-4">
                    <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-full ${demande.danger ? 'bg-erreur-clair text-erreur' : 'bg-primaire-clair text-primaire'}`}>
                        <Icone nom={demande.danger ? 'alerte' : 'aide'} className="h-5 w-5" />
                    </span>
                    <div className="min-w-0">
                        <h2 id="titre-confirmation" className="text-base font-bold text-encre">{t(demande.titre)}</h2>
                        {demande.message && <p id="texte-confirmation" className="mt-2 text-sm text-texte">{t(demande.message)}</p>}
                    </div>
                </div>
                <div className="mt-6 flex justify-end gap-2">
                    <button ref={boutonAnnuler} type="button" onClick={() => repondre(false)} className="rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-encre hover:bg-fond">
                        {t('Annuler')}
                    </button>
                    <button
                        ref={boutonValider}
                        type="button"
                        onClick={() => repondre(true)}
                        className={`rounded-champ px-4 py-2.5 text-sm font-semibold text-white ${demande.danger ? 'bg-erreur hover:opacity-90' : 'bg-primaire hover:bg-primaire-fonce'}`}
                    >
                        {t(demande.libelle)}
                    </button>
                </div>
            </div>
        </div>
    );
}
