<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\ReframeThought;

class ReframeThoughtController extends Controller
{
    private const FIELDS = ['negative_thought', 'support_evidence', 'against_evidence', 'realistic_thought'];

    public function index(Request $request, ReframeThought $reframes): Response
    {
        $userId = (int) $request->attribute('api_user')['id'];
        $entries = array_map(
            fn (array $entry): array => $this->present($entry),
            $reframes->listForUser($userId)
        );

        return $this->json(['success' => true, 'reframe_thoughts' => $entries]);
    }

    public function show(string $id, Request $request, ReframeThought $reframes): Response
    {
        $entryId = $this->entryId($id);
        if ($entryId === null) {
            return $this->fail('A valid reframe thought ID is required.', 422, [
                'id' => 'Provide a positive integer.',
            ]);
        }

        $entry = $reframes->findForUser($entryId, (int) $request->attribute('api_user')['id']);
        if ($entry === null) {
            return $this->fail('Reframe thought not found.', 404);
        }

        return $this->json([
            'success' => true,
            'reframe_thought' => $this->present($entry),
        ]);
    }

    public function store(Request $request, ReframeThought $reframes): Response
    {
        $input = $this->input($request);
        $errors = $this->validateFields($input, true);
        if ($errors !== []) {
            return $this->fail('Validation failed.', 422, $errors);
        }

        $userId = (int) $request->attribute('api_user')['id'];
        $id = $reframes->createForUser($userId, $input);
        $entry = $reframes->findForUser($id, $userId);
        if ($entry === null) {
            throw new \RuntimeException('Reframe thought was created but could not be loaded.');
        }

        return $this->json([
            'success' => true,
            'message' => 'Reframe thought created.',
            'reframe_thought' => $this->present($entry),
        ], 201);
    }

    public function update(string $id, Request $request, ReframeThought $reframes): Response
    {
        $entryId = $this->entryId($id);
        if ($entryId === null) {
            return $this->fail('A valid reframe thought ID is required.', 422, [
                'id' => 'Provide a positive integer.',
            ]);
        }

        $input = $this->input($request);
        $errors = $this->validateFields($input, $request->isMethod('PUT'));
        if ($errors !== []) {
            return $this->fail('Validation failed.', 422, $errors);
        }

        $userId = (int) $request->attribute('api_user')['id'];
        if ($reframes->findForUser($entryId, $userId) === null) {
            return $this->fail('Reframe thought not found.', 404);
        }
        if (!$reframes->updateForUser($entryId, $userId, $input)) {
            return $this->fail('Reframe thought could not be updated.', 500);
        }

        $entry = $reframes->findForUser($entryId, $userId);
        if ($entry === null) {
            throw new \RuntimeException('Reframe thought was updated but could not be loaded.');
        }

        return $this->json([
            'success' => true,
            'message' => 'Reframe thought updated.',
            'reframe_thought' => $this->present($entry),
        ]);
    }

    public function destroy(string $id, Request $request, ReframeThought $reframes): Response
    {
        $entryId = $this->entryId($id);
        if ($entryId === null) {
            return $this->fail('A valid reframe thought ID is required.', 422, [
                'id' => 'Provide a positive integer.',
            ]);
        }

        $userId = (int) $request->attribute('api_user')['id'];
        if (!$reframes->deleteForUser($entryId, $userId)) {
            return $this->fail('Reframe thought not found.', 404);
        }

        return $this->json([
            'success' => true,
            'message' => 'Reframe thought deleted.',
        ]);
    }

    private function input(Request $request): array
    {
        $input = [];
        foreach (self::FIELDS as $field) {
            $value = $request->input($field);
            if ($value !== null) {
                $input[$field] = is_string($value) ? trim($value) : $value;
            }
        }

        return $input;
    }

    /** @return array<string,string> */
    private function validateFields(array $input, bool $requireAll): array
    {
        $errors = [];
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $input)) {
                if ($requireAll) {
                    $errors[$field] = 'This field is required.';
                }
                continue;
            }
            if (!is_string($input[$field]) || $input[$field] === '' || strlen($input[$field]) > 65535) {
                $errors[$field] = 'Provide non-empty text up to 65,535 bytes.';
            }
        }
        if (!$requireAll && $input === []) {
            $errors['fields'] = 'Provide at least one reframe thought field.';
        }

        return $errors;
    }

    private function entryId(string $id): ?int
    {
        $entryId = filter_var($id, FILTER_VALIDATE_INT);

        return $entryId !== false && $entryId > 0 ? $entryId : null;
    }

    private function present(array $entry): array
    {
        return [
            'id' => (int) $entry['id'],
            'app_user_id' => (int) $entry['app_user_id'],
            'negative_thought' => $entry['negative_thought'],
            'support_evidence' => $entry['support_evidence'],
            'against_evidence' => $entry['against_evidence'],
            'realistic_thought' => $entry['realistic_thought'],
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
