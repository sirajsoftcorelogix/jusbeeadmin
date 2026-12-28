<?php

declare(strict_types=1);

$editing = is_array($editingSet);
$formValues = array_merge($editing ? $editingSet : [], $old);
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$activityOptions = [];
foreach ($activities as $activity) {
    $activityOptions[$activity['category']][] = $activity;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $e($appName) ?> · Suggested Activities</title>
    <link rel="stylesheet" href="<?= $e($baseUrl) ?>/assets/css/dashboard.css">
</head>
<body class="dashboard-screen">
    <div class="dashboard-layout">
        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
        <?php $activeNav = 'suggested-activities'; require dirname(__DIR__) . '/partials/sidebar.php'; ?>
        <div class="dashboard-main">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle menu">☰</button>
                    <div class="topbar-title"><h1>Suggested Activities</h1><p>Curate ordered activity sets for each mood and complexity stage.</p></div>
                </div>
                <div class="topbar-right">
                    <form method="POST" action="<?= $e($baseUrl) ?>/logout">
                        <?= $csrfField ?>
                        <button type="submit" class="logout-button">Log out</button>
                    </form>
                </div>
            </header>
            <main class="dashboard-content">
                <?php if ($notice !== null): ?><p class="form-success" role="status"><?= $e($notice) ?></p><?php endif; ?>
                <?php if ($error !== null): ?><p class="form-error" role="alert"><?= $e($error) ?></p><?php endif; ?>

                <section class="panel">
                    <div class="panel-header"><h2>Filter sets</h2></div>
                    <form method="GET" action="<?= $e($baseUrl) ?>/suggested-activities" class="user-filters">
                        <label for="filter_mood">Mood</label>
                        <select id="filter_mood" name="mood">
                            <option value="">All moods</option>
                            <?php foreach ($moods as $moodId => $mood): ?>
                                <option value="<?= $e($moodId) ?>"<?= $filterMood === $moodId ? ' selected' : '' ?>><?= $e($mood['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label for="filter_stage">Stage</label>
                        <select id="filter_stage" name="stage">
                            <option value="">All stages</option>
                            <?php foreach ($stages as $stageId => $stageLabel): ?>
                                <option value="<?= $e($stageId) ?>"<?= $filterStage === $stageId ? ' selected' : '' ?>><?= $e($stageLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="secondary-button">Apply filter</button>
                    </form>
                </section>

                <div class="content-management-grid">
                    <section class="panel content-form-panel">
                        <div class="panel-header">
                            <h2><?= $editing ? 'Edit set' : 'Create set' ?></h2>
                            <?php if ($editing): ?><a class="panel-link" href="<?= $e($baseUrl) ?>/suggested-activities">Cancel</a><?php endif; ?>
                        </div>
                        <form method="POST" action="<?= $e($baseUrl) ?>/suggested-activities<?= $editing ? '/' . (int) $editingSet['id'] . '/update' : '' ?>" class="user-form content-form">
                            <?= $csrfField ?>
                            <label for="set_id">Set ID</label>
                            <input id="set_id" name="set_id" maxlength="64" value="<?= $e($formValues['set_id'] ?? '') ?>" required>

                            <label for="mood_id">Mood</label>
                            <select id="mood_id" name="mood_id" required>
                                <?php foreach ($moods as $moodId => $mood): ?>
                                    <option value="<?= $e($moodId) ?>"<?= ($formValues['mood_id'] ?? '') === $moodId ? ' selected' : '' ?>><?= $e($mood['label']) ?></option>
                                <?php endforeach; ?>
                            </select>

                            <label for="stage">Complexity stage</label>
                            <select id="stage" name="stage" required>
                                <?php foreach ($stages as $stageId => $stageLabel): ?>
                                    <option value="<?= $e($stageId) ?>"<?= ($formValues['stage'] ?? '') === $stageId ? ' selected' : '' ?>><?= $e($stageLabel) ?></option>
                                <?php endforeach; ?>
                            </select>

                            <label for="sequence">Display sequence</label>
                            <input id="sequence" name="sequence" type="number" min="0" value="<?= $e($formValues['sequence'] ?? '0') ?>" required>

                            <?php foreach ([1, 2, 3] as $column): ?>
                                <label for="activity<?= $column ?>_id">Activity <?= $column ?></label>
                                <select id="activity<?= $column ?>_id" name="activity<?= $column ?>_id" required>
                                    <option value="">Select activity</option>
                                    <?php foreach ($activityOptions as $category => $categoryActivities): ?>
                                        <optgroup label="<?= $e($category) ?>">
                                            <?php foreach ($categoryActivities as $activity): ?>
                                                <option value="<?= (int) $activity['id'] ?>"<?= (string) ($formValues['activity' . $column . '_id'] ?? '') === (string) $activity['id'] ? ' selected' : '' ?>><?= $e($activity['activity']) ?></option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                            <?php endforeach; ?>

                            <label><input type="checkbox" name="is_active" value="1"<?= ($formValues['is_active'] ?? 1) ? ' checked' : '' ?>> Active</label>
                            <button type="submit" class="primary-button"><?= $editing ? 'Save set' : 'Create set' ?></button>
                        </form>
                    </section>

                    <section class="panel content-pages-panel">
                        <div class="panel-header"><h2>Configured sets</h2><p><?= count($sets) ?> sets</p></div>
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Set</th><th>Mood / stage</th><th>Activities</th><th>Status</th><th>Actions</th></tr></thead>
                                <tbody>
                                <?php if ($sets === []): ?>
                                    <tr><td colspan="5" class="empty-state">No suggested activity sets found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($sets as $set): ?>
                                        <tr>
                                            <td><strong><?= $e($set['set_id']) ?></strong><br><small>Sequence <?= (int) $set['sequence'] ?></small></td>
                                            <td><?= $e($moods[$set['mood_id']]['label']) ?><br><small><?= $e($stages[$set['stage']]) ?></small></td>
                                            <td>
                                                <?= $e($set['activity1_activity']) ?><br>
                                                <?= $e($set['activity2_activity']) ?><br>
                                                <?= $e($set['activity3_activity']) ?>
                                            </td>
                                            <td><?= (int) $set['is_active'] === 1 ? 'Active' : 'Inactive' ?></td>
                                            <td>
                                                <a class="text-action" href="<?= $e($baseUrl) ?>/suggested-activities?edit=<?= (int) $set['id'] ?>">Edit</a>
                                                <form method="POST" action="<?= $e($baseUrl) ?>/suggested-activities/<?= (int) $set['id'] ?>/duplicate">
                                                    <?= $csrfField ?><button type="submit" class="text-action">Duplicate</button>
                                                </form>
                                                <form method="POST" action="<?= $e($baseUrl) ?>/suggested-activities/<?= (int) $set['id'] ?>/delete" onsubmit="return confirm('Delete this set?')">
                                                    <?= $csrfField ?><button type="submit" class="text-action is-danger">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </main>
        </div>
    </div>
    <script src="<?= $e($baseUrl) ?>/assets/js/dashboard.js"></script>
</body>
</html>
