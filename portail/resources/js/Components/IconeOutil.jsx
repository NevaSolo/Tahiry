/**
 * Carré arrondi coloré avec les initiales d'un outil (ex. « RC » pour Recouvrement).
 * La couleur vient du catalogue des outils (colonne couleur de la table outils).
 */
export default function IconeOutil({ code, couleur, taille = 40, attenue = false }) {
    return (
        <span
            className="inline-flex shrink-0 items-center justify-center font-bold text-white select-none"
            style={{
                width: taille,
                height: taille,
                borderRadius: taille * 0.26,
                backgroundColor: couleur,
                fontSize: taille * 0.4,
                opacity: attenue ? 0.45 : 1,
            }}
            aria-hidden="true"
        >
            {code}
        </span>
    );
}
