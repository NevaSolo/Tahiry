<?php

namespace App\Services\Import;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lit un fichier CSV ou Excel (.xlsx) en lignes de cellules (texte).
 * Sans bibliothèque externe : le .xlsx est un ZIP de fichiers XML, seule la première feuille est lue.
 */
class LecteurTableur
{
    /** Garde-fou : au-delà, le fichier est probablement autre chose qu'un état des impayés. */
    public const LIGNES_MAX = 50000;

    /**
     * @return list<list<string>>
     *
     * @throws RuntimeException message lisible par l'utilisateur
     */
    public function lire(string $chemin, string $extension): array
    {
        return match (strtolower($extension)) {
            'csv', 'txt' => $this->lireCsv($chemin),
            'xlsx' => $this->lireXlsx($chemin),
            default => throw new RuntimeException('Format non pris en charge : utilisez un fichier CSV ou Excel (.xlsx).'),
        };
    }

    /** @return list<list<string>> */
    private function lireCsv(string $chemin): array
    {
        $contenu = (string) file_get_contents($chemin);
        $contenu = preg_replace('/^\xEF\xBB\xBF/', '', $contenu); // BOM UTF-8
        if (! mb_check_encoding($contenu, 'UTF-8')) {
            // Fichier enregistré par Excel sous Windows (« CSV (séparateur : point-virgule) »)
            $contenu = mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
        }

        $premiereLigne = strtok($contenu, "\n") ?: '';
        $separateur = collect([';', ',', "\t"])->sortByDesc(fn ($s) => substr_count($premiereLigne, $s))->first();

        $flux = fopen('php://temp', 'r+');
        fwrite($flux, $contenu);
        rewind($flux);

        $lignes = [];
        while (($ligne = fgetcsv($flux, 0, $separateur, '"', '')) !== false) {
            if ($ligne === [null]) {
                continue; // ligne vide
            }
            $lignes[] = array_map(fn ($c) => trim((string) $c), $ligne);
            if (count($lignes) > self::LIGNES_MAX) {
                throw new RuntimeException('Fichier trop long : '.number_format(self::LIGNES_MAX, 0, ',', ' ').' lignes au maximum.');
            }
        }
        fclose($flux);

        return $lignes;
    }

    /** @return list<list<string>> */
    private function lireXlsx(string $chemin): array
    {
        $zip = new ZipArchive;
        if ($zip->open($chemin) !== true) {
            throw new RuntimeException('Fichier Excel illisible. Enregistrez-le au format .xlsx ou CSV.');
        }

        try {
            $partages = [];
            if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                foreach ($this->xml($xml)->si as $si) {
                    $partages[] = $this->texteRiche($si);
                }
            }

            $feuille = $zip->getFromName($this->cheminPremiereFeuille($zip));
            if ($feuille === false) {
                throw new RuntimeException('Aucune feuille trouvée dans le fichier Excel.');
            }

            $lignes = [];
            foreach ($this->xml($feuille)->sheetData->row as $row) {
                $ligne = [];
                foreach ($row->c as $c) {
                    $colonne = $this->indexColonne((string) $c['r']) ?? count($ligne);
                    $type = (string) $c['t'];
                    $valeur = match ($type) {
                        's' => $partages[(int) $c->v] ?? '',
                        'inlineStr' => $this->texteRiche($c->is),
                        'b' => ((string) $c->v) === '1' ? 'VRAI' : 'FAUX',
                        default => $this->nombre((string) $c->v),
                    };
                    $ligne[$colonne] = trim($valeur);
                }
                if ($ligne === [] || implode('', $ligne) === '') {
                    continue;
                }
                // Cellules vides intermédiaires
                $complete = array_fill(0, max(array_keys($ligne)) + 1, '');
                $lignes[] = array_replace($complete, $ligne);
                if (count($lignes) > self::LIGNES_MAX) {
                    throw new RuntimeException('Fichier trop long : '.number_format(self::LIGNES_MAX, 0, ',', ' ').' lignes au maximum.');
                }
            }

            return $lignes;
        } finally {
            $zip->close();
        }
    }

    private function cheminPremiereFeuille(ZipArchive $zip): string
    {
        $classeur = $zip->getFromName('xl/workbook.xml');
        $liens = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($classeur === false || $liens === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $feuille = $this->xml($classeur)->sheets->sheet[0] ?? null;
        $rid = $feuille ? (string) $feuille->attributes('r', true)['id'] : '';
        foreach ($this->xml($liens)->Relationship as $lien) {
            if ((string) $lien['Id'] === $rid) {
                $cible = ltrim((string) $lien['Target'], '/');

                return str_starts_with($cible, 'xl/') ? $cible : 'xl/'.$cible;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function xml(string $contenu): SimpleXMLElement
    {
        $xml = simplexml_load_string($contenu, options: LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException('Fichier Excel endommagé.');
        }

        return $xml;
    }

    private function texteRiche(?SimpleXMLElement $element): string
    {
        if (! $element) {
            return '';
        }
        if (isset($element->t)) {
            return (string) $element->t;
        }
        $texte = '';
        foreach ($element->r as $morceau) {
            $texte .= (string) $morceau->t;
        }

        return $texte;
    }

    /** Nombre Excel (« 1250000.0000001 », « 1.25E+6 ») ramené à 2 décimales au plus, point décimal. */
    private function nombre(string $valeur): string
    {
        if (! is_numeric($valeur) || ! preg_match('/[.eE]/', $valeur)) {
            return $valeur;
        }

        return rtrim(rtrim(number_format((float) $valeur, 2, '.', ''), '0'), '.');
    }

    /** « C12 » → 2 */
    private function indexColonne(string $reference): ?int
    {
        if (! preg_match('/^([A-Z]+)\d+$/', $reference, $m)) {
            return null;
        }
        $index = 0;
        foreach (str_split($m[1]) as $lettre) {
            $index = $index * 26 + (ord($lettre) - 64);
        }

        return $index - 1;
    }
}
