<?php
declare(strict_types=1);

define('RACINE', dirname(__DIR__));

if (!is_file(RACINE . '/config.php')) {
    http_response_code(500);
    exit('Fichier config.php manquant : copiez config.example.php en config.php.');
}
$CONFIG = require RACINE . '/config.php';

date_default_timezone_set($CONFIG['fuseau'] ?? 'UTC');
mb_internal_encoding('UTF-8');

/* ------------------------------------------------------------------ */
/* Erreurs : jamais affichées en production, toujours journalisées      */
/* ------------------------------------------------------------------ */

define('MODE_DEBUG', (bool) ($CONFIG['debug'] ?? false));
ini_set('display_errors', MODE_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

set_exception_handler(function (Throwable $ex): void {
    error_log('[attestations] ' . get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (MODE_DEBUG) {
        echo '<pre>' . htmlspecialchars((string) $ex, ENT_QUOTES, 'UTF-8') . '</pre>';
        return;
    }
    require RACINE . '/includes/erreur.php';
});

/* ------------------------------------------------------------------ */
/* En-têtes de sécurité HTTP                                            */
/* ------------------------------------------------------------------ */

function connexion_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

if (!headers_sent()) {
    header_remove('X-Powered-By');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; "
        . "img-src 'self' data:; frame-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');   // application privée : pas d'indexation
    // Pages privées : jamais mises en cache par le navigateur ni par un proxy.
    header('Cache-Control: no-store, private');
    if (connexion_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

/* ------------------------------------------------------------------ */
/* Session                                                              */
/* ------------------------------------------------------------------ */

const DUREE_INACTIVITE = 2 * 60 * 60;   // déconnexion automatique après 2 h sans activité

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('M2E_SESSION');
session_set_cookie_params([
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => connexion_https(),
]);
session_start();

if (isset($_SESSION['utilisateur'], $_SESSION['derniere_activite'])
    && time() - $_SESSION['derniere_activite'] > DUREE_INACTIVITE) {
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['flash'] = ['message' => 'Session expirée après 2 heures d\'inactivité : reconnectez-vous.', 'type' => 'erreur'];
}
$_SESSION['derniere_activite'] = time();

/* ------------------------------------------------------------------ */
/* Base de données                                                      */
/* ------------------------------------------------------------------ */

function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo) {
        return $pdo;
    }
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if ($CONFIG['db_driver'] === 'mysql') {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $CONFIG['db_host'], $CONFIG['db_name']);
        $pdo = new PDO($dsn, $CONFIG['db_user'], $CONFIG['db_pass'], $options);
    } else {
        $dossier = dirname($CONFIG['db_sqlite']);
        if (!is_dir($dossier)) {
            mkdir($dossier, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $CONFIG['db_sqlite'], null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return $pdo;
}

function db_est_mysql(): bool
{
    global $CONFIG;
    return $CONFIG['db_driver'] === 'mysql';
}

function db_installee(): bool
{
    try {
        db()->query('SELECT 1 FROM utilisateurs LIMIT 1');
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/* ------------------------------------------------------------------ */
/* Sécurité                                                             */
/* ------------------------------------------------------------------ */

function e(?string $texte): string
{
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
}

function csrf_jeton(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_champ(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_jeton()) . '">';
}

function csrf_verifier(): void
{
    if (!hash_equals(csrf_jeton(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Jeton de sécurité invalide. Rechargez la page et réessayez.');
    }
}

function utilisateur(): ?array
{
    return $_SESSION['utilisateur'] ?? null;
}

function exiger_connexion(): void
{
    if (!db_installee()) {
        rediriger('install.php');
    }
    if (!utilisateur()) {
        rediriger('login.php');
    }
    migrer_modeles();
    migrer_jetons();
    migrations_uniques();
    rafraichir_utilisateur();
    if (role() === 'admin') {
        sauvegarde_automatique();
    }
}

/** Jeton aléatoire et imprévisible qui identifie une attestation dans son code QR (64 bits). */
function nouveau_jeton(): string
{
    return bin2hex(random_bytes(8));
}

/** Ajoute la colonne « jeton » aux bases créées avant le code QR et en donne un à chaque attestation. */
function migrer_jetons(): void
{
    try {
        db()->query('SELECT jeton FROM attestations WHERE 1 = 0');
    } catch (PDOException) {
        db()->exec('ALTER TABLE attestations ADD COLUMN jeton VARCHAR(32) NULL');
    }
    $maj = db()->prepare('UPDATE attestations SET jeton = ? WHERE id = ?');
    foreach (db()->query('SELECT id FROM attestations WHERE jeton IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $maj->execute([nouveau_jeton(), $id]);
    }
}

/** Adresse publique de vérification d'une attestation (encodée dans le code QR). */
function url_verification(string $jeton): string
{
    global $CONFIG;
    $base = rtrim((string) ($CONFIG['url_publique'] ?? ''), '/');
    if ($base === '') {
        $dossier = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $base = (connexion_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dossier;
    }
    return $base . '/verifier.php?c=' . rawurlencode($jeton);
}

/**
 * Met les modèles M2E de la base au niveau du code : ajoute ceux qui manquent et
 * remplace ceux dont le repère de version (<!-- …:vN --> en tête du HTML) est périmé.
 */
function migrer_modeles(): void
{
    $maintenant = date('Y-m-d H:i:s');
    // Ancien nom (avant le passage aux couleurs M2E).
    $renommer = db()->prepare('UPDATE modeles SET nom = ? WHERE nom = ?');
    $renommer->execute(['M2E – Triangles or', 'M2E – Triangles orange']);
    $renommer->execute(['M2E – Liseré or', 'M2E – Bandeau gris et or']);
    foreach (modeles_m2e() as $nom => [$html, $css]) {
        preg_match('/<!-- [a-z0-9-]+:v\d+ -->/', $html, $m);
        $st = db()->prepare('SELECT id, html FROM modeles WHERE nom = ?');
        $st->execute([$nom]);
        $existants = $st->fetchAll();
        if (!$existants) {
            db()->prepare('INSERT INTO modeles (nom, orientation, fond, html, css, cree_le, modifie_le) VALUES (?,?,?,?,?,?,?)')
                ->execute([$nom, 'paysage', null, $html, $css, $maintenant, $maintenant]);
            continue;
        }
        foreach ($existants as $e) {
            if ($m && !str_contains($e['html'], $m[0])) {
                db()->prepare('UPDATE modeles SET html = ?, css = ?, modifie_le = ? WHERE id = ?')
                    ->execute([$html, $css, $maintenant, $e['id']]);
            }
        }
    }
}

function rediriger(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $message = null, string $type = 'succes'): ?array
{
    if ($message !== null) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/* ------------------------------------------------------------------ */
/* Dates en français                                                    */
/* ------------------------------------------------------------------ */

function date_fr(?string $date): string
{
    if (!$date) {
        return '';
    }
    $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet',
             'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $t = strtotime($date);
    if ($t === false) {
        return $date;
    }
    $jour = (int) date('j', $t);
    return ($jour === 1 ? '1er' : (string) $jour) . ' ' . $mois[(int) date('n', $t) - 1] . ' ' . date('Y', $t);
}

function periode_fr(?string $debut, ?string $fin): string
{
    if (!$debut) {
        return '';
    }
    if (!$fin || $fin === $debut) {
        return 'le ' . date_fr($debut);
    }
    return 'du ' . date_fr($debut) . ' au ' . date_fr($fin);
}

/* ------------------------------------------------------------------ */
/* Modèles d'attestation                                                */
/* ------------------------------------------------------------------ */

/** Variables disponibles dans un modèle, avec leur description. */
function variables_modele(): array
{
    return [
        'nom'             => 'Nom complet du participant',
        'nom_titre'       => 'Nom en minuscules accentuées (« Jean Dupont »), pour les écritures manuscrites',
        'formation'       => 'Intitulé de la formation',
        'date_debut'      => 'Date de début (ex. 2 décembre 2026)',
        'date_fin'        => 'Date de fin',
        'periode'         => '« du … au … » ou « le … »',
        'duree'           => 'Durée (ex. 40 heures)',
        'lieu'            => 'Lieu de la formation',
        'formateur'       => 'Formateur / intervenant',
        'date_delivrance' => 'Date de délivrance',
        'lieu_delivrance' => 'Lieu de délivrance (« Fait à … »)',
        'numero'          => "Numéro unique de l'attestation",
        'organisme'       => "Nom de l'organisme",
        'competences'     => 'Modules / compétences de la formation, séparés par des virgules',
        'mention'         => 'Mention du participant (facultative)',
        'directeur'       => 'Nom du Directeur Général (config.php)',
        'annee'           => 'Année de délivrance (ex. 2026)',
        'qr'              => 'Code QR de vérification d\'authenticité',
    ];
}

/**
 * Remplace les {{variables}} du modèle par les valeurs (échappées).
 * Un bloc {{#variable}}…{{/variable}} n'est affiché que si la variable est renseignée.
 */
function rendre_modele(string $html, array $valeurs): string
{
    $html = preg_replace_callback('/\{\{#([a-z_]+)\}\}(.*?)\{\{\/\1\}\}/s', function ($m) use ($valeurs) {
        return trim((string) ($valeurs[$m[1]] ?? '')) !== '' ? $m[2] : '';
    }, $html);
    return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) use ($valeurs) {
        if (!array_key_exists($m[1], $valeurs)) {
            return $m[0];
        }
        // {{qr}} est un SVG produit par l'application elle-même : inséré tel quel.
        return $m[1] === 'qr' ? (string) $valeurs[$m[1]] : e((string) $valeurs[$m[1]]);
    }, $html);
}

function valeurs_attestation(array $lot, array $attestation): array
{
    global $CONFIG;
    return [
        'nom'             => $attestation['nom'],
        'nom_titre'       => mb_convert_case(mb_strtolower((string) $attestation['nom']), MB_CASE_TITLE),
        'numero'          => $attestation['numero'],
        'qr'              => empty($attestation['jeton']) ? '' : qr_svg(url_verification($attestation['jeton'])),
        'formation'       => $lot['formation'],
        'date_debut'      => date_fr($lot['date_debut']),
        'date_fin'        => date_fr($lot['date_fin']),
        'periode'         => periode_fr($lot['date_debut'], $lot['date_fin']),
        'duree'           => $lot['duree'],
        'lieu'            => $lot['lieu'],
        'formateur'       => $lot['formateur'],
        'date_delivrance' => date_fr($lot['date_delivrance']),
        'lieu_delivrance' => $lot['lieu_delivrance'],
        'organisme'       => $CONFIG['organisme'],
        'competences'     => competences_texte($lot['competences'] ?? ''),
        'mention'         => $attestation['mention'] ?? '',
        'directeur'       => $CONFIG['directeur'] ?? '',
        'annee'           => date('Y', strtotime((string) $lot['date_delivrance']) ?: time()),
    ];
}

/** « Construction des murs\nPose de pavés » → « construction des murs, pose de pavés » */
function competences_texte(?string $liste): string
{
    $items = array_filter(array_map('trim', preg_split('/\R/u', (string) $liste)));
    $items = array_map(fn ($c) => mb_strtolower(mb_substr($c, 0, 1)) . mb_substr($c, 1), $items);
    return implode(', ', $items);
}

/** Découpe une ligne « Nom ; Mention » (ou deux colonnes collées depuis Excel). */
function decouper_participant(string $ligne): array
{
    $parties = preg_split('/\s*[;\t|]\s*/u', trim($ligne), 2);
    $nom = trim(preg_replace('/\s+/u', ' ', $parties[0] ?? ''));
    $mention = trim(preg_replace('/\s+/u', ' ', $parties[1] ?? ''));
    return [$nom, $mention];
}

function numero_attestation(int $id, string $date): string
{
    global $CONFIG;
    return sprintf('%s-%s-%05d', $CONFIG['prefixe_numero'] ?? 'ATT', date('Y', strtotime($date) ?: time()), $id);
}

/** « 01/09/2026 → 30/11/2026 » pour les tableaux. */
function periode_courte(?string $debut, ?string $fin): string
{
    if (!$debut) {
        return '—';
    }
    $d = date('d/m/Y', strtotime($debut));
    return ($fin && $fin !== $debut) ? $d . ' → ' . date('d/m/Y', strtotime($fin)) : $d;
}

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/qrcode.php';
require_once __DIR__ . '/metier.php';
require_once __DIR__ . '/sauvegarde.php';
require __DIR__ . '/layout.php';
