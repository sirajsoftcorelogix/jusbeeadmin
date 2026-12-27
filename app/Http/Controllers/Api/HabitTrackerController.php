<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\HabitTracker;
use App\Models\MediaCategory;

class HabitTrackerController extends Controller
{
    public function index(Request $request, HabitTracker $habits): Response
    {
        $isCompleted = null;
        $filter = $request->query('is_completed');
        if ($filter !== null) {
            $isCompleted = $this->booleanValue($filter);
            if ($isCompleted === null) {
                return $this->fail('A valid is_completed filter is required.', 422, [
                    'is_completed' => 'Allowed values: true, false, 1, 0.',
                ]);
            }
        }

        $userId = (int) $request->attribute('api_user')['id'];
        $entries = array_map(
            fn (array $entry): array => $this->present($entry),
            $habits->listForUser($userId, $isCompleted)
        );

        return $this->json(['success' => true, 'habit_trackers' => $entries]);
    }

    public function show(string $id, Request $request, HabitTracker $habits): Response
    {
        $entryId = $this->entryId($id);
        if ($entryId === null) {
            return $this->fail('A valid habit tracker ID is required.', 422, [
                'id' => 'Provide a positive integer.',
            ]);
        }

        $entry = $habits->findForUser($entryId, (int) $request->attribute('api_user')['id']);
        if ($entry === null) {
            return $this->fail('Habit tracker not found.', 404);
        }

        return $this->json([
            'success' => true,
            'habit_tracker' => $this->present($entry),
        ]);
    }

    public function store(
        Request $request,
        HabitTracker $habits,
        MediaCategory $categories
    ): Response {
        $input = $this->input($request);
        $input['is_completed'] ??= false;
        $input['do_not_repeat'] ??= false;
        $errors = $this->validateFields($input, true, $categories);
        if ($errors !== []) {
            return $this->fail('Validation failed.', 422, $errors);
        }

        $userId = (int) $request->attribute('api_user')['id'];
        $id = $habits->createForUser($userId, $input);
        $entry = $habits->findForUser($id, $userId);
        if ($entry === null) {
            throw new \RuntimeException('Habit tracker was created but could not be loaded.');
        }

        return $this->json([
            'success' => true,
            'message' => 'Habit tracker created.',
            'habit_tracker' => $this->present($entry),
        ], 201);
    }

    public function update(
        string $id,
        Request $request,
        HabitTracker $habits,
        MediaCategory $categories
    ): Response {
        $entryId = $this->entryId($id);
        if ($entryId === null) {
            return $this->fail('A valid habit tracker ID is required.', 422, [
                'id' => 'Provide a positive integer.',
            ]);
        }

        $input = $this->input($request);
        if ($request->isMethod('PUT')) {
            $input['is_completed'] ??= false;
            $input['do_not_repeat'] ??= false;
        }
        $errors = $this->validateFields($input, $request->isMethod('PUT'), $categories);
        if ($errors !== []) {
            return $this->fail('Validation failed.', 422, $errors);
        }

        $userId = (int) $request->attribute('api_user')['id'];
        if ($habits->findForUser($entryId, $userId) === null) {
            return $this->fail('Habit tracker not found.', 404);
        }
        if (!$habits->updateForUser($entryId, $userId, $input)) {
            return $this->fail('Habit tracker could not be updated.', 500);
        }

        $entry = $habits->findForUser($entryId, $userId);
        if ($entry === null) {
            throw new \RuntimeException('Habit tracker was updated but could not be loaded.');
        }

        return $this->json([
            'success' => true,
            'message' => 'Habit tracker updated.',
            'habit_tracker' => $this->present($entry),
        ]);
    }

    public function destroy(string $id, Request $request, HabitTracker $habits): Response
    {
        $entryId = $this->entryId($id);
        if ($entryId === null) {
            return $this->fail('A valid habit tracker ID is required.', 422, [
                'id' => 'Provide a positive integer.',
            ]);
        }

        $userId = (int) $request->attribute('api_user')['id'];
        if (!$habits->deleteForUser($entryId, $userId)) {
            return $this->fail('Habit tracker not found.', 404);
        }

        return $this->json([
            'success' => true,
            'message' => 'Habit tracker deleted.',
        ]);
    }

