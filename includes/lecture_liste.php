<?php
/*
 * Lecture d'une liste de participants depuis un fichier Word (.docx), Excel (.xlsx) ou CSV,
 * puis repérage automatique des colonnes (nom, filière/formation, mention, observations).
 * Aucune dépendance : extension zip et SimpleXML de PHP. Les entités externes ne sont jamais chargées.
 */

/** Toutes les lignes de tous les tableaux / feuilles du fichier : [[cellule, …], …]. */
function lire_lignes(string $chemin, string $extension): array
{
    return match ($extension) {
        'docx'  => lire_docx($chemin),
        'xlsx'  => lire_xlsx($chemin),
        'csv'   => lire_csv($chemin),
        default => throw new InvalidArgumentException('Format non pris en charge : utilisez un fichier .xlsx, .docx ou .csv.'),
    };
}

function xml_depuis_zip(ZipArchive $zip, string $nom): ?SimpleXMLElement
{
    $contenu = $zip->getFromName($nom);
    if ($contenu === false) {
        return null;
    }
    $xml = simplexml_load_string($contenu, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
    return $xml === false ? null : $xml;
}

function ouvrir_zip(string $chemin): ZipArchive
{
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException("L'extension zip de PHP est absente : importez plutôt un fichier CSV.");
    }
    $zip = new ZipArchive();
    if ($zip->open($chemin) !== true) {
        throw new RuntimeException('Fichier illisible : il est peut-être endommagé, ou ce n\'est pas un vrai fichier Office.');
    }
    return $zip;
}

function lire_docx(string $chemin): array
{
    $zip = ouvrir_zip($chemin);
    $doc = xml_depuis_zip($zip, 'word/document.xml');
    $zip->close();
    if ($doc === null) {
        throw new RuntimeException('Document Word illisible.');
    }
    $doc->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $lignes = [];
    foreach ($doc->xpath('//w:tbl//w:tr') ?: [] as $tr) {
        $tr->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $cellules = [];
        foreach ($tr->xpath('./w:tc') ?: [] as $tc) {
            $tc->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $paragraphes = [];
            foreach ($tc->xpath('.//w:p') ?: [] as $p) {
                $p->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $paragraphes[] = implode('', array_map('strval', $p->xpath('.//w:t') ?: []));
            }
            $cellules[] = trim(implode(' ', $paragraphes));
        }
        $lignes[] = $cellules;
    }
    return $lignes;
}

function lire_xlsx(string $chemin): array
{
    $zip = ouvrir_zip($chemin);
    $partages = [];
    if (($ss = xml_depuis_zip($zip, 'xl/sharedStrings.xml')) !== null) {
        foreach ($ss->si as $si) {
            $partages[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn($r) => (string) $r->t, iterator_to_array($si->r, false)));
        }
    }
    $lignes = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nom = $zip->getNameIndex($i);
        if (!preg_match('#^xl/worksheets/sheet\d+\.xml$#', $nom)) {
            continue;
        }
        $feuille = xml_depuis_zip($zip, $nom);
        foreach ($feuille?->sheetData->row ?? [] as $row) {
            $cellules = [];
            foreach ($row->c as $c) {
                preg_match('/^([A-Z]+)/', (string) $c['r'], $m);
                $col = 0;
                foreach (str_split($m[1] ?? 'A') as $lettre) {
                    $col = $col * 26 + (ord($lettre) - 64);
                }
                $type = (string) $c['t'];
                $valeur = match ($type) {
                    's'         => $partages[(int) $c->v] ?? '',
                    'inlineStr' => (string) ($c->is->t ?? ''),
                    default     => (string) $c->v,
                };
                $cellules[$col - 1] = trim($valeur);
            }
            if ($cellules) {
                $max = max(array_keys($cellules));
                $lignes[] = array_map(fn($k) => $cellules[$k] ?? '', range(0, $max));
            }
        }
    }
    $zip->close();
    return $lignes;
}

function lire_csv(string $chemin): array
{
    $texte = (string) file_get_contents($chemin);
    $texte = preg_replace('/^\xEF\xBB\xBF/', '', $texte);
    if (!mb_check_encoding($texte, 'UTF-8')) {
        $texte = mb_convert_encoding($texte, 'UTF-8', 'Windows-1252');
    }
    $premiere = strtok($texte, "\n") ?: '';
    $separateur = array_search(max($n = [';' => substr_count($premiere, ';'), ',' => substr_count($premiere, ','),
                                         "\t" => substr_count($premiere, "\t")]), $n, true) ?: ';';
    $lignes = [];
    $f = fopen('php://memory', 'r+');
    fwrite($f, $texte);
    rewind($f);
    while (($l = fgetcsv($f, 0, $separateur, '"', '')) !== false) {
        $lignes[] = array_map(fn($v) => trim((string) $v), $l);
    }
    fclose($f);
    return $lignes;
}

