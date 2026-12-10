<?php
/*
 * Générateur de QR code (ISO/IEC 18004), sans dépendance.
 * Mode octet, correction d'erreur niveau M (≈ 15 % du code peut être abîmé), versions 1 à 9
 * (jusqu'à 180 octets : largement assez pour une adresse de vérification).
 *
 *   qr_svg('https://…')  → <svg> prêt à insérer dans une page.
 */

/** [nombre de codes de correction par bloc, [[nombre de blocs, octets de données par bloc], …]] — niveau M. */
function qr_blocs(int $version): array
{
    return [
        1 => [10, [[1, 16]]],
        2 => [16, [[1, 28]]],
        3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]],
        9 => [22, [[3, 36], [2, 37]]],
    ][$version];
}

function qr_alignements(int $version): array
{
    return [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34],
            7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46]][$version];
}

/** Multiplication dans GF(256), polynôme 0x11D. */
function qr_gf_mul(int $x, int $y): int
{
    $z = 0;
    for ($i = 7; $i >= 0; $i--) {
        $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
        $z ^= (($y >> $i) & 1) * $x;
    }
    return $z;
}

/** Codes de correction Reed-Solomon d'un bloc. */
function qr_reed_solomon(array $donnees, int $degre): array
{
    $diviseur = array_fill(0, $degre - 1, 0);
    $diviseur[] = 1;
    $racine = 1;
    for ($i = 0; $i < $degre; $i++) {
        for ($j = 0; $j < $degre; $j++) {
            $diviseur[$j] = qr_gf_mul($diviseur[$j], $racine);
            if ($j + 1 < $degre) {
                $diviseur[$j] ^= $diviseur[$j + 1];
            }
        }
        $racine = qr_gf_mul($racine, 0x02);
    }
    $reste = array_fill(0, $degre, 0);
    foreach ($donnees as $octet) {
        $facteur = $octet ^ array_shift($reste);
        $reste[] = 0;
        for ($i = 0; $i < $degre; $i++) {
            $reste[$i] ^= qr_gf_mul($diviseur[$i], $facteur);
        }
    }
    return $reste;
}

