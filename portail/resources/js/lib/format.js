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

/** Taille de fichier lisible à partir de kilo-octets : 512 → « 512 Ko », 2048 → « 2 Mo », 1536 → « 1,5 Mo ». */
export function tailleLisible(ko) {
    if (ko < 1024) return `${ko} Ko`;
    const mo = Math.round((ko / 1024) * 10) / 10;
    return `${String(mo).replace('.', ',')} Mo`;
}

/** Heure locale « 22h00 ». */
export function heure(dateIso) {
    const d = new Date(dateIso);
    return `${String(d.getHours()).padStart(2, '0')}h${String(d.getMinutes()).padStart(2, '0')}`;
}

/** Période d'une maintenance : « le 05/12 de 22h00 à 23h00 » ou « du 05/12 22h00 au 06/12 02h00 ». */
export function periode(debutIso, finIso) {
    const d = new Date(debutIso);
    const f = new Date(finIso);
    const jour = (x) => x.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' });
    return d.toDateString() === f.toDateString()
        ? `le ${jour(d)} de ${heure(debutIso)} à ${heure(finIso)}`
        : `du ${jour(d)} ${heure(debutIso)} au ${jour(f)} ${heure(finIso)}`;
}

/** Fin d'une période : « jusqu’à 23h00 » si c'est aujourd'hui, sinon « jusqu’au 06/12 à 02h00 ». */
export function jusqua(finIso) {
    const f = new Date(finIso);
    return f.toDateString() === new Date().toDateString()
        ? `jusqu’à ${heure(finIso)}`
        : `jusqu’au ${f.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' })} à ${heure(finIso)}`;
}
