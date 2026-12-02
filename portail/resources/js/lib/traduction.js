import { usePage } from '@inertiajs/react';

/**
 * Traduction de l'interface (F-80).
 *
 * Le texte français est la clé : t('Se déconnecter') renvoie sa traduction dans la langue de l'utilisateur
 * (lang/<code>.json, partagé par le serveur), ou le texte français s'il n'est pas encore traduit.
 * Paramètres à la manière de Laravel : t('Bonjour :prenom', { prenom }) ; « :prenom » est remplacé.
 */
export function traduire(dictionnaire, texte, parametres = {}) {
    let resultat = dictionnaire?.[texte] ?? texte;

    // Les noms les plus longs d'abord : « :nombre » ne doit pas abîmer « :nombreTotal »
    Object.keys(parametres)
        .sort((a, b) => b.length - a.length)
        .forEach((nom) => {
            resultat = resultat.replaceAll(`:${nom}`, String(parametres[nom]));
        });

    return resultat;
}

/**
 * Fonction t() de la langue courante, pour un composant React.
 * t.langue donne le code de la langue (« fr », « mg ») pour les formats de date (ilYa, periode, jusqua).
 */
export function useTraduction() {
    const { traductions, application } = usePage().props;

    const t = (texte, parametres) => traduire(traductions, texte, parametres);
    t.langue = application?.langue ?? 'fr';

    return t;
}
