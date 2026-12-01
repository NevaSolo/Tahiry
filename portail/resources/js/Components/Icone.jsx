/**
 * Icônes au trait (style Lucide, trait 1,5 px), dessinées en SVG pour ne dépendre d'aucune bibliothèque.
 * Usage : <Icone nom="cloche" className="h-5 w-5" />
 */
const CHEMINS = {
    accueil: <path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z" />,
    grille: (
        <>
            <rect x="3" y="3" width="7" height="7" rx="1.5" />
            <rect x="14" y="3" width="7" height="7" rx="1.5" />
            <rect x="3" y="14" width="7" height="7" rx="1.5" />
            <rect x="14" y="14" width="7" height="7" rx="1.5" />
        </>
    ),
    utilisateurs: (
        <>
            <circle cx="9" cy="8" r="3.5" />
            <path d="M2.5 20a6.5 6.5 0 0 1 13 0" />
            <path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.2A6.5 6.5 0 0 1 21.5 20" />
        </>
    ),
    abonnement: (
        <>
            <rect x="2.5" y="5" width="19" height="14" rx="2" />
            <path d="M2.5 10h19M6.5 15h4" />
        </>
    ),
    facture: (
        <>
            <path d="M6 2.5h9l4 4V21.5H6z" />
            <path d="M14.5 2.5v4.5H19M9 12h7M9 16h7" />
        </>
    ),
    journal: (
        <>
            <path d="M12 3 4 6v6c0 4.5 3.4 8 8 9 4.6-1 8-4.5 8-9V6z" />
            <path d="m9 12 2 2 4-4" />
        </>
    ),
    aide: (
        <>
            <circle cx="12" cy="12" r="9" />
            <path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01" />
        </>
    ),
    parametres: (
        <>
            <circle cx="12" cy="12" r="3" />
            <path d="M12 2.5v2.2M12 19.3v2.2M4.6 4.6l1.6 1.6M17.8 17.8l1.6 1.6M2.5 12h2.2M19.3 12h2.2M4.6 19.4l1.6-1.6M17.8 6.2l1.6-1.6" />
        </>
    ),
    cloche: (
        <>
            <path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9" />
            <path d="M10 20a2 2 0 0 0 4 0" />
        </>
    ),
    recherche: (
        <>
            <circle cx="11" cy="11" r="7" />
            <path d="m20 20-3.5-3.5" />
        </>
    ),
    cadenas: (
        <>
            <rect x="4.5" y="10.5" width="15" height="10.5" rx="2" />
            <path d="M8 10.5V7a4 4 0 0 1 8 0v3.5" />
        </>
    ),
    fleche: <path d="M5 12h14m-6-6 6 6-6 6" />,
    fermer: <path d="M6 6l12 12M18 6 6 18" />,
    menu: <path d="M3.5 6h17M3.5 12h17M3.5 18h17" />,
    coche: <path d="m5 12.5 4.5 4.5L19 7.5" />,
    sortie: (
        <>
            <path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4" />
            <path d="M10 8l-4 4 4 4M6 12h10" />
        </>
    ),
    alerte: (
        <>
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7.5v5.5M12 16.5h.01" />
        </>
    ),
};

export default function Icone({ nom, className = 'h-5 w-5', ...props }) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.5"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={className}
            aria-hidden="true"
            {...props}
        >
            {CHEMINS[nom]}
        </svg>
    );
}
