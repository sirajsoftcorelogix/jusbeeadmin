<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Exceptions\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\MediaCategory;

class MediaCategoryController extends Controller
{
    private const MAX_THUMBNAIL_BYTES = 104857600;

    public function index(Request $request, Csrf $csrf, MediaCategory $categories): Response
    {
        $search = trim((string) $request->query('search', ''));
        $editing = null;
        $editId = filter_var($request->query('edit'), FILTER_VALIDATE_INT);
        if ($editId !== false && $editId > 0) {
            $editing = $categories->find($editId);
            if ($editing === null) {
                throw new HttpException(404, 'Media category not found.');
            }
        }

        $notice = match ((string) $request->query('notice', '')) {
            'created' => 'Category created.',
            'saved' => 'Category updated.',
            'deleted' => 'Category deleted.',
            default => null,
        };

        return $this->renderIndex($csrf, $categories, [
            'editingCategory' => $editing,
            'notice' => $notice,
            'search' => $search,
        ]);
    }

    public function store(Request $request, Csrf $csrf, MediaCategory $categories, Session $session): Response
    {
        $input = $this->input($request);
        $error = $this->validateInput($input, $categories);
        if ($error !== null) {
            return $this->renderIndex($csrf, $categories, [
                'error' => $error,
                'old' => $input,
                'search' => $this->string($request->input('search')),
            ]);
        }

        [$thumbnail, $uploadError] = $this->handleThumbnail($request, null);
        if ($uploadError !== null) {
            return $this->renderIndex($csrf, $categories, [
                'error' => $uploadError,
                'old' => $input,
                'search' => $this->string($request->input('search')),
            ]);
        }

        $input['thumbnail'] = $thumbnail;
        $input['updated_by'] = (int) $session->get('admin_id');
        try {
            $categories->create($input);
        } catch (\Throwable $error) {
            $this->deleteThumbnail($thumbnail);
            throw $error;
        }

        return $this->redirectAfterSave('created', $this->string($request->input('search')));
    }

    public function update(
        string $id,
        Request $request,
        Csrf $csrf,
        MediaCategory $categories,
        Session $session
    ): Response {
        $categoryId = $this->categoryId($id);
        $category = $categories->find($categoryId);
        if ($category === null) {
            throw new HttpException(404, 'Media category not found.');
        }

        $input = $this->input($request);
        $error = $this->validateInput($input, $categories, $categoryId);
        if ($error !== null) {
            return $this->renderIndex($csrf, $categories, [
                'editingCategory' => $category,
                'error' => $error,
                'old' => $input,
                'search' => $this->string($request->input('search')),
            ]);
        }

        [$thumbnail, $uploadError] = $this->handleThumbnail($request, $category['thumbnail'] ?? null);
        if ($uploadError !== null) {
            return $this->renderIndex($csrf, $categories, [
                'editingCategory' => $category,
                'error' => $uploadError,
                'old' => $input,
                'search' => $this->string($request->input('search')),
            ]);
        }

        $input['thumbnail'] = $thumbnail;
        $input['updated_by'] = (int) $session->get('admin_id');
        try {
            $categories->update($categoryId, $input);
        } catch (\Throwable $error) {
            if ($thumbnail !== ($category['thumbnail'] ?? null)) {
                $this->deleteThumbnail($thumbnail);
            }
            throw $error;
        }
        if ($thumbnail !== ($category['thumbnail'] ?? null)) {
            $this->deleteThumbnail($category['thumbnail'] ?? null);
        }

        return $this->redirectAfterSave('saved', $this->string($request->input('search')));
    }

    public function destroy(string $id, Request $request, MediaCategory $categories): Response
    {
        $categoryId = $this->categoryId($id);
        $category = $categories->find($categoryId);
        if ($category === null) {
            throw new HttpException(404, 'Media category not found.');
        }
        $categories->delete($categoryId);
        $this->deleteThumbnail($category['thumbnail'] ?? null);

        return $this->redirectAfterSave('deleted', trim((string) $request->query('search', '')));
    }

    private function input(Request $request): array
    {
        $text = static fn (mixed $value): string => is_string($value) ? trim($value) : '';
        $parentId = $request->input('parent_id');
        if ($parentId === null || $parentId === '') {
            $parentId = null;
        } else {
            $validated = filter_var($parentId, FILTER_VALIDATE_INT);
            $parentId = $validated !== false && $validated > 0 ? $validated : -1;
        }
        $sortOrder = filter_var($request->input('sort_order', '0'), FILTER_VALIDATE_INT);

        return [
            'category_name' => $text($request->input('category_name')),
            'description' => $text($request->input('description')) ?: null,
            'slug' => strtolower($text($request->input('slug'))),
            'parent_id' => $parentId,
            'sort_order' => $sortOrder !== false ? $sortOrder : -1,
        ];
    }

