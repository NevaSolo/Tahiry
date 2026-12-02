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

/** Unités du temps relatif en malgache (les navigateurs ne connaissent pas tous « mg » pour Intl.RelativeTimeFormat). */
const UNITES_MG = { year: 'taona', month: 'volana', day: 'andro', hour: 'ora', minute: 'minitra' };

/** Date ISO → « il y a 5 min », « hier »… ; en malgache : « 5 minitra lasa », « omaly »… */
export function ilYa(dateIso, langue = 'fr') {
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
            const n = Math.round(secondes / duree);
            if (langue === 'mg') {
                if (unite === 'day' && n === -1) return 'omaly';
                if (unite === 'day' && n === 1) return 'rahampitso';
                return n < 0 ? `${-n} ${UNITES_MG[unite]} lasa` : `afaka ${n} ${UNITES_MG[unite]}`;
            }
            return rtf.format(n, unite);
        }
    }
    return langue === 'mg' ? 'vao izao' : "à l'instant";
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

/** Période d'une maintenance : « le 05/12 de 22h00 à 23h00 » ou « du 05/12 22h00 au 06/12 02h00 » (malgache : « ny 05/12 … »). */
export function periode(debutIso, finIso, langue = 'fr') {
    const d = new Date(debutIso);
    const f = new Date(finIso);
    const jour = (x) => x.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' });
    if (langue === 'mg') {
        return d.toDateString() === f.toDateString()
            ? `ny ${jour(d)} manomboka amin'ny ${heure(debutIso)} ka hatramin'ny ${heure(finIso)}`
            : `manomboka ny ${jour(d)} ${heure(debutIso)} ka hatramin'ny ${jour(f)} ${heure(finIso)}`;
    }
    return d.toDateString() === f.toDateString()
        ? `le ${jour(d)} de ${heure(debutIso)} à ${heure(finIso)}`
        : `du ${jour(d)} ${heure(debutIso)} au ${jour(f)} ${heure(finIso)}`;
}

/** Fin d'une période : « jusqu’à 23h00 » si c'est aujourd'hui, sinon « jusqu’au 06/12 à 02h00 » (malgache : « hatramin'ny … »). */
export function jusqua(finIso, langue = 'fr') {
    const f = new Date(finIso);
    const jour = f.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' });
    const aujourdhui = f.toDateString() === new Date().toDateString();
    if (langue === 'mg') {
        return aujourdhui ? `hatramin'ny ${heure(finIso)}` : `hatramin'ny ${jour} amin'ny ${heure(finIso)}`;
    }
    return aujourdhui ? `jusqu’à ${heure(finIso)}` : `jusqu’au ${jour} à ${heure(finIso)}`;
}
