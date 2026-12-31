<?php

declare(strict_types=1);

$editing = is_array($editingCategory);
$formValues = array_merge($editing ? $editingCategory : [], $old);
$filteredCategories = is_array($filteredCategories ?? null) ? $filteredCategories : $categories;
$search = (string) ($search ?? '');
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$parentId = (string) ($formValues['parent_id'] ?? '');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $e($appName) ?> · Media Categories</title>
    <link rel="stylesheet" href="<?= $e($baseUrl) ?>/assets/css/dashboard.css">
</head>
<body class="dashboard-screen">
    <div class="dashboard-layout">
        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
        <?php $activeNav = 'media-categories'; require dirname(__DIR__) . '/partials/sidebar.php'; ?>
        <div class="dashboard-main">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle menu">☰</button>
                    <div class="topbar-title"><h1>Media Categories</h1><p>Organize library media into parent and child categories.</p></div>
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
                    <div><h2>Categories</h2><p><?= count($filteredCategories) ?><?= $search !== '' ? ' of ' . count($categories) : '' ?> categories</p></div>
                </div>
                <?php if ($error !== null): ?><p class="form-error" role="alert"><?= $e($error) ?></p><?php endif; ?>
                <?php if ($notice !== null): ?><p class="form-success" role="status"><?= $e($notice) ?></p><?php endif; ?>
                <div class="content-management-grid">
                    <section class="panel content-form-panel">
                        <div class="panel-header">
                            <h2><?= $editing ? 'Edit category' : 'New category' ?></h2>
                            <?php if ($editing): ?><a class="panel-link" href="<?= $e($categoriesUrl) ?><?= $search !== '' ? '?' . http_build_query(['search' => $search]) : '' ?>">Cancel</a><?php endif; ?>
                        </div>
                        <form method="POST" action="<?= $e($categoriesUrl) ?><?= $editing ? '/' . (int) $editingCategory['category_id'] . '/update' : '' ?>" class="user-form content-form" enctype="multipart/form-data">
                            <?= $csrfField ?>
                            <?php if ($search !== ''): ?><input type="hidden" name="search" value="<?= $e($search) ?>"><?php endif; ?>
                            <label for="category_name">Category name</label>
                            <input id="category_name" name="category_name" type="text" maxlength="255" value="<?= $e($formValues['category_name'] ?? '') ?>" required>

                            <label for="slug">Slug</label>
                            <input id="slug" name="slug" type="text" maxlength="160" pattern="[a-z0-9_]+(-[a-z0-9_]+)*" value="<?= $e($formValues['slug'] ?? '') ?>" required>

                            <label for="parent_id">Parent category</label>
                            <select id="parent_id" name="parent_id">
                                <option value="">None (top-level)</option>
                                <?php foreach ($categories as $category): ?>
                                    <?php if (!$editing || (int) $category['category_id'] !== (int) $editingCategory['category_id']): ?>
                                        <option value="<?= (int) $category['category_id'] ?>"<?= $parentId === (string) $category['category_id'] ? ' selected' : '' ?>><?= $e($category['category_name']) ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>

                            <label for="description">Description</label>
                            <textarea id="description" name="description" rows="5"><?= $e($formValues['description'] ?? '') ?></textarea>

                            <label for="sort_order">Sort order</label>
                            <input id="sort_order" name="sort_order" type="number" min="0" max="4294967295" step="1" value="<?= $e($formValues['sort_order'] ?? '0') ?>" required>

                            <label for="thumbnail">Thumbnail</label>
                            <input id="thumbnail" name="thumbnail" type="file" accept=".webp,.jpg,.jpeg,.png,image/webp,image/jpeg,image/png">
                            <p class="field-hint">WebP, JPEG, or PNG; max 100 MB.</p>
                            <?php if ($editing && !empty($editingCategory['thumbnail'])): ?>
                                <p class="field-hint">
                                    Current: <a href="<?= $e($baseUrl . '/' . $editingCategory['thumbnail']) ?>" target="_blank" rel="noopener noreferrer"><?= $e(basename((string) $editingCategory['thumbnail'])) ?></a>
                                    <label><input type="checkbox" name="remove_thumbnail" value="1"> Remove</label>
                                </p>
                            <?php endif; ?>
                            <button type="submit" class="primary-button"><?= $editing ? 'Save changes' : 'Create category' ?></button>
                        </form>
                    </section>
                    <section class="panel content-pages-panel">
                        <div class="panel-header content-pages-header">
                            <div><h2>All categories</h2><p>Categories assigned to media are also removed from their mappings when deleted.</p></div>
                            <form method="GET" action="<?= $e($categoriesUrl) ?>" class="user-filters">
                                <?php if ($editing): ?><input type="hidden" name="edit" value="<?= (int) $editingCategory['category_id'] ?>"><?php endif; ?>
                                <label class="visually-hidden" for="categorySearch">Search categories</label>
                                <input id="categorySearch" type="search" name="search" value="<?= $e($search) ?>" placeholder="Name, slug, description">
                                <button type="submit" class="secondary-button">Search</button>
                                <?php if ($search !== ''): ?><a class="text-action" href="<?= $e($categoriesUrl) ?><?= $editing ? '?edit=' . (int) $editingCategory['category_id'] : '' ?>">Clear</a><?php endif; ?>
                            </form>
                        </div>
                        <div class="table-wrap">
                            <table class="data-table content-table">
                                <thead><tr><th>Category</th><th>Thumbnail</th><th>Parent</th><th>Slug</th><th>Sort order</th><th>Updated by</th><th>Updated</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
                                <tbody>
                                <?php if ($filteredCategories === []): ?>
                                    <tr><td colspan="8" class="empty-state"><?= $search !== '' ? 'No categories match your search.' : 'No categories found.' ?></td></tr>
                                <?php else: ?>
                                    <?php foreach ($filteredCategories as $category): ?>
                                        <tr>
                                            <td><strong class="content-page-title"><?= $e($category['category_name']) ?></strong></td>
                                            <td><?php if (!empty($category['thumbnail'])): ?><a href="<?= $e($baseUrl . '/' . $category['thumbnail']) ?>" target="_blank" rel="noopener noreferrer">View thumbnail</a><?php else: ?>—<?php endif; ?></td>
                                            <td><?= $e($category['parent_name'] ?? '—') ?></td>
                                            <td><?= $e($category['slug']) ?></td>
                                            <td><?= (int) $category['sort_order'] ?></td>
                                            <td><?= $e($category['updated_by_name'] ?? '') ?></td>
                                            <td class="content-date"><?= $e(date('M j, Y', strtotime((string) $category['updated_date_time']))) ?></td>
                                            <td class="user-actions content-actions">
                                                <a class="text-action" href="<?= $e($categoriesUrl) ?>?<?= http_build_query(array_filter(['edit' => (int) $category['category_id'], 'search' => $search])) ?>">Edit</a>
                                                <form method="POST" action="<?= $e($categoriesUrl) ?>/<?= (int) $category['category_id'] ?>/delete<?= $search !== '' ? '?' . http_build_query(['search' => $search]) : '' ?>" data-confirm="Delete this category and its media mappings?">
                                                    <?= $csrfField ?>
                                                    <button type="submit" class="text-action is-danger">Delete</button>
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
