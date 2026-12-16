<?php
require_once __DIR__ . '/config.php';

$db_res = mysqli_query($conn, "SHOW DATABASES LIKE '" . DB_NAME . "'");
if (!$db_res || mysqli_num_rows($db_res) === 0) {
    header("Location: install.php");
    exit;
}
mysqli_select_db($conn, DB_NAME);
mysqli_set_charset($conn, "utf8mb4");

$erreur_connexion = '';
$erreur_inscription = '';
$feedback_admin_ok = '';
$feedback_admin_ko = '';
$scroll_vers_jeu = false;

// Déconnexion
if (isset($_GET['deconnexion'])) {
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit;
}

$est_connecte = !empty($_SESSION['user_id']);
$role_courant = $_SESSION['role'] ?? 'joueur';
$est_admin = $est_connecte && ($role_courant === 'admin');
$peut_jouer = $est_connecte && !$est_admin;

// Un admin ne doit jamais avoir de partie active en session
if ($est_admin && isset($_SESSION['partie'])) {
    unset($_SESSION['partie']);
}

// Préférences (enregistrement ou réinitialisation)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'prefs') {
    $prefs_action = $_POST['prefs_action'] ?? 'save';
    if ($prefs_action === 'reset') {
        supprimer_cookie_pref('ls_theme');
        supprimer_cookie_pref('ls_ambiances');
    } else {
        $themes_valides = ['defaut', 'nuit_violette', 'vice_sunset'];
        $theme_choisi = $_POST['theme'] ?? 'defaut';
        if (!in_array($theme_choisi, $themes_valides, true)) {
            $theme_choisi = 'defaut';
        }

        $ambiances_choisies = ($_POST['ambiances'] ?? 'visibles') === 'masquees' ? 'masquees' : 'visibles';

        definir_cookie_pref('ls_theme', $theme_choisi);
        definir_cookie_pref('ls_ambiances', $ambiances_choisies);
    }
    header("Location: index.php");
    exit;
}

// Traitement du formulaire de connexion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'connexion') {
    $identifiant = trim($_POST['identifiant'] ?? '');
    $mot_de_passe = $_POST['mot_de_passe'] ?? '';

    if ($identifiant === '' || $mot_de_passe === '') {
        $erreur_connexion = "Veuillez saisir votre identifiant et votre mot de passe.";
    } else {
        $stmt = mysqli_prepare($conn, "SELECT id, pseudo, email, mot_de_passe, role FROM utilisateurs WHERE pseudo = ? OR email = ? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $identifiant, $identifiant);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $utilisateur = mysqli_fetch_assoc($res);
            mysqli_stmt_close($stmt);

            if (!$utilisateur) {
                $_SESSION['flash_info'] = "Aucun compte trouvé pour « " . $identifiant . " ». Crée ton compte ci-dessous.";
                $_SESSION['prefill_identifiant'] = $identifiant;
                header("Location: index.php?vue=inscription");
                exit;
            } elseif (!password_verify($mot_de_passe, $utilisateur['mot_de_passe'])) {
                $erreur_connexion = "Mot de passe incorrect.";
            } else {
                unset($_SESSION['partie']);
                $_SESSION['user_id'] = (int)$utilisateur['id'];
                $_SESSION['pseudo'] = $utilisateur['pseudo'];
                $_SESSION['role'] = $utilisateur['role'] ?? 'joueur';
                header("Location: index.php");
                exit;
            }
        } else {
            $erreur_connexion = "Erreur interne lors de la vérification du compte.";
        }
    }
}

