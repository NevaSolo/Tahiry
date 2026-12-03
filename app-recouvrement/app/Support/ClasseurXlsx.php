<?php

namespace App\Support;

use DateTimeInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Écrit un vrai classeur Excel (.xlsx) : un ZIP de fichiers XML (Office Open XML), sans bibliothèque externe,
 * comme App\Services\Import\LecteurTableur pour la lecture.
 *
 * - Plusieurs feuilles ; ligne d'en-tête en gras, figée, avec filtres automatiques ; largeur des colonnes.
 * - Nombres et dates enregistrés comme tels (Excel peut trier, filtrer et calculer) ; formats par colonne :
 *   « montant » (1 250 000), « pourcent » (12,5 %), « date » (03/12/2026), « nombre ».
 * - Textes en chaînes « inline » : une cellule qui commence par « = » reste du texte, jamais une formule.
 * - Lignes acceptées en itérable (générateur) : chaque feuille est écrite au fil de l'eau dans un fichier temporaire.
 *
 * Une cellule est une valeur simple, ou ['valeur' => …, 'format' => …, 'gras' => bool] pour la mettre en forme seule.
 */
final class ClasseurXlsx
{
    public const TYPE_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** Index des styles (cellXfs de styles.xml) : [format][gras]. */
    private const STYLES = [
        'texte' => [0, 5], 'montant' => [2, 6], 'pourcent' => [3, 7], 'date' => [4, 8], 'nombre' => [9, 10],
    ];

    /** @var list<array{nom: string, fichier: string}> */
    private array $feuilles = [];