    public function saveDoNotRepeat(
        string $id,
        Request $request,
        HabitTracker $habits
    ): Response {
        $entryId = $this->entryId($id);
        if ($entryId === null) {
            return $this->fail('A valid habit tracker ID is required.', 422, [
                'id' => 'Provide a positive integer.',
            ]);
        }

        $doNotRepeat = $this->booleanValue($request->input('do_not_repeat'));
        if ($doNotRepeat === null) {
            return $this->fail('Validation failed.', 422, [
                'do_not_repeat' => 'Provide a boolean value.',
            ]);
        }

        $userId = (int) $request->attribute('api_user')['id'];
        if ($habits->findForUser($entryId, $userId) === null) {
            return $this->fail('Habit tracker not found.', 404);
        }
        if (!$habits->updateDoNotRepeatForUser($entryId, $userId, $doNotRepeat)) {
            return $this->fail('Habit tracker could not be updated.', 500);
        }

        $entry = $habits->findForUser($entryId, $userId);
        if ($entry === null) {
            throw new \RuntimeException('Habit tracker was updated but could not be loaded.');
        }

        return $this->json([
            'success' => true,
            'message' => 'Do-not-repeat flag updated.',
            'habit_tracker' => $this->present($entry),
        ]);
    }

    private function input(Request $request): array
    {
        $input = [];
        $title = $request->input('title');
        if ($title !== null) {
            $input['title'] = is_string($title) ? trim($title) : $title;
        }

        $description = $request->input('description');
        if ($description !== null) {
            $input['description'] = is_string($description) ? trim($description) : $description;
        }

        $categoryId = $request->input('category_id');
        if ($categoryId !== null) {
            $validated = filter_var($categoryId, FILTER_VALIDATE_INT);
            $input['category_id'] = $validated !== false && $validated > 0
                ? $validated
                : false;
        }

        foreach (['is_completed', 'do_not_repeat'] as $field) {
            $value = $request->input($field);
            if ($value !== null) {
                $input[$field] = $this->booleanValue($value);
            }
        }

        return $input;
    }

    /** @return array<string,string> */
    private function validateFields(
        array $input,
        bool $requireAll,
        MediaCategory $categories
    ): array {
        $errors = [];
        foreach (['title', 'description', 'category_id', 'is_completed', 'do_not_repeat'] as $field) {
            if (!array_key_exists($field, $input)) {
                if ($requireAll) {
                    $errors[$field] = 'This field is required.';
                }
                continue;
            }

            if ($field === 'category_id') {
                if ($input[$field] === false || $categories->find($input[$field]) === null) {
                    $errors[$field] = 'Provide a valid media category ID.';
                }
            } elseif (in_array($field, ['is_completed', 'do_not_repeat'], true)) {
                if ($input[$field] === null) {
                    $errors[$field] = 'Provide a boolean value.';
                }
            } elseif (
                !is_string($input[$field])
                || $input[$field] === ''
                || strlen($input[$field]) > ($field === 'title' ? 255 : 65535)
            ) {
                $errors[$field] = $field === 'title'
                    ? 'Provide non-empty title text up to 255 bytes.'
                    : 'Provide non-empty description text up to 65,535 bytes.';
            }
        }
        if (!$requireAll && $input === []) {
            $errors['fields'] = 'Provide at least one habit tracker field.';
        }

        return $errors;
    }

    private function entryId(string $id): ?int
    {
        $entryId = filter_var($id, FILTER_VALIDATE_INT);

        return $entryId !== false && $entryId > 0 ? $entryId : null;
    }

    private function booleanValue(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value === 1;
        }
        if (is_string($value)) {
            return match (strtolower(trim($value))) {
                'true', '1' => true,
                'false', '0' => false,
                default => null,
            };
        }

        return null;
    }

    private function present(array $entry): array
    {
        return [
            'id' => (int) $entry['id'],
            'app_user_id' => (int) $entry['app_user_id'],
            'title' => $entry['title'],
            'description' => $entry['description'],
            'category_id' => (int) $entry['category_id'],
            'category_name' => $entry['category_name'],
            'is_completed' => (bool) $entry['is_completed'],
            'do_not_repeat' => (bool) $entry['do_not_repeat'],
            'added_date_time' => $entry['added_date_time'],
            'updated_date_time' => $entry['updated_date_time'],
        ];
    }

    private function fail(string $message, int $status, array $errors = []): Response
    {
        $body = ['success' => false, 'message' => $message];
        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return $this->json($body, $status);
    }
}
