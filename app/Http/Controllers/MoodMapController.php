<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Exceptions\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\MoodActivitySuggestion;
use App\Models\MoodLog;

class MoodMapController extends Controller
{
    public function index(Request $request, Csrf $csrf, MoodActivitySuggestion $activities): Response
    {
        $notice = match ((string) $request->query('notice', '')) {
            'saved' => 'Mood activities saved.',
            default => null,
        };

        return $this->renderIndex($csrf, $activities, $notice);
    }

    public function saveActivities(
        string $moodId,
        Request $request,
        Csrf $csrf,
        MoodActivitySuggestion $activities
    ): Response {
        if (!isset(MoodLog::MOODS[$moodId])) {
            throw new HttpException(404, 'Mood not found.');
        }

        $submitted = $request->input('activities', []);
        $available = [];
        foreach (MoodLog::SUGGESTIONS as $category => $items) {
            foreach ($items as $activity) {
                $available[$category . '|' . $activity] = [
                    'category' => $category,
                    'activity' => $activity,
                ];
            }
        }

        if (!is_array($submitted) || !array_is_list($submitted)) {
            return $this->renderIndex($csrf, $activities, null, 'Select valid activities.');
        }

        $selected = [];
        foreach ($submitted as $value) {
            if (!is_string($value) || !isset($available[$value])) {
                return $this->renderIndex($csrf, $activities, null, 'Select valid activities.');
            }
            $selected[$value] = $available[$value];
        }

        $activities->replaceForMood($moodId, array_values($selected));

        return $this->redirect(rtrim((string) config('app.url'), '/') . '/moods-map?notice=saved');
    }

    private function renderIndex(
        Csrf $csrf,
        MoodActivitySuggestion $activities,
        ?string $notice = null,
        ?string $error = null
    ): Response {
        return $this->view('moods_map.index', [
            'appName' => (string) config('app.name'),
            'baseUrl' => rtrim((string) config('app.url'), '/'),
            'csrfField' => $csrf->field(),
            'moods' => MoodLog::MOODS,
            'suggestions' => MoodLog::SUGGESTIONS,
            'selectedActivities' => $activities->selectedByMood(),
            'notice' => $notice,
            'error' => $error,
        ]);
    }
}
