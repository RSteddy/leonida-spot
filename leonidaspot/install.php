<?php
require_once __DIR__ . '/config.php';

$messages = [];
$erreurs = [];

if (!mysqli_query($conn, "CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    $erreurs[] = "Création de la base impossible : " . mysqli_error($conn);
}

if (empty($erreurs) && !mysqli_select_db($conn, DB_NAME)) {
    $erreurs[] = "Sélection de la base impossible : " . mysqli_error($conn);
}

if (empty($erreurs)) {
    $queries = [
        "CREATE TABLE IF NOT EXISTS utilisateurs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            pseudo VARCHAR(50) NOT NULL UNIQUE,
            email VARCHAR(120) NOT NULL UNIQUE,
            mot_de_passe VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'joueur',
            date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS lieux (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titre VARCHAR(120) NOT NULL,
            region VARCHAR(80) NOT NULL,
            indice VARCHAR(255) DEFAULT NULL,
            image_url VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS ambiances (
            id INT AUTO_INCREMENT PRIMARY KEY,
            libelle VARCHAR(60) NOT NULL UNIQUE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS lieu_ambiance (
            lieu_id INT NOT NULL,
            ambiance_id INT NOT NULL,
            PRIMARY KEY (lieu_id, ambiance_id),
            CONSTRAINT fk_la_lieu FOREIGN KEY (lieu_id) REFERENCES lieux(id) ON DELETE CASCADE,
            CONSTRAINT fk_la_amb FOREIGN KEY (ambiance_id) REFERENCES ambiances(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS scores (
            id INT AUTO_INCREMENT PRIMARY KEY,
            utilisateur_id INT NOT NULL UNIQUE,
            score INT NOT NULL DEFAULT 0,
            temps_total INT NOT NULL DEFAULT 0,
            date_partie TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_sc_user FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    foreach ($queries as $sql) {
        if (!mysqli_query($conn, $sql)) {
            $erreurs[] = "Erreur SQL : " . mysqli_error($conn);
            break;
        }
    }
}

if (empty($erreurs)) {
    $res_count = mysqli_query($conn, "SELECT COUNT(*) AS total FROM lieux");
    $nb_lieux = 0;
    if ($res_count) {
        $row_c = mysqli_fetch_assoc($res_count);
        $nb_lieux = (int)($row_c['total'] ?? 0);
    }

    if ($nb_lieux === 0) {
        $lieux_initiaux = [
            // Vice City
            [
                'titre' => 'Vice City — Spot 1',
                'region' => 'Vice City',
                'indice' => 'Palmiers, front de mer et ambiance urbaine côtière.',
                'image_url' => 'assets/vice_city_1.jpg',
                'ambiances' => ['Urbain', 'Littoral'],
            ],
            [
                'titre' => 'Vice City — Spot 2',
                'region' => 'Vice City',
                'indice' => 'Avenue animée au cœur de la métropole de Leonida.',
                'image_url' => 'assets/vice_city_2.jpg',
                'ambiances' => ['Urbain', 'Nocturne'],
            ],
            [
                'titre' => 'Vice City — Spot 3',
                'region' => 'Vice City',
                'indice' => 'Quartier emblématique entre plage et gratte-ciels.',
                'image_url' => 'assets/vice_city_3.jpg',
                'ambiances' => ['Urbain', 'Littoral'],
            ],

            // Leonida Keys
            [
                'titre' => 'Leonida Keys — Spot 1',
                'region' => 'Leonida Keys',
                'indice' => 'Archipel tropical relié par des ponts au-dessus de l’eau turquoise.',
                'image_url' => 'assets/leonida_key_1.jpg',
                'ambiances' => ['Littoral', 'Tropical'],
            ],
            [
                'titre' => 'Leonida Keys — Spot 2',
                'region' => 'Leonida Keys',
                'indice' => 'Crique ensoleillée et horizon marin à perte de vue.',
                'image_url' => 'assets/leonida_key_2.jpg',
                'ambiances' => ['Littoral', 'Tropical'],
            ],
            [
                'titre' => 'Leonida Keys — Spot 3',
                'region' => 'Leonida Keys',
                'indice' => 'Îlots coralliens et eaux peu profondes au sud de la carte.',
                'image_url' => 'assets/leonida_key_3.jpg',
                'ambiances' => ['Littoral', 'Tropical'],
            ],

            // Grassrivers
            [
                'titre' => 'Grassrivers — Spot 1',
                'region' => 'Grassrivers',
                'indice' => 'Étendues marécageuses, roseaux et eaux calmes.',
                'image_url' => 'assets/grassriver_1.jpg',
                'ambiances' => ['Marécage', 'Sauvage'],
            ],
            [
                'titre' => 'Grassrivers — Spot 2',
                'region' => 'Grassrivers',
                'indice' => 'Bayou dense entouré de cyprès et de végétation humide.',
                'image_url' => 'assets/grassriver_2.jpg',
                'ambiances' => ['Marécage', 'Sauvage'],
            ],
            [
                'titre' => 'Grassrivers — Spot 3',
                'region' => 'Grassrivers',
                'indice' => 'Zones humides sauvages typiques de l’intérieur des terres.',
                'image_url' => 'assets/grassriver_3.jpg',
                'ambiances' => ['Marécage', 'Sauvage'],
            ],

            // Port Gellhorn
            [
                'titre' => 'Port Gellhorn — Spot 1',
                'region' => 'Port Gellhorn',
                'indice' => 'Secteur portuaire et côte plus brute à l’ouest.',
                'image_url' => 'assets/port_gellhorn_1.jpg',
                'ambiances' => ['Littoral', 'Urbain'],
            ],
            [
                'titre' => 'Port Gellhorn — Spot 2',
                'region' => 'Port Gellhorn',
                'indice' => 'Front de mer populaire et infrastructures côtières.',
                'image_url' => 'assets/port_gellhorn_2.jpg',
                'ambiances' => ['Littoral', 'Urbain'],
            ],
            [
                'titre' => 'Port Gellhorn — Spot 3',
                'region' => 'Port Gellhorn',
                'indice' => 'Quartier côtier en retrait des grands complexes touristiques.',
                'image_url' => 'assets/port_gellhorn_3.jpg',
                'ambiances' => ['Littoral', 'Urbain'],
            ],

            // Mount Kalaga
            [
                'titre' => 'Mount Kalaga — Spot 1',
                'region' => 'Mount Kalaga',
                'indice' => 'Reliefs boisés, sentiers naturels et panorama en altitude.',
                'image_url' => 'assets/mount_kalaga_1.jpg',
                'ambiances' => ['Sauvage', 'Forêt'],
            ],
            [
                'titre' => 'Mount Kalaga — Spot 2',
                'region' => 'Mount Kalaga',
                'indice' => 'Massif forestier escarpé au nord de Leonida.',
                'image_url' => 'assets/mount_kalaga_2.jpg',
                'ambiances' => ['Sauvage', 'Forêt'],
            ],
        ];

        $stmt_lieu = mysqli_prepare($conn, "INSERT INTO lieux (titre, region, indice, image_url) VALUES (?, ?, ?, ?)");
        $stmt_amb = mysqli_prepare($conn, "INSERT IGNORE INTO ambiances (libelle) VALUES (?)");
        $stmt_get_amb = mysqli_prepare($conn, "SELECT id FROM ambiances WHERE libelle = ? LIMIT 1");
        $stmt_lien = mysqli_prepare($conn, "INSERT IGNORE INTO lieu_ambiance (lieu_id, ambiance_id) VALUES (?, ?)");

        if ($stmt_lieu && $stmt_amb && $stmt_get_amb && $stmt_lien) {
            foreach ($lieux_initiaux as $lieu) {
                mysqli_stmt_bind_param($stmt_lieu, "ssss", $lieu['titre'], $lieu['region'], $lieu['indice'], $lieu['image_url']);
                mysqli_stmt_execute($stmt_lieu);
                $lieu_id = (int)mysqli_insert_id($conn);

                foreach ($lieu['ambiances'] as $amb_lib) {
                    mysqli_stmt_bind_param($stmt_amb, "s", $amb_lib);
                    mysqli_stmt_execute($stmt_amb);

                    mysqli_stmt_bind_param($stmt_get_amb, "s", $amb_lib);
                    mysqli_stmt_execute($stmt_get_amb);
                    $res_a = mysqli_stmt_get_result($stmt_get_amb);
                    $row_a = mysqli_fetch_assoc($res_a);
                    if ($row_a) {
                        $amb_id = (int)$row_a['id'];
                        mysqli_stmt_bind_param($stmt_lien, "ii", $lieu_id, $amb_id);
                        mysqli_stmt_execute($stmt_lien);
                    }
                }
            }
            $messages[] = "14 lieux de Leonida (sans Ambrosia) et leurs images locales ont été insérés.";
        } else {
            $erreurs[] = "Préparation des requêtes d'insertion impossible.";
        }

        if ($stmt_lieu) mysqli_stmt_close($stmt_lieu);
        if ($stmt_amb) mysqli_stmt_close($stmt_amb);
        if ($stmt_get_amb) mysqli_stmt_close($stmt_get_amb);
        if ($stmt_lien) mysqli_stmt_close($stmt_lien);
    } else {
        $messages[] = "La table lieux contient déjà des entrées ($nb_lieux). Vide lieux et lieu_ambiance si tu veux recharger les images.";
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Installation — Leonida Spot</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <main>
        <section class="admin-bloc">
            <h2>Installation de Leonida Spot</h2>
            <?php foreach ($erreurs as $err): ?>
                <div class="feedback ko"><?= htmlspecialchars($err) ?></div>
            <?php endforeach; ?>
            <?php foreach ($messages as $msg): ?>
                <div class="feedback ok"><?= htmlspecialchars($msg) ?></div>
            <?php endforeach; ?>
            <a href="index.php" class="btn-jouer">Aller à Leonida Spot</a>
        </section>
    </main>
</body>
</html>