// Traitement du formulaire d'inscription
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'inscription') {
    $pseudo = trim($_POST['pseudo'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mot_de_passe = $_POST['mot_de_passe'] ?? '';
    $confirmation = $_POST['confirmation_mot_de_passe'] ?? '';

    if ($pseudo === '' || $email === '' || $mot_de_passe === '') {
        $erreur_inscription = "Veuillez remplir tous les champs obligatoires.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreur_inscription = "Adresse e-mail invalide.";
    } elseif (strlen($mot_de_passe) < 6) {
        $erreur_inscription = "Le mot de passe doit contenir au moins 6 caractères.";
    } elseif ($mot_de_passe !== $confirmation) {
        $erreur_inscription = "La confirmation du mot de passe ne correspond pas.";
    } else {
        $stmt_check = mysqli_prepare($conn, "SELECT id FROM utilisateurs WHERE pseudo = ? OR email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt_check, "ss", $pseudo, $email);
        mysqli_stmt_execute($stmt_check);
        $res_check = mysqli_stmt_get_result($stmt_check);
        $existant = mysqli_fetch_assoc($res_check);
        mysqli_stmt_close($stmt_check);

        if ($existant) {
            $erreur_inscription = "Ce pseudo ou cette adresse e-mail est déjà utilisé.";
        } else {
            $hash = password_hash($mot_de_passe, PASSWORD_DEFAULT);
            $role = 'joueur';
            $stmt_ins = mysqli_prepare($conn, "INSERT INTO utilisateurs (pseudo, email, mot_de_passe, role) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt_ins, "ssss", $pseudo, $email, $hash, $role);

            if (mysqli_stmt_execute($stmt_ins)) {
                $nouvel_id = mysqli_insert_id($conn);
                mysqli_stmt_close($stmt_ins);

                unset($_SESSION['partie']);
                $_SESSION['user_id'] = (int)$nouvel_id;
                $_SESSION['pseudo'] = $pseudo;
                $_SESSION['role'] = $role;
                header("Location: index.php");
                exit;
            } else {
                $erreur_inscription = "Impossible de créer le compte pour le moment.";
                mysqli_stmt_close($stmt_ins);
            }
        }
    }
}

// Actions réservées à l'administrateur
if ($est_admin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'admin_ajouter_lieu') {
        $titre = trim($_POST['titre'] ?? '');
        $region = trim($_POST['region'] ?? '');
        $indice = trim($_POST['indice'] ?? '');
        $image_url = trim($_POST['image_url'] ?? '');

        if ($titre === '' || !in_array($region, $REGIONS_LEONIDA, true) || $image_url === '') {
            $feedback_admin_ko = "Titre, région valide et chemin d'image requis.";
        } else {
            $stmt_add = mysqli_prepare($conn, "INSERT INTO lieux (titre, region, indice, image_url) VALUES (?, ?, ?, ?)");
            if ($stmt_add) {
                $indice_val = ($indice !== '') ? $indice : null;
                mysqli_stmt_bind_param($stmt_add, "ssss", $titre, $region, $indice_val, $image_url);
                if (mysqli_stmt_execute($stmt_add)) {
                    $feedback_admin_ok = "Lieu « " . $titre . " » ajouté.";
                } else {
                    $feedback_admin_ko = "Erreur lors de l'ajout du lieu.";
                }
                mysqli_stmt_close($stmt_add);
            }
        }
    } elseif ($_POST['action'] === 'admin_supprimer_lieu') {
        $lieu_id = (int)($_POST['lieu_id'] ?? 0);
        if ($lieu_id > 0) {
            $stmt_del = mysqli_prepare($conn, "DELETE FROM lieux WHERE id = ?");
            if ($stmt_del) {
                mysqli_stmt_bind_param($stmt_del, "i", $lieu_id);
                if (mysqli_stmt_execute($stmt_del)) {
                    $feedback_admin_ok = "Lieu supprimé.";
                } else {
                    $feedback_admin_ko = "Suppression du lieu impossible.";
                }
                mysqli_stmt_close($stmt_del);
            }
        }
    } elseif ($_POST['action'] === 'admin_supprimer_utilisateur') {
        $cible_id = (int)($_POST['utilisateur_id'] ?? 0);
        if ($cible_id <= 0) {
            $feedback_admin_ko = "Compte invalide.";
        } elseif ($cible_id === (int)$_SESSION['user_id']) {
            $feedback_admin_ko = "Tu ne peux pas supprimer ton propre compte admin.";
        } else {
            $stmt_del_u = mysqli_prepare($conn, "DELETE FROM utilisateurs WHERE id = ?");
            if ($stmt_del_u) {
                mysqli_stmt_bind_param($stmt_del_u, "i", $cible_id);
                if (mysqli_stmt_execute($stmt_del_u)) {
                    $feedback_admin_ok = "Compte supprimé (ainsi que ses scores associés).";
                } else {
                    $feedback_admin_ko = "Suppression du compte impossible.";
                }
                mysqli_stmt_close($stmt_del_u);
            }
        }
    } elseif ($_POST['action'] === 'admin_supprimer_score') {
        $score_id = (int)($_POST['score_id'] ?? 0);
        if ($score_id > 0) {
            $stmt_del_s = mysqli_prepare($conn, "DELETE FROM scores WHERE id = ?");
            if ($stmt_del_s) {
                mysqli_stmt_bind_param($stmt_del_s, "i", $score_id);
                if (mysqli_stmt_execute($stmt_del_s)) {
                    $feedback_admin_ok = "Score supprimé du classement.";
                } else {
                    $feedback_admin_ko = "Suppression du score impossible.";
                }
                mysqli_stmt_close($stmt_del_s);
            }
        }
    }
}

// Chargement des lieux et de leurs ambiances depuis la base
$lieux_dispos = [];
$res_lieux = mysqli_query($conn, "SELECT id, titre, region, indice, image_url FROM lieux ORDER BY id ASC");
if ($res_lieux && mysqli_num_rows($res_lieux) > 0) {
    $ambiances_par_lieu = [];
    $res_amb = mysqli_query(
        $conn,
        "SELECT la.lieu_id, a.libelle
         FROM lieu_ambiance la
         JOIN ambiances a ON a.id = la.ambiance_id"
    );
    if ($res_amb) {
        while ($ra = mysqli_fetch_assoc($res_amb)) {
            $ambiances_par_lieu[(int)$ra['lieu_id']][] = $ra['libelle'];
        }
    }

    while ($row = mysqli_fetch_assoc($res_lieux)) {
        $lid = (int)$row['id'];
        $row['ambiances'] = $ambiances_par_lieu[$lid] ?? [];
        $lieux_dispos[] = $row;
    }
}

// Démarrer ou relancer une partie (interdit aux admins)
if ($peut_jouer && !empty($lieux_dispos) && (isset($_GET['nouvelle_partie']) || empty($_SESSION['partie']))) {
    $selection = $lieux_dispos;
    shuffle($selection);
    $selection = array_slice($selection, 0, min(NB_LIEUX_PARTIE, count($selection)));

    $_SESSION['partie'] = [
        'lieux' => $selection,
        'index_manche' => 0,
        'score' => 0,
        'temps_total' => 0,
        'debut_manche' => time(),
        'terminee' => false,
        'revelation' => null,
    ];
    if (isset($_GET['nouvelle_partie'])) {
        header("Location: index.php?jeu=1#zone-jeu");
        exit;
    }
}

// Passer de l'écran de révélation à la manche suivante (ou à l'écran de fin)
if ($peut_jouer && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'continuer') {
    $scroll_vers_jeu = true;
    if (!empty($_SESSION['partie'])) {
        $_SESSION['partie']['revelation'] = null;
        if ($_SESSION['partie']['index_manche'] >= count($_SESSION['partie']['lieux'])) {
            $_SESSION['partie']['terminee'] = true;
        } else {
            $_SESSION['partie']['debut_manche'] = time();
        }
    }
}

// Valider une réponse de manche
if ($peut_jouer && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'repondre') {
    $scroll_vers_jeu = true;
    if (!empty($_SESSION['partie']) && empty($_SESSION['partie']['terminee']) && empty($_SESSION['partie']['revelation'])) {
        $idx = (int)$_SESSION['partie']['index_manche'];
        $lieu_actuel = $_SESSION['partie']['lieux'][$idx] ?? null;
        $region_choisie = trim($_POST['region'] ?? '');

        $debut_manche = (int)($_SESSION['partie']['debut_manche'] ?? time());
        $ecoule_reel = max(0, time() - $debut_manche);
        $ecoule_compte = min(DUREE_MANCHE, $ecoule_reel);
        $_SESSION['partie']['temps_total'] += $ecoule_compte;

        $gagne = 0;
        $reussi = false;
        if ($lieu_actuel && $region_choisie === $lieu_actuel['region']) {
            $gagne = ($ecoule_reel >= DUREE_MANCHE) ? 0 : calculer_points_manche($ecoule_compte, DUREE_MANCHE);
            $_SESSION['partie']['score'] += $gagne;
            if ($gagne > 0) {
                $reussi = true;
                $message_rev = "Bien joué ! Tu as trouvé " . $lieu_actuel['region'] . " (+ " . $gagne . " pts).";
            } else {
                $message_rev = "Bonne région (" . $lieu_actuel['region'] . "), mais le temps de " . DUREE_MANCHE . "s était écoulé (+0 pt).";
            }
        } else {
            $bonne_rep = $lieu_actuel['region'] ?? 'inconnue';
            $message_rev = "Raté ! C'était " . $bonne_rep . " (+0 pt).";
        }

        $_SESSION['partie']['revelation'] = [
            'ok' => $reussi,
            'message' => $message_rev,
            'titre' => $lieu_actuel['titre'] ?? 'Lieu inconnu',
            'region' => $lieu_actuel['region'] ?? 'Région inconnue',
            'indice' => $lieu_actuel['indice'] ?? '',
            'image_url' => $lieu_actuel['image_url'] ?? '',
            'points_gagnes' => $gagne,
            'est_derniere_manche' => ($idx + 1) >= count($_SESSION['partie']['lieux']),
        ];

        $_SESSION['partie']['index_manche']++;
        $_SESSION['partie']['debut_manche'] = null;

        if ($_SESSION['partie']['revelation']['est_derniere_manche']) {
            $score_final = (int)$_SESSION['partie']['score'];
            $temps_final = (int)$_SESSION['partie']['temps_total'];
            $uid = (int)$_SESSION['user_id'];

            $stmt_sc = mysqli_prepare($conn, "SELECT id, score, temps_total FROM scores WHERE utilisateur_id = ? LIMIT 1");
            if ($stmt_sc) {
                mysqli_stmt_bind_param($stmt_sc, "i", $uid);
                mysqli_stmt_execute($stmt_sc);
                $res_sc = mysqli_stmt_get_result($stmt_sc);
                $ligne_sc = mysqli_fetch_assoc($res_sc);
                mysqli_stmt_close($stmt_sc);

                if (!$ligne_sc) {
                    $stmt_ins_sc = mysqli_prepare($conn, "INSERT INTO scores (utilisateur_id, score, temps_total) VALUES (?, ?, ?)");
                    if ($stmt_ins_sc) {
                        mysqli_stmt_bind_param($stmt_ins_sc, "iii", $uid, $score_final, $temps_final);
                        mysqli_stmt_execute($stmt_ins_sc);
                        mysqli_stmt_close($stmt_ins_sc);
                    }
                } elseif (est_meilleur_score($score_final, $temps_final, $ligne_sc['score'], $ligne_sc['temps_total'])) {
                    $stmt_upd_sc = mysqli_prepare($conn, "UPDATE scores SET score = ?, temps_total = ?, date_partie = CURRENT_TIMESTAMP WHERE id = ?");
                    if ($stmt_upd_sc) {
                        $sid = (int)$ligne_sc['id'];
                        mysqli_stmt_bind_param($stmt_upd_sc, "iii", $score_final, $temps_final, $sid);
                        mysqli_stmt_execute($stmt_upd_sc);
                        mysqli_stmt_close($stmt_upd_sc);
                    }
                }
            }
        }
    }
}

$theme_cookie = $_COOKIE['ls_theme'] ?? null;
$ambiances_cookie = $_COOKIE['ls_ambiances'] ?? null;

$theme_actif = $theme_cookie ?? 'defaut';
$ambiances_mode = $ambiances_cookie ?? 'visibles';

$classe_theme = match ($theme_actif) {
    'nuit_violette' => 'theme-nuit-violette',
    'vice_sunset'   => 'theme-vice-sunset',
    default         => 'theme-defaut',
};

$libelle_theme = match ($theme_actif) {
    'nuit_violette' => 'Nuit Violette',
    'vice_sunset'   => 'Vice Sunset',
    default         => ($theme_cookie === null ? 'aucun' : 'Standard'),
};

$libelle_ambiances = $ambiances_cookie === null
    ? 'aucun'
    : ($ambiances_mode === 'masquees' ? 'Masquées' : 'Visibles');

$vue = $_GET['vue'] ?? 'connexion';
if (!in_array($vue, ['connexion', 'inscription'], true)) {
    $vue = 'connexion';
}

$flash_info = $_SESSION['flash_info'] ?? '';
unset($_SESSION['flash_info']);

$prefill = $_SESSION['prefill_identifiant'] ?? '';
unset($_SESSION['prefill_identifiant']);

$prefill_email = filter_var($prefill, FILTER_VALIDATE_EMAIL) ? $prefill : '';
$prefill_pseudo = ($prefill !== '' && $prefill_email === '') ? $prefill : '';

$en_jeu = $peut_jouer && (
    isset($_GET['jeu'])
    || (isset($_POST['action']) && in_array($_POST['action'], ['repondre', 'continuer'], true))
);

$partie = $peut_jouer ? ($_SESSION['partie'] ?? null) : null;
$revelation = $partie['revelation'] ?? null;
$partie_terminee = !empty($partie['terminee']);
$idx_courant = (int)($partie['index_manche'] ?? 0);
$lieu_courant = $partie['lieux'][$idx_courant] ?? null;

$secondes_restantes_initiales = DUREE_MANCHE;
if ($en_jeu && $partie && !$partie_terminee && !$revelation && $lieu_courant) {
    $debut_actuel = (int)($partie['debut_manche'] ?? time());
    $ecoule_deja = max(0, time() - $debut_actuel);
    $secondes_restantes_initiales = max(0, DUREE_MANCHE - $ecoule_deja);
}

$ambiances_manche = $lieu_courant['ambiances'] ?? [];

// Récupération du classement + stats joueur connecté
$classement = [];
$stats_joueur = null;
$res_cl = mysqli_query(
    $conn,
    "SELECT s.id AS score_id, u.id, u.pseudo, s.score, s.temps_total
     FROM scores s
     JOIN utilisateurs u ON u.id = s.utilisateur_id
     ORDER BY s.score DESC, s.temps_total ASC"
);
if ($res_cl) {
    $position = 0;
    while ($r = mysqli_fetch_assoc($res_cl)) {
        $position++;
        if ($est_admin || count($classement) < 10) {
            $classement[] = $r;
        }
        if ($peut_jouer && (int)$r['id'] === (int)$_SESSION['user_id']) {
            $stats_joueur = [
                'rang' => $position,
                'score' => (int)$r['score'],
                'temps_total' => (int)$r['temps_total'],
            ];
        }
    }
}

// Liste des utilisateurs pour le panneau admin
$utilisateurs_liste = [];
if ($est_admin) {
    $res_users = mysqli_query($conn, "SELECT id, pseudo, email, role, date_creation FROM utilisateurs ORDER BY id ASC");
    if ($res_users) {
        while ($u = mysqli_fetch_assoc($res_users)) {
            $utilisateurs_liste[] = $u;
        }
    }
}

$afficher_panneau_joueur = $peut_jouer;
$afficher_panneau_admin = $est_admin;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leonida Spot</title>
    <link rel="icon" type="image/png" href="assets/logo.png">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="<?= htmlspecialchars($classe_theme) ?>">
    <nav>
        <div class="nav-gauche">
            <a href="index.php">Accueil</a>
            <?php if ($peut_jouer): ?>
                <a href="index.php?jeu=1#zone-jeu">Jouer</a>
            <?php elseif ($est_admin): ?>
                <a href="index.php#zone-admin">Administration</a>
            <?php else: ?>
                <a href="index.php?vue=connexion">Connexion</a>
                <a href="index.php?vue=inscription">Inscription</a>
            <?php endif; ?>
        </div>
        <div class="nav-droite">
            <?php if ($est_connecte): ?>
                <span><?= htmlspecialchars($_SESSION['pseudo']) ?><?= $est_admin ? ' (Admin)' : '' ?></span>
                <a href="index.php?deconnexion=1">Déconnexion</a>
            <?php endif; ?>
        </div>
    </nav>

    <header>
        <img src="assets/logo.png" alt="Logo Leonida Spot" class="logo-centre">
        <h1>Leonida Spot</h1>
        <p class="sous-titre">
            <?= $est_admin
                ? "Espace d'administration — gestion des lieux, des comptes et des scores"
                : "Explore Leonida et devine la région avant la fin du chrono" ?>
        </p>
        <?php if ($peut_jouer && (!$en_jeu || $partie_terminee)): ?>
            <a href="index.php?nouvelle_partie=1" class="btn-jouer">Jouer</a>
        <?php endif; ?>
    </header>

    <div class="layout-global <?= ($afficher_panneau_joueur || $afficher_panneau_admin) ? 'avec-panneau' : '' ?>">
        <main id="zone-jeu">
            <?php if (!$est_connecte): ?>
                <section class="box-auth">
                    <?php if ($flash_info !== ''): ?>
                        <div class="feedback ok"><?= htmlspecialchars($flash_info) ?></div>
                    <?php endif; ?>

                    <?php if ($vue === 'inscription'): ?>
                        <h2>Créer un compte</h2>
                        <?php if ($erreur_inscription !== ''): ?>
                            <div class="feedback ko"><?= htmlspecialchars($erreur_inscription) ?></div>
                        <?php endif; ?>
                        <form method="post" action="index.php?vue=inscription">
                            <input type="hidden" name="action" value="inscription">

                            <label for="reg-pseudo">Pseudo</label>
                            <input id="reg-pseudo" type="text" name="pseudo" value="<?= htmlspecialchars($prefill_pseudo !== '' ? $prefill_pseudo : ($_POST['pseudo'] ?? '')) ?>" required>

                            <label for="reg-email">Adresse e-mail</label>
                            <input id="reg-email" type="email" name="email" value="<?= htmlspecialchars($prefill_email !== '' ? $prefill_email : ($_POST['email'] ?? '')) ?>" required>

                            <label for="reg-pass">Mot de passe</label>
                            <input id="reg-pass" type="password" name="mot_de_passe" required>

                            <label for="reg-confirm">Confirmer le mot de passe</label>
                            <input id="reg-confirm" type="password" name="confirmation_mot_de_passe" required>

                            <div class="auth-btns">
                                <button type="submit" class="btn-register">Créer mon compte</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <h2>Se connecter</h2>
                        <?php if ($erreur_connexion !== ''): ?>
                            <div class="feedback ko"><?= htmlspecialchars($erreur_connexion) ?></div>
                        <?php endif; ?>
                        <form method="post" action="index.php?vue=connexion">
                            <input type="hidden" name="action" value="connexion">

                            <label for="login-id">Pseudo ou e-mail</label>
                            <input id="login-id" type="text" name="identifiant" value="<?= htmlspecialchars($_POST['identifiant'] ?? '') ?>" required>

                            <label for="login-pass">Mot de passe</label>
                            <input id="login-pass" type="password" name="mot_de_passe" required>

                            <div class="auth-btns">
                                <button type="submit" class="btn-login">Se connecter</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </section>
            <?php elseif ($est_admin): ?>
                <?php if ($feedback_admin_ok !== ''): ?>
                    <div class="feedback ok"><?= htmlspecialchars($feedback_admin_ok) ?></div>
                <?php endif; ?>
                <?php if ($feedback_admin_ko !== ''): ?>
                    <div class="feedback ko"><?= htmlspecialchars($feedback_admin_ko) ?></div>
                <?php endif; ?>

                <section id="zone-admin" class="admin-bloc">
                    <h2>Administration — Gestion des lieux</h2>
                    <form method="post" action="index.php#zone-admin">
                        <input type="hidden" name="action" value="admin_ajouter_lieu">

                        <label for="lieu-titre">Titre du lieu</label>
                        <input id="lieu-titre" type="text" name="titre" required>

                        <label for="lieu-region">Région</label>
                        <select id="lieu-region" name="region" required>
                            <?php foreach ($REGIONS_LEONIDA as $region): ?>
                                <option value="<?= htmlspecialchars($region) ?>"><?= htmlspecialchars($region) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <label for="lieu-image">Chemin de l'image locale (ex. assets/vice_city_1.jpg)</label>
                        <input id="lieu-image" type="text" name="image_url" required>

                        <label for="lieu-indice">Indice (optionnel)</label>
                        <input id="lieu-indice" type="text" name="indice">

                        <div class="auth-btns">
                            <button type="submit" class="btn-login">Ajouter le lieu</button>
                        </div>
                    </form>

                    <h3>Lieux enregistrés (<?= count($lieux_dispos) ?>)</h3>
                    <?php if (!empty($lieux_dispos)): ?>
                        <table class="table-classement">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Titre</th>
                                    <th>Région</th>
                                    <th>Image</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lieux_dispos as $lieu): ?>
                                    <tr>
                                        <td><?= (int)$lieu['id'] ?></td>
                                        <td><?= htmlspecialchars($lieu['titre']) ?></td>
                                        <td><?= htmlspecialchars($lieu['region']) ?></td>
                                        <td><?= htmlspecialchars($lieu['image_url']) ?></td>
                                        <td>
                                            <form method="post" action="index.php#zone-admin" style="display:inline;">
                                                <input type="hidden" name="action" value="admin_supprimer_lieu">
                                                <input type="hidden" name="lieu_id" value="<?= (int)$lieu['id'] ?>">
                                                <button type="submit" class="btn-danger">Supprimer</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="sous-titre">Aucun lieu en base.</p>
                    <?php endif; ?>
                </section>

                <section id="zone-comptes" class="admin-bloc">
                    <h2>Administration — Comptes enregistrés (<?= count($utilisateurs_liste) ?>)</h2>
                    <?php if (!empty($utilisateurs_liste)): ?>
                        <table class="table-classement">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Pseudo</th>
                                    <th>E-mail</th>
                                    <th>Rôle</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($utilisateurs_liste as $u): ?>
                                    <tr>
                                        <td><?= (int)$u['id'] ?></td>
                                        <td><?= htmlspecialchars($u['pseudo']) ?></td>
                                        <td><?= htmlspecialchars($u['email']) ?></td>
                                        <td><?= htmlspecialchars($u['role']) ?></td>
                                        <td>
                                            <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                                                <form method="post" action="index.php#zone-comptes" style="display:inline;">
                                                    <input type="hidden" name="action" value="admin_supprimer_utilisateur">
                                                    <input type="hidden" name="utilisateur_id" value="<?= (int)$u['id'] ?>">
                                                    <button type="submit" class="btn-danger">Supprimer</button>
                                                </form>
                                            <?php else: ?>
                                                <span>Compte actif</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="sous-titre">Aucun compte enregistré.</p>
                    <?php endif; ?>
                </section>
            <?php elseif ($en_jeu && $partie && $revelation): ?>
                <div class="revelation-overlay">
                    <section class="revelation-carte">
                        <div class="feedback <?= $revelation['ok'] ? 'ok' : 'ko' ?>">
                            <?= htmlspecialchars($revelation['message']) ?>
                        </div>

                        <img
                            src="<?= htmlspecialchars($revelation['image_url'] ?: creer_placeholder($revelation['titre'], '#1e1033', '#ff5e99')) ?>"
                            alt="<?= htmlspecialchars($revelation['titre']) ?>"
                            class="visuel"
                        >

                        <h2><?= htmlspecialchars($revelation['titre']) ?></h2>
                        <p class="sous-titre">Région : <strong><?= htmlspecialchars($revelation['region']) ?></strong></p>
                        <?php if (!empty($revelation['indice'])): ?>
                            <p class="sous-titre"><?= htmlspecialchars($revelation['indice']) ?></p>
                        <?php endif; ?>

                        <form method="post" action="index.php?jeu=1#zone-jeu">
                            <input type="hidden" name="action" value="continuer">
                            <button type="submit" class="btn-jouer">Continuer</button>
                        </form>
                    </section>
                </div>
            <?php elseif ($en_jeu && $partie && !$partie_terminee && $lieu_courant): ?>
                <section class="admin-bloc">
                    <div class="barre-infos">
                        <span>Manche <?= $idx_courant + 1 ?> / <?= count($partie['lieux']) ?></span>
                        <span>Score : <?= (int)$partie['score'] ?> pts</span>
                        <span class="chrono <?= $secondes_restantes_initiales <= 10 ? 'alerte' : '' ?>" id="chrono"><?= $secondes_restantes_initiales ?>s</span>
                    </div>

                    <img
                        src="<?= htmlspecialchars($lieu_courant['image_url'] ?: creer_placeholder($lieu_courant['titre'], '#1e1033', '#ff5e99')) ?>"
                        alt="<?= htmlspecialchars($lieu_courant['titre']) ?>"
                        class="visuel"
                    >

                    <?php if (!empty($lieu_courant['indice'])): ?>
                        <p class="sous-titre"><?= htmlspecialchars($lieu_courant['indice']) ?></p>
                    <?php endif; ?>

                    <?php if ($ambiances_mode === 'visibles' && !empty($ambiances_manche)): ?>
                        <div>
                            <?php foreach ($ambiances_manche as $amb): ?>
                                <span class="badge-amb"><?= htmlspecialchars($amb) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="index.php?jeu=1#zone-jeu" class="grille-regions">
                        <input type="hidden" name="action" value="repondre">
                        <?php foreach ($REGIONS_LEONIDA as $region): ?>
                            <button type="submit" name="region" value="<?= htmlspecialchars($region) ?>" class="btn-region">
                                <?= htmlspecialchars($region) ?>
                            </button>
                        <?php endforeach; ?>
                    </form>
                </section>
            <?php elseif ($en_jeu && $partie && $partie_terminee): ?>
                <section class="admin-bloc">
                    <h2>Partie terminée</h2>
                    <p class="sous-titre">
                        Score final : <strong><?= (int)$partie['score'] ?> pts</strong> —
                        Temps total : <strong><?= htmlspecialchars(formater_duree($partie['temps_total'])) ?></strong>
                    </p>
                    <a href="index.php?nouvelle_partie=1" class="btn-jouer">Rejouer</a>
                </section>
            <?php else: ?>
                <section class="cartes">
                    <div class="carte">
                        <h2>7 lieux</h2>
                        <p>Enchaîne plusieurs manches à travers les régions de Leonida et vise le meilleur score.</p>
                    </div>
                    <div class="carte">
                        <h2>60 secondes</h2>
                        <p>Chaque manche démarre à 1000 points et perd 50 points toutes les 5 secondes écoulées.</p>
                    </div>
                    <div class="carte">
                        <h2>Classement</h2>
                        <p>Compare ton meilleur score et ton temps total face aux autres joueurs.</p>
                    </div>
                </section>
            <?php endif; ?>

            <section id="zone-classement" class="admin-bloc">
                <h2>Classement</h2>
                <?php if (!empty($classement)): ?>
                    <table class="table-classement">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Joueur</th>
                                <th>Meilleur score</th>
                                <th>Temps</th>
                                <?php if ($est_admin): ?>
                                    <th>Action</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($classement as $rang => $entree): ?>
                                <tr>
                                    <td><?= $rang + 1 ?></td>
                                    <td><?= htmlspecialchars($entree['pseudo']) ?></td>
                                    <td><?= (int)$entree['score'] ?> pts</td>
                                    <td><?= htmlspecialchars(formater_duree($entree['temps_total'])) ?></td>
                                    <?php if ($est_admin): ?>
                                        <td>
                                            <form method="post" action="index.php#zone-classement" style="display:inline;">
                                                <input type="hidden" name="action" value="admin_supprimer_score">
                                                <input type="hidden" name="score_id" value="<?= (int)$entree['score_id'] ?>">
                                                <button type="submit" class="btn-danger">Supprimer</button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="sous-titre">Aucun score enregistré pour le moment.</p>
                <?php endif; ?>
            </section>

            <section class="admin-bloc">
                <h2>Préférences</h2>
                <p class="sous-titre">
                    Thème : <strong><?= htmlspecialchars($libelle_theme) ?></strong> |
                    Ambiances : <strong><?= htmlspecialchars($libelle_ambiances) ?></strong>
                </p>
                <form method="post" action="index.php">
                    <input type="hidden" name="action" value="prefs">

                    <label for="pref-theme">Thème</label>
                    <select id="pref-theme" name="theme">
                        <option value="defaut" <?= $theme_actif === 'defaut' ? 'selected' : '' ?>>Standard</option>
                        <option value="nuit_violette" <?= $theme_actif === 'nuit_violette' ? 'selected' : '' ?>>Nuit Violette</option>
                        <option value="vice_sunset" <?= $theme_actif === 'vice_sunset' ? 'selected' : '' ?>>Vice Sunset</option>
                    </select>

                    <label for="pref-ambiances">Ambiances en jeu</label>
                    <select id="pref-ambiances" name="ambiances">
                        <option value="visibles" <?= $ambiances_mode === 'visibles' ? 'selected' : '' ?>>Visibles</option>
                        <option value="masquees" <?= $ambiances_mode === 'masquees' ? 'selected' : '' ?>>Masquées</option>
                    </select>

                    <div class="auth-btns">
                        <button type="submit" name="prefs_action" value="save" class="btn-login">Enregistrer</button>
                        <button type="submit" name="prefs_action" value="reset" class="btn-danger">Réinitialiser</button>
                    </div>
                </form>
            </section>

            <p class="statut-bdd">Base de données connectée : <?= htmlspecialchars(DB_NAME) ?></p>
        </main>

        <?php if ($afficher_panneau_joueur): ?>
        <aside class="panneau-joueur">
            <h2>Profil joueur</h2>
            <p class="joueur-pseudo"><?= htmlspecialchars($_SESSION['pseudo']) ?></p>

            <div class="joueur-stats">
                <div class="stat-ligne">
                    <span>Rang</span>
                    <strong><?= $stats_joueur ? '#' . (int)$stats_joueur['rang'] : 'Non classé' ?></strong>
                </div>
                <div class="stat-ligne">
                    <span>Meilleur score</span>
                    <strong><?= $stats_joueur ? (int)$stats_joueur['score'] . ' pts' : '0 pt' ?></strong>
                </div>
                <div class="stat-ligne">
                    <span>Temps record</span>
                    <strong><?= $stats_joueur ? htmlspecialchars(formater_duree($stats_joueur['temps_total'])) : '--:--' ?></strong>
                </div>
            </div>

            <a href="index.php?nouvelle_partie=1" class="btn-small joueur-btn">Nouvelle partie</a>
        </aside>
        <?php elseif ($afficher_panneau_admin): ?>
        <aside class="panneau-joueur">
            <h2>Compte Admin</h2>
            <p class="joueur-pseudo"><?= htmlspecialchars($_SESSION['pseudo']) ?></p>
            <p class="sous-titre">Mode jeu désactivé pour les administrateurs.</p>
            <a href="index.php#zone-admin" class="btn-small joueur-btn">Gérer les lieux</a>
            <a href="index.php#zone-comptes" class="btn-small joueur-btn">Gérer les comptes</a>
        </aside>
        <?php endif; ?>
    </div>

    <?php if ($scroll_vers_jeu): ?>
    <script>
    window.addEventListener('DOMContentLoaded', function () {
        const cible = document.getElementById('zone-jeu');
        if (cible) {
            cible.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
    </script>
    <?php endif; ?>

    <?php if ($en_jeu && $partie && !$partie_terminee && !$revelation && $lieu_courant): ?>
    <script>
    (function () {
        let sec = <?= (int)$secondes_restantes_initiales ?>;
        const el = document.getElementById('chrono');
        if (!el) return;
        const timer = setInterval(function () {
            sec--;
            if (sec <= 0) {
                sec = 0;
                clearInterval(timer);
            }
            el.textContent = sec + 's';
            if (sec <= 10) {
                el.classList.add('alerte');
            }
        }, 1000);
    })();
    </script>
    <?php endif; ?>
</body>
</html>