<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Exceptions\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\ActivitieSuggession;
use App\Models\MoodLog;
use App\Models\SuggestedActivitySet;

class SuggestedActivityController extends Controller
{
    public function index(
        Request $request,
        Csrf $csrf,
        SuggestedActivitySet $sets,
        ActivitieSuggession $activities
    ): Response {
        $moodId = $request->query('mood');
        $stage = $request->query('stage');
        $moodId = is_string($moodId) && isset(MoodLog::MOODS[$moodId]) ? $moodId : null;
        $stage = is_string($stage) && isset(MoodLog::STAGES[$stage]) ? $stage : null;

        $editing = null;
        $editId = filter_var($request->query('edit'), FILTER_VALIDATE_INT);
        if ($editId !== false && $editId > 0) {
            $editing = $sets->find($editId);
            if ($editing === null) {
                throw new HttpException(404, 'Suggested activity set not found.');
            }
        }

        return $this->view('suggested_activities.index', [
            'appName' => (string) config('app.name'),
            'baseUrl' => rtrim((string) config('app.url'), '/'),
            'csrfField' => $csrf->field(),
            'moods' => MoodLog::MOODS,
            'stages' => MoodLog::STAGES,
            'activities' => $activities->all(),
            'sets' => $sets->listForAdmin($moodId, $stage),
            'filterMood' => $moodId,
            'filterStage' => $stage,
            'editingSet' => $editing,
            'notice' => match ((string) $request->query('notice', '')) {
                'created' => 'Suggested activity set created.',
                'saved' => 'Suggested activity set updated.',
                'duplicated' => 'Suggested activity set duplicated.',
                'deleted' => 'Suggested activity set deleted.',
                'reordered' => 'Suggested activity sets reordered.',
                default => null,
            },
            'error' => null,
            'old' => [],
        ]);
    }

    public function store(
        Request $request,
        Csrf $csrf,
        SuggestedActivitySet $sets,
        ActivitieSuggession $activities
    ): Response {
        $input = $this->input($request);
        $error = $this->validateInput($input, $sets, $activities);
        if ($error !== null) {
            return $this->renderError($request, $csrf, $sets, $activities, $error, $input);
        }

        $sets->create($input);

        return $this->redirect($this->url() . '?notice=created');
    }

    public function update(
        string $id,
        Request $request,
        Csrf $csrf,
        SuggestedActivitySet $sets,
        ActivitieSuggession $activities
    ): Response {
        $setId = $this->setId($id);
        if ($sets->find($setId) === null) {
            throw new HttpException(404, 'Suggested activity set not found.');
        }

        $input = $this->input($request);
        $error = $this->validateInput($input, $sets, $activities, $setId);
        if ($error !== null) {
            return $this->renderError($request, $csrf, $sets, $activities, $error, $input);
        }

        $sets->update($setId, $input);

        return $this->redirect($this->url() . '?notice=saved');
    }

    public function duplicate(string $id, SuggestedActivitySet $sets): Response
    {
        $sets->duplicate($this->setId($id));

        return $this->redirect($this->url() . '?notice=duplicated');
    }

    public function reorder(Request $request, SuggestedActivitySet $sets): Response
    {
        $orderedIds = $request->input('ordered_ids', []);
        if (!is_array($orderedIds) || !array_is_list($orderedIds)) {
            throw new HttpException(422, 'A valid ordered ID list is required.');
        }

        $ids = [];
        foreach ($orderedIds as $id) {
            $validated = filter_var($id, FILTER_VALIDATE_INT);
            if ($validated === false || $validated < 1) {
                throw new HttpException(422, 'A valid ordered ID list is required.');
            }
            $ids[] = $validated;
        }
        $sets->reorder($ids);

        return $this->redirect($this->url() . '?notice=reordered');
    }

    public function destroy(string $id, SuggestedActivitySet $sets): Response
    {
        $setId = $this->setId($id);
        if ($sets->find($setId) === null) {
            throw new HttpException(404, 'Suggested activity set not found.');
        }
        $sets->delete($setId);

        return $this->redirect($this->url() . '?notice=deleted');
    }

    private function input(Request $request): array
    {
        $text = static fn (mixed $value): string => is_string($value) ? trim($value) : '';
        $int = static fn (mixed $value): int|false => filter_var($value, FILTER_VALIDATE_INT);

        return [
            'set_id' => $text($request->input('set_id')),
            'mood_id' => $text($request->input('mood_id')),
            'stage' => $text($request->input('stage')),
            'sequence' => $int($request->input('sequence')),
            'activity1_id' => $int($request->input('activity1_id')),
            'activity2_id' => $int($request->input('activity2_id')),
            'activity3_id' => $int($request->input('activity3_id')),
            'is_active' => $request->input('is_active') === '1' ? 1 : 0,
        ];
    }

    private function validateInput(
        array $input,
        SuggestedActivitySet $sets,
        ActivitieSuggession $activities,
        ?int $excludeId = null
    ): ?string {
        if ($input['set_id'] === '' || strlen($input['set_id']) > 64) {
            return 'Set ID is required and must be 64 characters or fewer.';
        }
        if (!isset(MoodLog::MOODS[$input['mood_id']])) {
            return 'Select a valid mood.';
        }
        if (!isset(MoodLog::STAGES[$input['stage']])) {
            return 'Select a valid complexity stage.';
        }
        if ($input['sequence'] === false || $input['sequence'] < 0) {
            return 'Sequence must be a non-negative integer.';
        }
        if ($sets->setIdExists($input['mood_id'], $input['stage'], $input['set_id'], $excludeId)) {
            return 'This set ID already exists for the selected mood and stage.';
        }

        $activityIds = [
            $input['activity1_id'],
            $input['activity2_id'],
            $input['activity3_id'],
        ];
        if (
            $activityIds[0] === false
            || $activityIds[1] === false
            || $activityIds[2] === false
            || count(array_unique($activityIds)) !== 3
        ) {
            return 'Select three distinct activities.';
        }
        foreach ($activityIds as $activityId) {
            $activity = $activities->find($activityId);
            if (
                $activity === null
                || !is_string($activity['target_url'])
                || trim($activity['target_url']) === ''
            ) {
                return 'Each selected activity must have a direct target URL.';
            }
        }

        return null;
    }

    private function renderError(
        Request $request,
        Csrf $csrf,
        SuggestedActivitySet $sets,
        ActivitieSuggession $activities,
        string $error,
        array $old
    ): Response {
        $moodId = $request->query('mood');
        $stage = $request->query('stage');
        $moodId = is_string($moodId) && isset(MoodLog::MOODS[$moodId]) ? $moodId : null;
        $stage = is_string($stage) && isset(MoodLog::STAGES[$stage]) ? $stage : null;

        return $this->view('suggested_activities.index', [
            'appName' => (string) config('app.name'),
            'baseUrl' => rtrim((string) config('app.url'), '/'),
            'csrfField' => $csrf->field(),
            'moods' => MoodLog::MOODS,
            'stages' => MoodLog::STAGES,
            'activities' => $activities->all(),
            'sets' => $sets->listForAdmin($moodId, $stage),
            'filterMood' => $moodId,
            'filterStage' => $stage,
            'editingSet' => null,
            'notice' => null,
            'error' => $error,
            'old' => $old,
        ]);
    }

    private function setId(string $id): int
    {
        $setId = filter_var($id, FILTER_VALIDATE_INT);
        if ($setId === false || $setId < 1) {
            throw new HttpException(404, 'Suggested activity set not found.');
        }

        return $setId;
    }

    private function url(): string
    {
        return rtrim((string) config('app.url'), '/') . '/suggested-activities';
    }
}
