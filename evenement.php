<?php
session_start();
require_once '../config/database.php';

// Vérification de l'ID de l'événement
$evenement_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($evenement_id <= 0) {
    header('Location: evenements.php');
    exit;
}

try {
    // Récupération de l'événement avec comptage des inscrits
    $sql = "SELECT e.*, 
                COALESCE((SELECT COUNT(*) FROM inscription i WHERE i.evenement_id = e.id), 0) AS inscrits,
                (e.capacite - COALESCE((SELECT COUNT(*) FROM inscription i WHERE i.evenement_id = e.id), 0)) AS places_restantes,
                CASE 
                    WHEN e.date < CURDATE() THEN 'past'
                    WHEN (SELECT COUNT(*) FROM inscription i WHERE i.evenement_id = e.id) >= e.capacite THEN 'full'
                    WHEN e.date = CURDATE() THEN 'today'
                    WHEN e.date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 'soon'
                    ELSE 'available'
                END AS statut
            FROM evenement e
            WHERE e.id = :id";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id', $evenement_id, PDO::PARAM_INT);
    $stmt->execute();
    $evt = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$evt) {
        header('Location: evenements.php');
        exit;
    }

    // Récupération des jeux associés à l'événement
    $jeux_sql = "SELECT j.* 
                 FROM jeu j
                 INNER JOIN evenement_jeu ej ON j.id = ej.jeu_id
                 WHERE ej.evenement_id = :evenement_id
                 ORDER BY j.nom";

    $jeux_stmt = $pdo->prepare($jeux_sql);
    $jeux_stmt->bindParam(':evenement_id', $evenement_id, PDO::PARAM_INT);
    $jeux_stmt->execute();
    $jeux_associes = $jeux_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Récupération des participants inscrits (optionnel, pour affichage)
    $participants_sql = "SELECT nom, prenom, email FROM inscription WHERE evenement_id = :evenement_id ORDER BY nom";
    $participants_stmt = $pdo->prepare($participants_sql);
    $participants_stmt->bindParam(':evenement_id', $evenement_id, PDO::PARAM_INT);
    $participants_stmt->execute();
    $participants = $participants_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Événements similaires (même période)
    $similaires_sql = "SELECT e.*, 
                          COALESCE((SELECT COUNT(*) FROM inscription i WHERE i.evenement_id = e.id), 0) AS inscrits
                       FROM evenement e
                       WHERE e.id != :id 
                       AND e.date >= CURDATE()
                       AND ABS(DATEDIFF(e.date, :event_date)) <= 7
                       ORDER BY e.date ASC
                       LIMIT 3";

    $similaires_stmt = $pdo->prepare($similaires_sql);
    $similaires_stmt->bindParam(':id', $evenement_id, PDO::PARAM_INT);
    $similaires_stmt->bindParam(':event_date', $evt['date']);
    $similaires_stmt->execute();
    $evenements_similaires = $similaires_stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Erreur base de données: " . $e->getMessage());
    header('Location: evenements.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($evt['titre']) ?> - GameZone</title>
    <meta name="description" content="Participez à l'événement <?= htmlspecialchars($evt['titre']) ?> chez GameZone. Une session de jeu conviviale et amusante.">

    <link rel="stylesheet" href="../assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Playfair+Display:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }

        .breadcrumb {
            background: rgba(255,255,255,0.9);
            backdrop-filter: blur(10px);
            padding: 15px 0;
            border-bottom: 1px solid rgba(102, 126, 234, 0.2);
        }

        .breadcrumb-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        .breadcrumb-list {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.9rem;
            color: #718096;
            flex-wrap: wrap;
        }

        .breadcrumb-list a {
            color: #667eea;
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .breadcrumb-list a:hover {
            color: #5a6fd8;
        }

        .breadcrumb-separator {
            color: #a0aec0;
        }

        .main-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 40px 20px;
        }

        .event-hero {
            background: rgba(255,255,255,0.95);
            backdrop-filter: blur(20px);
            border-radius: 30px;
            padding: 0;
            box-shadow: 0 25px 70px rgba(0,0,0,0.15);
            margin-bottom: 40px;
            overflow: hidden;
            border: 1px solid rgba(255,255,255,0.3);
        }

        .hero-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            position: relative;
            overflow: hidden;
        }

        .hero-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="20" cy="20" r="1" fill="white" opacity="0.2"/><circle cx="80" cy="40" r="1" fill="white" opacity="0.2"/><circle cx="40" cy="80" r="1" fill="white" opacity="0.2"/></svg>') repeat;
        }

        .hero-content {
            position: relative;
            z-index: 2;
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 30px;
            align-items: start;
        }

        .event-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 15px;
            font-family: 'Playfair Display', serif;
            line-height: 1.2;
        }

        .event-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            line-height: 1.6;
        }

        .event-status-badge {
            padding: 12px 20px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            text-align: center;
            min-width: 120px;
        }

        .status-today {
            background: linear-gradient(135deg, #ed8936, #ff6b35);
            color: white;
            animation: pulse 2s infinite;
        }

        .status-soon {
            background: linear-gradient(135deg, #4299e1, #3182ce);
            color: white;
        }

        .status-available {
            background: linear-gradient(135deg, #48bb78, #38f9d7);
            color: white;
        }

        .status-full {
            background: linear-gradient(135deg, #f56565, #e53e3e);
            color: white;
        }

        .status-past {
            background: rgba(255,255,255,0.2);
            color: rgba(255,255,255,0.8);
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        .event-info {
            padding: 40px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 30px;
            margin-bottom: 40px;
        }

        .info-card {
            background: linear-gradient(135deg, #f8fafc, #edf2f7);
            border-radius: 20px;
            padding: 25px;
            text-align: center;
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
        }

        .info-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
        }

        .info-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 1.5rem;
            color: white;
        }

        .info-label {
            font-size: 0.85rem;
            color: #a0aec0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }

        .info-value {
            font-size: 1.3rem;
            font-weight: 600;
            color: #2d3748;
        }

        .participants-section {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            border-left: 5px solid #667eea;
        }

        .section-title {
            font-size: 1.4rem;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .progress-bar {
            background: #e2e8f0;
            border-radius: 10px;
            height: 12px;
            margin-bottom: 15px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(135deg, #48bb78, #38f9d7);
            border-radius: 10px;
            transition: width 1s ease;
        }

        .progress-text {
            text-align: center;
            font-size: 0.9rem;
            color: #718096;
            margin-bottom: 20px;
        }

        .games-section {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            border-left: 5px solid #f093fb;
        }

        .games-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 20px;
        }

        .game-item {
            background: linear-gradient(135deg, #f8fafc, #edf2f7);
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            border: 2px solid #e2e8f0;
            transition: all 0.3s ease;
        }

        .game-item:hover {
            border-color: #667eea;
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.15);
        }

        .game-icon {
            font-size: 2rem;
            margin-bottom: 10px;
            color: #667eea;
        }

        .game-name {
            font-weight: 600;
            color: #2d3748;
            font-size: 1rem;
        }

        .action-section {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 25px;
            padding: 40px;
            text-align: center;
            margin-bottom: 40px;
            position: relative;
            overflow: hidden;
        }

        .action-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="20" cy="20" r="1" fill="white" opacity="0.1"/><circle cx="80" cy="40" r="1" fill="white" opacity="0.1"/><circle cx="40" cy="80" r="1" fill="white" opacity="0.1"/></svg>') repeat;
        }

        .action-content {
            position: relative;
            z-index: 2;
        }

        .action-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .action-description {
            font-size: 1rem;
            opacity: 0.9;
            margin-bottom: 25px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 15px 30px;
            border-radius: 25px;
            text-decoration: none;
            font-weight: 600;
            font-size: 1rem;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            margin: 0 10px 10px 0;
        }

        .btn-primary {
            background: white;
            color: #667eea;
        }

        .btn-outline {
            background: transparent;
            color: white;
            border: 2px solid white;
        }

        .btn-success {
            background: linear-gradient(135deg, #48bb78, #38f9d7);
            color: white;
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        }

        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .similar-events {
            margin-top: 50px;
        }

        .similar-title {
            font-size: 2rem;
            font-weight: 600;
            color: white;
            text-align: center;
            margin-bottom: 30px;
            font-family: 'Playfair Display', serif;
        }

        .similar-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
        }

        .similar-card {
            background: rgba(255,255,255,0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 25px;
            transition: all 0.3s ease;
            border: 1px solid rgba(255,255,255,0.3);
        }

        .similar-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
        }

        .similar-date {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 10px 15px;
            border-radius: 15px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 15px;
        }

        .similar-event-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 10px;
        }

        .similar-meta {
            color: #718096;
            font-size: 0.9rem;
            margin-bottom: 15px;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .hero-content {
                grid-template-columns: 1fr;
                gap: 20px;
                text-align: center;
            }

            .info-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .event-title {
                font-size: 2rem;
            }

            .hero-header,
            .event-info,
            .action-section {
                padding: 25px;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .games-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .similar-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .event-title {
                font-size: 1.6rem;
            }

            .games-grid {
                grid-template-columns: 1fr;
            }

            .btn {
                width: 100%;
                justify-content: center;
                margin: 5px 0;
            }
        }

        /* Animations */
        .fade-in {
            opacity: 0;
            transform: translateY(30px);
            animation: fadeInUp 0.6s ease-out forwards;
        }

        @keyframes fadeInUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
<?php include '../includes/menu.php'; ?>

<!-- Breadcrumb -->
<nav class="breadcrumb">
    <div class="breadcrumb-container">
        <div class="breadcrumb-list">
            <a href="index.php">🏠 Accueil</a>
            <span class="breadcrumb-separator">›</span>
            <a href="evenements.php">📅 Événements</a>
            <span class="breadcrumb-separator">›</span>
            <span><?= htmlspecialchars($evt['titre']) ?></span>
        </div>
    </div>
</nav>

<div class="main-container">
    <!-- Hero de l'événement -->
    <section class="event-hero fade-in">
        <div class="hero-header">
            <div class="hero-content">
                <div>
                    <h1 class="event-title"><?= htmlspecialchars($evt['titre']) ?></h1>
                    <?php if (!empty($evt['description'])): ?>
                        <p class="event-subtitle"><?= htmlspecialchars($evt['description']) ?></p>
                    <?php endif; ?>
                </div>
                <div class="event-status-badge status-<?= $evt['statut'] ?>">
                    <?php
                    $status_text = [
                        'today' => '⚡ Aujourd\'hui',
                        'soon' => '🚀 Bientôt',
                        'available' => '✅ Disponible',
                        'full' => '🔴 Complet',
                        'past' => '📁 Terminé'
                    ][$evt['statut']] ?? 'Disponible';
                    echo $status_text;
                    ?>
                </div>
            </div>
        </div>

        <div class="event-info">
            <!-- Informations principales -->
            <div class="info-grid">
                <div class="info-card">
                    <div class="info-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="info-label">Date de l'événement</div>
                    <div class="info-value">
                        <?php
                        $date = new DateTime($evt['date']);
                        echo strftime('%A %d %B %Y', $date->getTimestamp());
                        ?>
                    </div>
                </div>

                <?php if (!empty($evt['heure'])): ?>
                    <div class="info-card">
                        <div class="info-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="info-label">Heure de début</div>
                        <div class="info-value"><?= date('H:i', strtotime($evt['heure'])) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($evt['duree'])): ?>
                    <div class="info-card">
                        <div class="info-icon">
                            <i class="fas fa-hourglass-half"></i>
                        </div>
                        <div class="info-label">Durée</div>
                        <div class="info-value"><?= htmlspecialchars($evt['duree']) ?> heures</div>
                    </div>
                <?php endif; ?>

                <div class="info-card">
                    <div class="info-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="info-label">Participants</div>
                    <div class="info-value"><?= $evt['inscrits'] ?> / <?= $evt['capacite'] ?></div>
                </div>
            </div>
        </div>
    </section>

    <!-- Section participants -->
    <section class="participants-section fade-in">
        <h2 class="section-title">
            <i class="fas fa-users"></i>
            Participants inscrits
        </h2>

        <?php
        $pourcentage = $evt['capacite'] > 0 ? ($evt['inscrits'] / $evt['capacite']) * 100 : 0;
        ?>
        <div class="progress-bar">
            <div class="progress-fill" style="width: <?= min(100, $pourcentage) ?>%"></div>
        </div>

        <div class="progress-text">
            <strong><?= $evt['inscrits'] ?></strong> participant<?= $evt['inscrits'] > 1 ? 's' : '' ?> inscrit<?= $evt['inscrits'] > 1 ? 's' : '' ?>
            sur <strong><?= $evt['capacite'] ?></strong> places disponibles

            <?php if ($evt['places_restantes'] > 0): ?>
                <br><span style="color: #48bb78; font-weight: 600;">
                        🎯 <?= $evt['places_restantes'] ?> place<?= $evt['places_restantes'] > 1 ? 's' : '' ?> restante<?= $evt['places_restantes'] > 1 ? 's' : '' ?>
                    </span>
            <?php else: ?>
                <br><span style="color: #f56565; font-weight: 600;">
                        🔴 Événement complet
                    </span>
            <?php endif; ?>
        </div>
    </section>

    <!-- Section jeux -->
    <?php if (!empty($jeux_associes)): ?>
        <section class="games-section fade-in">
            <h2 class="section-title">
                <i class="fas fa-dice-d20"></i>
                Jeux proposés lors de cet événement
            </h2>

            <div class="games-grid">
                <?php foreach ($jeux_associes as $jeu): ?>
                    <div class="game-item">
                        <div class="game-icon">🎲</div>
                        <div class="game-name"><?= htmlspecialchars($jeu['nom']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- Section d'action -->
    <section class="action-section fade-in">
        <div class="action-content">
            <?php if ($evt['statut'] === 'past'): ?>
                <h2 class="action-title">📁 Événement terminé</h2>
                <p class="action-description">
                    Cet événement a déjà eu lieu. Consultez nos autres événements à venir !
                </p>
                <a href="evenements.php" class="btn btn-primary">
                    <i class="fas fa-calendar-alt"></i>
                    Voir les prochains événements
                </a>
            <?php elseif ($evt['places_restantes'] <= 0): ?>
                <h2 class="action-title">🔴 Événement complet</h2>
                <p class="action-description">
                    Toutes les places pour cet événement sont prises. Restez connecté pour nos prochains événements !
                </p>
                <a href="evenements.php" class="btn btn-primary">
                    <i class="fas fa-search"></i>
                    Autres événements
                </a>
            <?php else: ?>
                <h2 class="action-title">🎯 Rejoignez-nous !</h2>
                <p class="action-description">
                    Ne ratez pas cette occasion de passer un moment convivial autour de jeux de société.
                    Inscrivez-vous dès maintenant !
                </p>
                <a href="inscription.php?evenement_id=<?= $evenement_id ?>" class="btn btn-success">
                    <i class="fas fa-user-plus"></i>
                    S'inscrire à cet événement
                </a>
            <?php endif; ?>

            <a href="evenements.php" class="btn btn-outline">
                <i class="fas fa-arrow-left"></i>
                Retour aux événements
            </a>

            <button onclick="shareEvent()" class="btn btn-primary">
                <i class="fas fa-share-alt"></i>
                Partager
            </button>
        </div>
    </section>

    <!-- Événements similaires -->
    <?php if (!empty($evenements_similaires)): ?>
        <section class="similar-events fade-in">
            <h2 class="similar-title">🎪 Autres événements cette semaine</h2>
            <div class="similar-grid">
                <?php foreach ($evenements_similaires as $similaire): ?>
                    <article class="similar-card">
                        <div class="similar-date">
                            <?php
                            $sim_date = new DateTime($similaire['date']);
                            echo $sim_date->format('d/m/Y');
                            ?>
                        </div>
                        <h3 class="similar-event-title"><?= htmlspecialchars($similaire['titre']) ?></h3>
                        <div class="similar-meta">
                            <?= $similaire['inscrits'] ?> / <?= $similaire['capacite'] ?> participants
                            <?php if (!empty($similaire['duree'])): ?>
                                • <?= htmlspecialchars($similaire['duree']) ?>h
                            <?php endif; ?>
                        </div>
                        <a href="evenement.php?id=<?= $similaire['id'] ?>" class="btn btn-outline" style="color: #667eea; border-color: #667eea;">
                            <i class="fas fa-eye"></i>
                            Voir cet événement
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<?php include '../includes/footer.php'; ?>

<script>
    // Animation au chargement
    document.addEventListener('DOMContentLoaded', function() {
        // Animation des éléments fade-in
        const elements = document.querySelectorAll('.fade-in');
        elements.forEach((el, index) => {
            el.style.animationDelay = `${index * 0.2}s`;
        });

        // Animation de la barre de progression
        const progressBar = document.querySelector('.progress-fill');
        if (progressBar) {
            const width = progressBar.style.width;
            progressBar.style.width = '0%';
            setTimeout(() => {
                progressBar.style.width = width;
            }, 800);
        }

        // Effet de survol sur les cartes de jeux
        const gameItems = document.querySelectorAll('.game-item');
        gameItems.forEach(item => {
            item.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-5px) scale(1.05)';
                this.querySelector('.game-icon').style.transform = 'rotate(15deg)';
            });

            item.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0) scale(1)';
                this.querySelector('.game-icon').style.transform = 'rotate(0deg)';
            });
        });

        // Animation des info-cards
        const infoCards = document.querySelectorAll('.info-card');
        infoCards.forEach((card, index) => {
            setTimeout(() => {
                card.style.opacity = '1';
                card.style.transform = 'translateY(0)';
            }, index * 100);
        });
    });

    // Fonction de partage
    function shareEvent() {
        const eventTitle = '<?= addslashes($evt['titre']) ?>';
        const eventDate = '<?= $evt['date'] ?>';

        if (navigator.share) {
            navigator.share({
                title: eventTitle + ' - GameZone',
                text: `Rejoignez-moi à l'événement "${eventTitle}" le ${eventDate} chez GameZone !`,
                url: window.location.href
            });
        } else {
            // Fallback: copier l'URL
            navigator.clipboard.writeText(window.location.href).then(() => {
                showNotification('📋 Lien copié dans le presse-papiers !', 'success');
            }).catch(() => {
                showNotification('❌ Impossible de copier le lien', 'error');
            });
        }
    }

    // Fonction pour afficher des notifications
    function showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: ${type === 'success' ? 'linear-gradient(135deg, #48bb78, #38f9d7)' :
            type === 'error' ? 'linear-gradient(135deg, #f56565, #e53e3e)' :
                'linear-gradient(135deg, #667eea, #764ba2)'};
                color: white;
                padding: 15px 25px;
                border-radius: 15px;
                font-weight: 600;
                z-index: 10000;
                box-shadow: 0 10px 30px rgba(0,0,0,0.3);
                transform: translateX(100%);
                transition: transform 0.3s ease;
                max-width: 300px;
            `;
        notification.textContent = message;

        document.body.appendChild(notification);

        // Animation d'entrée
        setTimeout(() => {
            notification.style.transform = 'translateX(0)';
        }, 100);

        // Suppression automatique
        setTimeout(() => {
            notification.style.transform = 'translateX(100%)';
            setTimeout(() => {
                notification.remove();
            }, 300);
        }, 3000);
    }

    // Compte à rebours pour les événements d'aujourd'hui
    function initCountdown() {
        const eventDate = '<?= $evt['date'] ?>';
        const eventTime = '<?= $evt['heure'] ?? '00:00:00' ?>';
        const eventDateTime = new Date(eventDate + ' ' + eventTime);
        const now = new Date();

        if (eventDateTime > now && eventDateTime.toDateString() === now.toDateString()) {
            const timeLeft = eventDateTime - now;
            const hours = Math.floor(timeLeft / (1000 * 60 * 60));
            const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));

            if (hours >= 0 && minutes >= 0) {
                showNotification(`⏰ L'événement commence dans ${hours}h ${minutes}min !`, 'info');
            }
        }
    }

    // Lancer le compte à rebours si événement aujourd'hui
    <?php if ($evt['statut'] === 'today'): ?>
    setTimeout(initCountdown, 1000);
    <?php endif; ?>

    // Gestion du scroll fluide
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });

    // Animation des boutons au survol
    document.querySelectorAll('.btn').forEach(btn => {
        btn.addEventListener('mouseenter', function() {
            if (!this.disabled) {
                this.style.transform = 'translateY(-3px) scale(1.05)';
            }
        });

        btn.addEventListener('mouseleave', function() {
            if (!this.disabled) {
                this.style.transform = 'translateY(0) scale(1)';
            }
        });
    });

    // Effet parallaxe subtil sur le hero
    window.addEventListener('scroll', () => {
        const scrolled = window.pageYOffset;
        const heroHeader = document.querySelector('.hero-header');
        if (heroHeader) {
            heroHeader.style.transform = `translateY(${scrolled * 0.3}px)`;
        }
    });

    // Animation des cartes similaires
    const observerOptions = {
        threshold: 0.1,
        rootMargin: '0px 0px -50px 0px'
    };

    const cardObserver = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.style.opacity = '1';
                entry.target.style.transform = 'translateY(0)';
            }
        });
    }, observerOptions);

    document.querySelectorAll('.similar-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(30px)';
        card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
        cardObserver.observe(card);
    });

    // Initialisation des info-cards avec opacité 0
    document.querySelectorAll('.info-card').forEach(card => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
    });
</script>
</body>
</html>