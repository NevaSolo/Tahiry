const STYLES = {
    succes: 'bg-succes-clair text-succes',
    avertissement: 'bg-avertissement-clair text-avertissement',
    erreur: 'bg-erreur-clair text-erreur',
    info: 'bg-info-clair text-info',
    neutre: 'bg-bordure text-secondaire',
    accent: 'bg-accent-clair text-accent-fonce',
};

/** Petit badge de statut arrondi (charte, section 5.8). */
export default function Badge({ type = 'neutre', children }) {
    return (
        <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold ${STYLES[type]}`}>
            {children}
        </span>
    );
}