    /**
     * @param  list<string>  $entetes
     * @param  iterable<array<int, mixed>>  $lignes
     * @param  array<int, string>  $formats  format de chaque colonne (index => texte|montant|pourcent|date|nombre)
     * @param  array<int, int|float>  $largeurs  largeur de chaque colonne (en caractères)
     */
    public function feuille(string $nom, array $entetes, iterable $lignes, array $formats = [], array $largeurs = []): self
    {
        $fichier = tempnam(sys_get_temp_dir(), 'xlsx');
        $f = fopen($fichier, 'w');
        $nbColonnes = max(1, count($entetes));

        fwrite($f, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>');

        fwrite($f, '<cols>');
        for ($i = 0; $i < $nbColonnes; $i++) {
            $largeur = $largeurs[$i] ?? max(10, min(40, mb_strlen($entetes[$i] ?? '') + 4));
            fwrite($f, '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$largeur.'" customWidth="1"/>');
        }
        fwrite($f, '</cols><sheetData>');

        // En-tête : style 1 (gras sur fond gris)
        fwrite($f, '<row r="1">');
        foreach ($entetes as $i => $entete) {
            fwrite($f, '<c r="'.self::colonne($i).'1" s="1" t="inlineStr"><is><t>'.self::echapper((string) $entete).'</t></is></c>');
        }
        fwrite($f, '</row>');

        $numero = 1;
        foreach ($lignes as $ligne) {
            $numero++;
            fwrite($f, '<row r="'.$numero.'">');
            foreach (array_values($ligne) as $i => $cellule) {
                fwrite($f, $this->cellule(self::colonne($i).$numero, $cellule, $formats[$i] ?? 'texte'));
            }
            fwrite($f, '</row>');
        }

        fwrite($f, '</sheetData>');
        if ($entetes) {
            fwrite($f, '<autoFilter ref="A1:'.self::colonne($nbColonnes - 1).max(1, $numero).'"/>');
        }
        fwrite($f, '<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            .'<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>');
        fclose($f);

        $this->feuilles[] = ['nom' => $this->nomFeuille($nom), 'fichier' => $fichier];

        return $this;
    }

    /** Enregistre le classeur dans $chemin. */
    public function enregistrer(string $chemin): void
    {
        if (! $this->feuilles) {
            $this->feuille('Feuille 1', [], []);
        }

        $zip = new ZipArchive;
        if ($zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de créer le fichier Excel.');
        }

        $types = '';
        $feuillesClasseur = '';
        $liens = '';
        foreach ($this->feuilles as $i => $feuille) {
            $n = $i + 1;
            $types .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $feuillesClasseur .= '<sheet name="'.self::echapper($feuille['nom']).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $liens .= '<Relationship Id="rId'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
            $zip->addFile($feuille['fichier'], 'xl/worksheets/sheet'.$n.'.xml');
        }
        $nbFeuilles = count($this->feuilles);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .$types.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>');
        $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:creator>Tahiry Recouvrement</dc:creator>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.gmdate('Y-m-d\TH:i:s\Z').'</dcterms:created></cp:coreProperties>');
        $zip->addFromString('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>Tahiry</Application></Properties>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<bookViews><workbookView/></bookViews><sheets>'.$feuillesClasseur.'</sheets>'
            .$this->nomsDefinis().'</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$liens
            .'<Relationship Id="rId'.($nbFeuilles + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', self::styles());

        $zip->close();

        foreach ($this->feuilles as $feuille) {
            @unlink($feuille['fichier']);
        }
        $this->feuilles = [];
    }

    /** Réponse de téléchargement (fichier temporaire effacé après l'envoi). */
    public function telecharger(string $nomFichier): BinaryFileResponse
    {
        $chemin = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->enregistrer($chemin);

        return response()->download($chemin, $nomFichier, ['Content-Type' => self::TYPE_MIME])->deleteFileAfterSend();
    }

    private function cellule(string $reference, mixed $cellule, string $format): string
    {
        $gras = false;
        if (is_array($cellule)) {
            $format = $cellule['format'] ?? $format;
            $gras = (bool) ($cellule['gras'] ?? false);
            $cellule = $cellule['valeur'] ?? null;
        }
        if ($cellule === null || $cellule === '') {
            return $gras ? '<c r="'.$reference.'" s="5"/>' : '';
        }

        [$normal, $enGras] = self::STYLES[$format] ?? self::STYLES['texte'];
        $style = $gras ? $enGras : $normal;

        if ($cellule instanceof DateTimeInterface) {
            // Numéro de série Excel : jours depuis le 30/12/1899 (heure locale de la date)
            $serie = ($cellule->getTimestamp() + $cellule->getOffset()) / 86400 + 25569;
            $style = self::STYLES['date'][$gras ? 1 : 0];

            return '<c r="'.$reference.'" s="'.$style.'"><v>'.($format === 'date' ? floor($serie) : round($serie, 6)).'</v></c>';
        }
        if (is_bool($cellule)) {
            $cellule = $cellule ? 'Oui' : 'Non';
        }
        if (is_int($cellule) || is_float($cellule)) {
            if ($format === 'texte' || $format === 'date') {
                $style = self::STYLES['nombre'][$gras ? 1 : 0];
            }

            return '<c r="'.$reference.'" s="'.$style.'"><v>'.(is_float($cellule) ? round($cellule, 6) : $cellule).'</v></c>';
        }

        return '<c r="'.$reference.'" s="'.($gras ? 5 : 0).'" t="inlineStr"><is><t xml:space="preserve">'.self::echapper((string) $cellule).'</t></is></c>';
    }

    /** Zone d'impression : la ligne d'en-tête se répète sur chaque page. */
    private function nomsDefinis(): string
    {
        $noms = '';
        foreach ($this->feuilles as $i => $feuille) {
            $noms .= '<definedName name="_xlnm.Print_Titles" localSheetId="'.$i.'">\''.self::echapper(str_replace("'", "''", $feuille['nom'])).'\'!$1:$1</definedName>';
        }

        return '<definedNames>'.$noms.'</definedNames>';
    }

    /** Nom de feuille valable pour Excel (31 caractères, sans : \ / ? * [ ]), unique dans le classeur. */
    private function nomFeuille(string $nom): string
    {
        $nom = trim(mb_substr(str_replace([':', '\\', '/', '?', '*', '[', ']'], ' ', $nom), 0, 31)) ?: 'Feuille';
        $base = $nom;
        $existants = array_column($this->feuilles, 'nom');
        for ($n = 2; in_array($nom, $existants, true); $n++) {
            $nom = mb_substr($base, 0, 27).' ('.$n.')';
        }

        return $nom;
    }

    /** 0 → A, 25 → Z, 26 → AA. */
    public static function colonne(int $index): string
    {
        $lettres = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $lettres = chr(65 + ($index - 1) % 26).$lettres;
        }

        return $lettres;
    }

    /** Échappe le texte et retire les caractères de contrôle interdits en XML. */
    private static function echapper(string $texte): string
    {
        $texte = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', mb_convert_encoding($texte, 'UTF-8', 'UTF-8'));

        return htmlspecialchars($texte, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function styles(): string
    {
        // Formats : 164 montant (# ##0), 165 pourcentage (valeur 12,5 affichée « 12,5 % »), 166 date jj/mm/aaaa, 3 nombre entier
        // cellXfs : 0 texte, 1 en-tête, 2 montant, 3 pourcent, 4 date, 5 texte gras, 6 montant gras, 7 pourcent gras,
        //           8 date gras, 9 nombre, 10 nombre gras
        $xf = fn (int $fmt, int $police, int $remplissage = 0, int $bordure = 0) => '<xf numFmtId="'.$fmt.'" fontId="'.$police.'" fillId="'.$remplissage.'" borderId="'.$bordure.'" xfId="0"'
            .($fmt ? ' applyNumberFormat="1"' : '').($police ? ' applyFont="1"' : '').($remplissage ? ' applyFill="1"' : '').($bordure ? ' applyBorder="1"' : '').'/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="3"><numFmt numFmtId="164" formatCode="#,##0"/><numFmt numFmtId="165" formatCode="0.0&quot; %&quot;"/><numFmt numFmtId="166" formatCode="dd/mm/yyyy"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color rgb="FF94A3B8"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="11">'
            .$xf(0, 0).$xf(0, 1, 2, 1).$xf(164, 0).$xf(165, 0).$xf(166, 0)
            .$xf(0, 1).$xf(164, 1).$xf(165, 1).$xf(166, 1).$xf(3, 0).$xf(3, 1)
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