    private function validateInput(array $input, MediaCategory $categories, ?int $excludeId = null): ?string
    {
        if ($input['category_name'] === '' || mb_strlen($input['category_name']) > 255) {
            return 'Category name is required and must be 255 characters or fewer.';
        }
        if ($input['sort_order'] < 0 || $input['sort_order'] > 4294967295) {
            return 'Sort order must be a whole number between 0 and 4,294,967,295.';
        }
        if (preg_match('/^[a-z0-9_]+(?:-[a-z0-9_]+)*$/', $input['slug']) !== 1 || strlen($input['slug']) > 160) {
            return 'Slug may contain only lowercase letters, numbers, hyphens, and underscores (max 160 characters).';
        }
        if ($categories->slugExists($input['slug'], $excludeId)) {
            return 'A category with this slug already exists.';
        }
        if (strlen((string) $input['description']) > 65535) {
            return 'Description must be 65,535 bytes or fewer.';
        }
        if ($input['parent_id'] === -1) {
            return 'Select a valid parent category.';
        }
        if ($input['parent_id'] !== null) {
            if ($excludeId !== null && $categories->parentWouldCreateCycle($excludeId, $input['parent_id'])) {
                return 'A category cannot be its own parent or a descendant of itself.';
            }
            if ($categories->find($input['parent_id']) === null) {
                return 'Select a valid parent category.';
            }
        }

        return null;
    }

    private function handleThumbnail(Request $request, ?string $existing): array
    {
        $thumbnail = $request->input('remove_thumbnail') === '1' ? null : $existing;
        $file = $request->file('thumbnail');
        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [$thumbnail, null];
        }

        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            return [$existing, 'Thumbnail exceeds the server upload limit.'];
        }
        if ($errorCode !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return [$existing, 'Thumbnail upload failed.'];
        }
        if ((int) $file['size'] > self::MAX_THUMBNAIL_BYTES) {
            return [$existing, 'Thumbnail must be 100 MB or smaller.'];
        }

        $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $valid = ($extension === 'webp' && $mime === 'image/webp')
            || (in_array($extension, ['jpg', 'jpeg'], true) && $mime === 'image/jpeg')
            || ($extension === 'png' && $mime === 'image/png');
        if (!$valid) {
            return [$existing, 'Thumbnail must be a WebP, JPEG, or PNG image.'];
        }

        $directory = dirname(__DIR__, 3) . '/public/uploads/media-categories';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            return [$existing, 'Unable to create category thumbnail upload directory.'];
        }

        $name = 'thumbnail-' . bin2hex(random_bytes(12)) . '.' . $extension;
        if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $name)) {
            return [$existing, 'Thumbnail upload failed.'];
        }

        return ['uploads/media-categories/' . $name, null];
    }

    private function deleteThumbnail(mixed $path): void
    {
        if (!is_string($path) || preg_match('#^uploads/media-categories/[A-Za-z0-9._-]+$#', $path) !== 1) {
            return;
        }

        $fullPath = dirname(__DIR__, 3) . '/public/' . $path;
        if (is_file($fullPath) && !unlink($fullPath)) {
            error_log("Unable to remove media category thumbnail: {$fullPath}");
        }
    }

    private function renderIndex(Csrf $csrf, MediaCategory $categories, array $options = []): Response
    {
        $search = trim((string) ($options['search'] ?? ''));

        return $this->view('media_categories.index', [
            'appName' => (string) config('app.name'),
            'baseUrl' => rtrim((string) config('app.url'), '/'),
            'categoriesUrl' => $this->categoriesUrl(),
            'csrfField' => $csrf->field(),
            'categories' => $categories->all(),
            'filteredCategories' => $categories->search($search),
            'search' => $search,
            'editingCategory' => $options['editingCategory'] ?? null,
            'error' => $options['error'] ?? null,
            'notice' => $options['notice'] ?? null,
            'old' => $options['old'] ?? [],
        ]);
    }

    private function categoriesUrl(): string
    {
        return rtrim((string) config('app.url'), '/') . '/media-categories';
    }

    private function redirectAfterSave(string $notice, string $search): Response
    {
        $query = ['notice' => $notice];
        if ($search !== '') {
            $query['search'] = $search;
        }

        return $this->redirect($this->categoriesUrl() . '?' . http_build_query($query));
    }

    private function string(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function categoryId(string $id): int
    {
        $categoryId = filter_var($id, FILTER_VALIDATE_INT);
        if ($categoryId === false || $categoryId < 1) {
            throw new HttpException(404, 'Media category not found.');
        }

        return $categoryId;
    }
}
