<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class MediaCategory extends Model
{
    protected string $table = 'media_categories';

    public function all(): array
    {
        $statement = $this->db->connection()->query(
            "SELECT category.*, parent.category_name AS parent_name, editor.name AS updated_by_name
             FROM {$this->table} category
             LEFT JOIN {$this->table} parent ON parent.category_id = category.parent_id
             LEFT JOIN ju_users editor ON editor.id = category.updated_by
             ORDER BY category.sort_order ASC, category.category_name ASC, category.category_id ASC"
        );

        return $statement->fetchAll();
    }

    public function search(string $term = ''): array
    {
        $sql = "SELECT category.*, parent.category_name AS parent_name, editor.name AS updated_by_name
                FROM {$this->table} category
                LEFT JOIN {$this->table} parent ON parent.category_id = category.parent_id
                LEFT JOIN ju_users editor ON editor.id = category.updated_by";
        $parameters = [];
        if ($term !== '') {
            $sql .= ' WHERE category.category_name LIKE :category_name
                      OR category.slug LIKE :slug
                      OR category.description LIKE :description
                      OR parent.category_name LIKE :parent_name';
            $searchTerm = '%' . $term . '%';
            $parameters = [
                'category_name' => $searchTerm,
                'slug' => $searchTerm,
                'description' => $searchTerm,
                'parent_name' => $searchTerm,
            ];
        }
        $sql .= ' ORDER BY category.sort_order ASC, category.category_name ASC, category.category_id ASC';

        $statement = $this->db->connection()->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function find(int|string $id): ?array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT * FROM {$this->table} WHERE category_id = :id LIMIT 1"
        );
        $statement->execute(['id' => $id]);
        $category = $statement->fetch();

        return $category !== false ? $category : null;
    }

    public function findBySlug(string $slug): ?array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT * FROM {$this->table} WHERE slug = :slug LIMIT 1"
        );
        $statement->execute(['slug' => $slug]);
        $category = $statement->fetch();

        return $category !== false ? $category : null;
    }

    public function topLevel(): array
    {
        $statement = $this->db->connection()->query(
            "SELECT category_id, category_name, description, slug, parent_id, thumbnail, sort_order,
                    added_date_time, updated_date_time
             FROM {$this->table}
             WHERE parent_id IS NULL
             ORDER BY sort_order ASC, category_name ASC, category_id ASC"
        );

        return $statement->fetchAll();
    }

    public function withChildrenBySlug(string $slug): ?array
    {
        $category = $this->findBySlug($slug);
        if ($category === null) {
            return null;
        }

        $statement = $this->db->connection()->prepare(
            "SELECT category_id, category_name, description, slug, parent_id, thumbnail, sort_order,
                    added_date_time, updated_date_time
             FROM {$this->table}
             WHERE parent_id = :parent_id
             ORDER BY sort_order ASC, category_name ASC, category_id ASC"
        );
        $statement->execute(['parent_id' => $category['category_id']]);
        $category['children'] = $statement->fetchAll();

        return $category;
    }

    public function slugExists(string $slug, ?int $excludeId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE slug = :slug";
        $parameters = ['slug' => $slug];
        if ($excludeId !== null) {
            $sql .= ' AND category_id != :exclude_id';
            $parameters['exclude_id'] = $excludeId;
        }

        $statement = $this->db->connection()->prepare($sql);
        $statement->execute($parameters);

        return (int) $statement->fetchColumn() > 0;
    }

    public function slugsExist(array $slugs): bool
    {
        $slugs = array_values(array_unique($slugs));
        if ($slugs === []) {
            return true;
        }

        $placeholders = [];
        $parameters = [];
        foreach ($slugs as $index => $slug) {
            $placeholder = 'slug_' . $index;
            $placeholders[] = ':' . $placeholder;
            $parameters[$placeholder] = $slug;
        }

        $statement = $this->db->connection()->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE slug IN (" . implode(', ', $placeholders) . ')'
        );
        $statement->execute($parameters);

        return (int) $statement->fetchColumn() === count($slugs);
    }

    public function hasChildren(int $categoryId): bool
    {
        $statement = $this->db->connection()->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE parent_id = :category_id"
        );
        $statement->execute(['category_id' => $categoryId]);

        return (int) $statement->fetchColumn() > 0;
    }

    public function parentWouldCreateCycle(int $categoryId, ?int $parentId): bool
    {
        while ($parentId !== null) {
            if ($parentId === $categoryId) {
                return true;
            }
            $parent = $this->find($parentId);
            if ($parent === null) {
                return false;
            }
            $parentId = $parent['parent_id'] !== null ? (int) $parent['parent_id'] : null;
        }

        return false;
    }

    public function create(array $fields): void
    {
        $statement = $this->db->connection()->prepare(
            "INSERT INTO {$this->table} (category_name, description, slug, parent_id, sort_order, thumbnail, updated_by)
             VALUES (:category_name, :description, :slug, :parent_id, :sort_order, :thumbnail, :updated_by)"
        );
        $statement->execute($fields);
    }

    public function update(int $id, array $fields): void
    {
        $statement = $this->db->connection()->prepare(
            "UPDATE {$this->table}
             SET category_name = :category_name, description = :description,
                 slug = :slug, parent_id = :parent_id, sort_order = :sort_order,
                 thumbnail = :thumbnail, updated_by = :updated_by
             WHERE category_id = :category_id"
        );
        $statement->execute($fields + ['category_id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->connection()->prepare(
            "DELETE FROM {$this->table} WHERE category_id = :category_id"
        )->execute(['category_id' => $id]);
    }
}
