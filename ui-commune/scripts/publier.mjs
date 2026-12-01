// Publie les composants communs dans le portail, qui les sert à tous les outils (/ui/…).
// En production, ces fichiers seront servis par cdn.tahiry.mg.
// Lancé automatiquement par « npm run build » et « npm run dev » du portail (scripts prebuild / predev).
import { copyFileSync, mkdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const racine = join(dirname(fileURLToPath(import.meta.url)), '..');
const destination = join(racine, '..', 'portail', 'public', 'ui');
const fichiers = ['tahiry-selecteur.js'];

mkdirSync(destination, { recursive: true });

for (const fichier of fichiers) {
    const source = join(racine, 'src', fichier);
    // Contrôle minimal : le fichier doit être du JavaScript valide avant d'être publié
    new Function(readFileSync(source, 'utf8'));
    copyFileSync(source, join(destination, fichier));
    console.log(`ui-commune : ${fichier} publié dans portail/public/ui/`);
}
