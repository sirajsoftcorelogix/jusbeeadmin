<?php

declare(strict_types=1);

$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $e($appName) ?> · Moods Map</title>
    <link rel="stylesheet" href="<?= $e($baseUrl) ?>/assets/css/dashboard.css">
</head>
<body class="dashboard-screen">
    <div class="dashboard-layout">
        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
        <?php $activeNav = 'moods-map'; require dirname(__DIR__) . '/partials/sidebar.php'; ?>
        <div class="dashboard-main">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle menu">☰</button>
                    <div class="topbar-title"><h1>Moods tracker activities</h1><p>Manage activity suggestions shown for each mood in the app.</p></div>
                </div>
                <div class="topbar-right">
                    <form method="POST" action="<?= $e($baseUrl) ?>/logout">
                        <?= $csrfField ?>
                        <button type="submit" class="logout-button">Log out</button>
                    </form>
                </div>
            </header>
            <main class="dashboard-content">
                <div class="content-header">
                    <div><h2>Mood scale</h2><p>Five mood IDs are accepted by the mobile mood APIs. Scores are submitted separately on a 1–5 scale.</p></div>
                </div>
                <section class="panel">
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>Suggested score</th><th>Mood</th><th>API mood ID</th></tr></thead>
                            <tbody>
                            <?php foreach ($moods as $id => $mood): ?>
                                <tr>
                                    <td><?= (int) $mood['scale'] ?> / 5</td>
                                    <td><strong><?= $e($mood['label']) ?></strong></td>
                                    <td><code><?= $e($id) ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
                <div class="content-header" style="margin-top: 24px">
                    <div><h2>Moods tracker activities</h2><p>Select the activities to show for each mood. Save each mood separately.</p></div>
                </div>
                <?php if ($notice !== null): ?>
                    <p class="form-success" role="status"><?= $e($notice) ?></p>
                <?php endif; ?>
                <?php if ($error !== null): ?>
                    <p class="form-error" role="alert"><?= $e($error) ?></p>
                <?php endif; ?>
                <div class="content-management-grid-5">
                    <?php foreach ($moods as $moodId => $mood): ?>
                        <section class="panel">
                            <div class="panel-header text-center">
                                <h2><?= $e($mood['label']) ?></h2>
                                <!-- <code><?= $e($moodId) ?></code> -->
                            </div>
                            <form method="POST" class="mood-activities-form" action="<?= $e($baseUrl) ?>/moods-map/<?= $e($moodId) ?>/activities">
                                <?= $csrfField ?>
                                <?php foreach ($suggestions as $category => $activities): ?>
                                    <h3><?= $e($category) ?></h3>
                                    <ul class="mood-activity-list">
                                        <?php foreach ($activities as $activity): ?>
                                            <?php $isSelected = isset($selectedActivities[$moodId][$category][$activity]); ?>
                                            <li>
                                                <label>
                                                    <input
                                                        type="checkbox"
                                                        name="activities[]"
                                                        value="<?= $e($category . '|' . $activity) ?>"
                                                        <?= $isSelected ? 'checked' : '' ?>
                                                    >
                                                    <?= $e($activity) ?>
                                                </label>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endforeach; ?>
                                <button type="submit" class="primary-button">Save <?= $e($mood['label']) ?></button>
                            </form>
                        </section>
                    <?php endforeach; ?>
                </div>
            </main>
        </div>
    </div>
    <script src="<?= $e($baseUrl) ?>/assets/js/dashboard.js"></script>
</body>
</html>
