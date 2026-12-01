/** Montant en Ariary : 1800000 → « 1 800 000 Ar » */
export function formaterAriary(montant) {
    if (montant === null || montant === undefined) return '';
    return `${new Intl.NumberFormat('fr-FR').format(montant)} Ar`;
}

/** Date ISO → « 24/12/2026 » */
export function formaterDate(dateIso) {
    if (!dateIso) return '';
    return new Date(dateIso).toLocaleDateString('fr-FR');
}

/** Date ISO → « il y a 5 min », « hier »… */
export function ilYa(dateIso) {
    if (!dateIso) return '';
    const secondes = Math.round((new Date(dateIso).getTime() - Date.now()) / 1000);
    const rtf = new Intl.RelativeTimeFormat('fr', { numeric: 'auto' });
    const unites = [
        ['year', 31536000],
        ['month', 2592000],
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];
    for (const [unite, duree] of unites) {
        if (Math.abs(secondes) >= duree) {
            return rtf.format(Math.round(secondes / duree), unite);
        }
    }
    return "à l'instant";
}