/** Matrice du QR code : tableau [ligne][colonne] de booléens (true = module noir). */
function qr_matrice(string $texte): array
{
    $octets = array_values(unpack('C*', $texte) ?: []);
    $n = count($octets);

    // Plus petite version qui contient le texte (4 bits de mode + 8 bits de longueur + données).
    $version = 0;
    for ($v = 1; $v <= 9; $v++) {
        [, $groupes] = qr_blocs($v);
        $capacite = array_sum(array_map(fn($g) => $g[0] * $g[1], $groupes));
        if (4 + 8 + 8 * $n <= 8 * $capacite) {
            $version = $v;
            break;
        }
    }
    if (!$version) {
        throw new InvalidArgumentException('Texte trop long pour le QR code (180 octets au plus).');
    }
    [$ecParBloc, $groupes] = qr_blocs($version);
    $capacite = array_sum(array_map(fn($g) => $g[0] * $g[1], $groupes));

    // Flux de bits : mode octet (0100), longueur, données, terminateur, bourrage.
    $bits = '0100' . sprintf('%08b', $n);
    foreach ($octets as $o) {
        $bits .= sprintf('%08b', $o);
    }
    $bits .= str_repeat('0', min(4, $capacite * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $donnees = array_map('bindec', str_split($bits, 8));
    for ($pad = 0xEC; count($donnees) < $capacite; $pad ^= 0xEC ^ 0x11) {
        $donnees[] = $pad;
    }

    // Découpage en blocs, correction d'erreur, entrelacement.
    $blocs = [];
    $pos = 0;
    foreach ($groupes as [$nb, $longueur]) {
        for ($b = 0; $b < $nb; $b++) {
            $d = array_slice($donnees, $pos, $longueur);
            $pos += $longueur;
            $blocs[] = [$d, qr_reed_solomon($d, $ecParBloc)];
        }
    }
    $flux = [];
    $max = max(array_map(fn($b) => count($b[0]), $blocs));
    for ($i = 0; $i < $max; $i++) {
        foreach ($blocs as [$d]) {
            if ($i < count($d)) {
                $flux[] = $d[$i];
            }
        }
    }
    for ($i = 0; $i < $ecParBloc; $i++) {
        foreach ($blocs as [, $ec]) {
            $flux[] = $ec[$i];
        }
    }

    // Motifs fixes.
    $taille = 17 + 4 * $version;
    $m = array_fill(0, $taille, array_fill(0, $taille, false));
    $fixe = $m;
    $poser = function (int $x, int $y, bool $noir) use (&$m, &$fixe): void {
        $m[$y][$x] = $noir;
        $fixe[$y][$x] = true;
    };
    for ($i = 0; $i < $taille; $i++) {                       // lignes de synchronisation
        $poser(6, $i, $i % 2 === 0);
        $poser($i, 6, $i % 2 === 0);
    }
    foreach ([[3, 3], [$taille - 4, 3], [3, $taille - 4]] as [$cx, $cy]) {   // repères de position
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x >= 0 && $x < $taille && $y >= 0 && $y < $taille) {
                    $d = max(abs($dx), abs($dy));
                    $poser($x, $y, $d !== 2 && $d !== 4);
                }
            }
        }
    }
    $al = qr_alignements($version);
    $dernier = count($al) - 1;
    foreach ($al as $i => $ax) {                              // motifs d'alignement
        foreach ($al as $j => $ay) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $dernier) || ($i === $dernier && $j === 0)) {
                continue;
            }
            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $poser($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                }
            }
        }
    }
    $format = function (int $masque) use ($poser, $taille): void {
        $data = (0b00 << 3) | $masque;                        // niveau M = 00
        $reste = $data;
        for ($i = 0; $i < 10; $i++) {
            $reste = ($reste << 1) ^ (($reste >> 9) * 0x537);
        }
        $bits = (($data << 10) | $reste) ^ 0x5412;
        $bit = fn(int $i): bool => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $poser(8, $i, $bit($i));
        }
        $poser(8, 7, $bit(6));
        $poser(8, 8, $bit(7));
        $poser(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $poser(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $poser($taille - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $poser(8, $taille - 15 + $i, $bit($i));
        }
        $poser(8, $taille - 8, true);                          // module toujours noir
    };
    $format(0);                                                // réserve les emplacements
    if ($version >= 7) {                                       // information de version
        $reste = $version;
        for ($i = 0; $i < 12; $i++) {
            $reste = ($reste << 1) ^ (($reste >> 11) * 0x1F25);
        }
        $bits = ($version << 12) | $reste;
        for ($i = 0; $i < 18; $i++) {
            $noir = (($bits >> $i) & 1) === 1;
            $a = $taille - 11 + $i % 3;
            $b = intdiv($i, 3);
            $poser($a, $b, $noir);
            $poser($b, $a, $noir);
        }
    }

    // Placement des données en zigzag, de bas en haut, par paires de colonnes.
    $i = 0;
    $total = count($flux) * 8;
    for ($droite = $taille - 1; $droite >= 1; $droite -= 2) {
        if ($droite === 6) {
            $droite = 5;
        }
        for ($vert = 0; $vert < $taille; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $droite - $j;
                $montant = (($droite + 1) & 2) === 0;
                $y = $montant ? $taille - 1 - $vert : $vert;
                if (!$fixe[$y][$x] && $i < $total) {
                    $m[$y][$x] = (($flux[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                    $i++;
                }
            }
        }
    }

    // Choix du masque qui donne le code le plus lisible.
    $masques = [
        fn($x, $y) => ($x + $y) % 2 === 0,
        fn($x, $y) => $y % 2 === 0,
        fn($x, $y) => $x % 3 === 0,
        fn($x, $y) => ($x + $y) % 3 === 0,
        fn($x, $y) => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
        fn($x, $y) => ($x * $y) % 2 + ($x * $y) % 3 === 0,
        fn($x, $y) => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
        fn($x, $y) => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
    ];
    $base = $m;
    $meilleur = null;
    $meilleurScore = PHP_INT_MAX;
    foreach ($masques as $k => $f) {
        $m = $base;
        for ($y = 0; $y < $taille; $y++) {
            for ($x = 0; $x < $taille; $x++) {
                if (!$fixe[$y][$x] && $f($x, $y)) {
                    $m[$y][$x] = !$m[$y][$x];
                }
            }
        }
        $format($k);
        $score = qr_penalite($m);
        if ($score < $meilleurScore) {
            $meilleurScore = $score;
            $meilleur = $m;
        }
    }
    return $meilleur;
}

/** Pénalité d'un masque (règles 1, 2, 3 et 4 de la norme). */
function qr_penalite(array $m): int
{
    $t = count($m);
    $score = 0;
    $noirs = 0;
    $lignes = [];
    for ($y = 0; $y < $t; $y++) {
        $lignes[] = $m[$y];
        $col = [];
        for ($x = 0; $x < $t; $x++) {
            $col[] = $m[$x][$y];
            $noirs += $m[$y][$x] ? 1 : 0;
            if ($x < $t - 1 && $y < $t - 1 && $m[$y][$x] === $m[$y][$x + 1]
                && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) {
                $score += 3;                                   // règle 2 : carrés 2×2
            }
        }
        $lignes[] = $col;
    }
    foreach ($lignes as $l) {
        $suite = 1;
        for ($i = 1; $i <= $t; $i++) {                         // règle 1 : suites de même couleur
            if ($i < $t && $l[$i] === $l[$i - 1]) {
                $suite++;
                continue;
            }
            if ($suite >= 5) {
                $score += $suite - 2;
            }
            $suite = 1;
        }
        $chaine = implode('', array_map(fn($b) => $b ? '1' : '0', $l));
        $score += 40 * (substr_count($chaine, '10111010000') + substr_count($chaine, '00001011101'));   // règle 3
    }
    $score += 10 * intdiv(abs($noirs * 20 - $t * $t * 10), $t * $t);   // règle 4 : équilibre noir/blanc
    return $score;
}

/** QR code au format SVG (zone de silence de 4 modules incluse). */
function qr_svg(string $texte, string $couleur = '#0b2436'): string
{
    $m = qr_matrice($texte);
    $t = count($m);
    $cote = $t + 8;
    $chemin = '';
    foreach ($m as $y => $ligne) {
        foreach ($ligne as $x => $noir) {
            if ($noir) {
                $chemin .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
            }
        }
    }
    return '<svg class="qr" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $cote . ' ' . $cote . '" shape-rendering="crispEdges" role="img" aria-label="Code QR de vérification">'
        . '<rect width="' . $cote . '" height="' . $cote . '" fill="#fff"/>'
        . '<path fill="' . htmlspecialchars($couleur, ENT_QUOTES) . '" d="' . $chemin . '"/></svg>';
}