/**
 * Repère les participants dans les lignes lues.
 * Renvoie ['groupes' => [formation brute => [[nom, mention], …]], 'ignores' => [[nom, raison], …], 'entetes' => int].
 */
function detecter_participants(array $lignes): array
{
    $groupes = [];
    $ignores = [];
    $vus = [];
    $col = null;
    $entetes = 0;

    foreach ($lignes as $cellules) {
        $cellules = array_map(fn($v) => trim(preg_replace('/\s+/u', ' ', (string) $v)), $cellules);
        if (!array_filter($cellules, 'strlen')) {
            continue;
        }

        // Ligne d'en-tête : une colonne « nom », reconnue à chaque nouveau tableau.
        $iNom = null;
        foreach ($cellules as $i => $c) {
            if (mb_strlen($c) <= 40 && preg_match('/\bnoms?\b/iu', $c)) {
                $iNom = $i;
                break;
            }
        }
        if ($iNom !== null) {
            $col = ['nom' => $iNom, 'formation' => null, 'mention' => null, 'obs' => null, 'numero' => null];
            foreach ($cellules as $i => $c) {
                $n = normaliser($c);
                if ($col['formation'] === null && preg_match('/fili|formation|metier|specialit|section|option/', $n)) {
                    $col['formation'] = $i;
                } elseif ($col['mention'] === null && preg_match('/mention|appreciation/', $n)) {
                    $col['mention'] = $i;
                } elseif ($col['obs'] === null && preg_match('/observ|statut|situation|remarque/', $n)) {
                    $col['obs'] = $i;
                } elseif ($col['numero'] === null && $i < $iNom && preg_match('/^(n|no|num|numero|n o)$/', $n)) {
                    $col['numero'] = $i;
                }
            }
            $entetes++;
            continue;
        }
        if ($col === null) {
            continue;   // texte avant le premier tableau de participants
        }

        $brut = (string) ($cellules[$col['nom']] ?? '');
        $nom = nettoyer_nom($brut);
        // Une ligne de participant est numérotée quand le tableau a une colonne « N° » :
        // cela écarte les intertitres (« Première promo ») et les totaux.
        if ($col['numero'] !== null && !preg_match('/^\d+\s*\.?$/', (string) ($cellules[$col['numero']] ?? ''))) {
            continue;
        }
        if ($nom === '' || preg_match('/^(total|sous[- ]total|n°|noms?\b)/iu', $nom) || !preg_match('/\p{L}{2}/u', $nom)) {
            continue;
        }

        $formation = $col['formation'] !== null ? (string) ($cellules[$col['formation']] ?? '') : '';
        $mention = $col['mention'] !== null ? (string) ($cellules[$col['mention']] ?? '') : '';
        $ligne = normaliser(implode(' ', $cellules));
        if (preg_match('/\b(desist|abandon|exclu|renvoy|decede)\w*\b/', $ligne, $m)) {
            $raisons = ['desist' => 'Désisté', 'abandon' => 'Abandon', 'exclu' => 'Exclu', 'renvoy' => 'Renvoyé', 'decede' => 'Décédé'];
            $ignores[] = [$nom, $raisons[$m[1]]];
            continue;
        }
        $cle = normaliser($formation) . '|' . mb_strtolower($nom);
        if (isset($vus[$cle])) {
            $ignores[] = [$nom, 'Doublon dans le fichier'];
            continue;
        }
        $vus[$cle] = true;
        $groupes[$formation][] = [$nom, $mention];
    }
    return ['groupes' => $groupes, 'ignores' => $ignores, 'entetes' => $entetes];
}

/** Formation du catalogue correspondant à un intitulé du fichier (« Electricité bâtiment », « Peinture »…), ou null. */
function associer_formation(string $brut, array $catalogue): ?array
{
    $b = normaliser($brut);
    if ($b === '') {
        return null;
    }
    foreach ($catalogue as $f) {
        if (normaliser($f['nom']) === $b) {
            return $f;
        }
    }
    foreach ($catalogue as $f) {
        $n = normaliser($f['nom']);
        if (str_starts_with($n, $b) || str_starts_with($b, $n)) {
            return $f;
        }
    }
    // Mots significatifs en commun (« plomberie » ↔ « Plomberie sanitaire »).
    $mots = array_filter(explode(' ', $b), fn($m) => mb_strlen($m) >= 5);
    foreach ($catalogue as $f) {
        foreach ($mots as $m) {
            if (str_contains(normaliser($f['nom']), $m)) {
                return $f;
            }
        }
    }
    return null;
}
