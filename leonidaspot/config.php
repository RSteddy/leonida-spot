<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'leonida_spot');

define('NB_LIEUX_PARTIE', 7);
define('DUREE_MANCHE', 60);

$REGIONS_LEONIDA = [
    'Vice City',
    'Leonida Keys',
    'Grassrivers',
    'Port Gellhorn',
    'Mount Kalaga',
];

$conn = @mysqli_connect(DB_HOST, DB_USER, DB_PASS);
if (!$conn) {
    die("Erreur de connexion MySQL : " . mysqli_connect_error());
}
mysqli_set_charset($conn, "utf8mb4");

$db_name_esc = mysqli_real_escape_string($conn, DB_NAME);
if (!@mysqli_select_db($conn, DB_NAME)) {
    if (!mysqli_query($conn, "CREATE DATABASE IF NOT EXISTS `{$db_name_esc}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        die("Erreur création base de données : " . mysqli_error($conn));
    }
    if (!mysqli_select_db($conn, DB_NAME)) {
        die("Erreur sélection base de données : " . mysqli_error($conn));
    }
}

function definir_cookie_pref(string $nom, string $valeur): void
{
    setcookie($nom, $valeur, [
        'expires' => time() + (30 * 24 * 3600),
        'path' => '/',
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
}

function supprimer_cookie_pref(string $nom): void
{
    setcookie($nom, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
}

function calculer_points_manche(int $secondes_ecoulees, int $duree_max = DUREE_MANCHE): int
{
    $sec = max(0, min($duree_max, $secondes_ecoulees));
    $tranches = intdiv($sec, 5);
    return max(0, 1000 - ($tranches * 50));
}

function est_meilleur_score(int $nouveau_score, int $nouveau_temps, int $ancien_score, int $ancien_temps): bool
{
    if ($nouveau_score !== $ancien_score) {
        return $nouveau_score > $ancien_score;
    }
    return $nouveau_temps < $ancien_temps;
}

function formater_duree(int $secondes): string
{
    $sec = max(0, $secondes);
    $min = intdiv($sec, 60);
    $rem = $sec % 60;
    return sprintf('%02d:%02d', $min, $rem);
}

function creer_placeholder(string $texte, string $couleur1 = '#1e1033', string $couleur2 = '#ff5e99'): string
{
    $safe = htmlspecialchars($texte, ENT_QUOTES, 'UTF-8');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="450" viewBox="0 0 800 450">'
        . '<defs><linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%">'
        . '<stop offset="0%" stop-color="' . $couleur1 . '"/>'
        . '<stop offset="100%" stop-color="' . $couleur2 . '"/>'
        . '</linearGradient></defs>'
        . '<rect width="800" height="450" fill="url(#g)"/>'
        . '<text x="400" y="235" font-family="Segoe UI, Arial, sans-serif" font-size="34" font-weight="bold" fill="#ffffff" text-anchor="middle">' . $safe . '</text>'
        . '</svg>';
    return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
}