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

/** Texte comparable pour une recherche : minuscules, sans accents. */
export function normaliser(texte) {
    return String(texte ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

/** Articles d'aide correspondant à une recherche : chaque mot doit apparaître (titre, résumé ou contenu). */
export function chercherArticles(articles, recherche) {
    const mots = normaliser(recherche).split(/\s+/).filter((m) => m.length >= 2);
    if (mots.length === 0) return articles;
    return articles
        .map((a) => {
            const titre = normaliser(a.titre);
            const tout = `${titre} ${normaliser(a.resume)} ${normaliser(a.recherche)} ${normaliser(a.outil)}`;
            if (!mots.every((m) => tout.includes(m))) return null;
            // Les mots trouvés dans le titre font remonter l'article
            return { ...a, score: mots.filter((m) => titre.includes(m)).length };
        })
        .filter(Boolean)
        .sort((x, y) => y.score - x.score);
}

/** Petits mots ignorés par les suggestions (une phrase tapée naturellement : « Comment importer mes utilisateurs ? »). */
const MOTS_VIDES = new Set([
    'comment', 'pourquoi', 'quand', 'quel', 'quelle', 'quels', 'quelles', 'pour', 'avec', 'dans', 'sans', 'sur', 'sous', 'mon', 'mes', 'mais',
    'une', 'des', 'les', 'est', 'sont', 'pas', 'plus', 'faire', 'peux', 'peut', 'veux', 'impossible', 'probleme', 'besoin', 'aide', 'bonjour',
    'ahoana', 'inona', 'aiza', 'misy', 'tsy', 'ary', 'amin', 'ilay', 'ireo', 'izay', 'mba',
]);

/**
 * Articles d'aide en rapport avec une phrase (suggestions du Support) : chaque mot significatif trouvé rapporte des points,
 * davantage dans le titre ; un article est proposé dès qu'il est nettement pertinent, sans exiger tous les mots.
 */
export function suggererArticles(articles, phrase, nombre = 3) {
    const mots = [...new Set(normaliser(phrase).split(/[^a-z0-9]+/))].filter((m) => m.length >= 4 && !MOTS_VIDES.has(m));
    if (mots.length === 0) return [];
    // Racine courte : « importer », « importe », « import » se rejoignent
    const racines = mots.map((m) => (m.length > 6 ? m.slice(0, m.length - 2) : m));

    return articles
        .map((a) => {
            const titre = normaliser(a.titre);
            const resume = normaliser(a.resume);
            const contenu = normaliser(a.recherche);
            const score = racines.reduce((total, r) => total + (titre.includes(r) ? 3 : resume.includes(r) ? 2 : contenu.includes(r) ? 1 : 0), 0);
            return { ...a, score };
        })
        .filter((a) => a.score >= 3)
        .sort((x, y) => y.score - x.score)
        .slice(0, nombre);
}
