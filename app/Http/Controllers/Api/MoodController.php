<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\MoodActivitySuggestion;
use App\Models\MoodLog;
use DateTimeImmutable;

class MoodController extends Controller
{
    public function store(Request $request, MoodLog $moods): Response
    {
        $moodId = $request->input('mood_id');
        $scoreInput = $request->input('score');
        $score = is_int($scoreInput)
            ? $scoreInput
            : (is_string($scoreInput) && ctype_digit($scoreInput) ? (int) $scoreInput : false);
        $note = $request->input('note');
        $tags = $request->input('tags', []);
        $loggedOn = $request->input('logged_on', date('Y-m-d'));
        $errors = [];

        if (!is_string($moodId) || !isset(MoodLog::MOODS[$moodId])) {
            $errors['mood_id'] = 'Select one of the supported mood IDs.';
        }
        // if ($score === false || $score < 1 || $score > 5) {
        //     $errors['score'] = 'Score must be an integer from 1 to 5.';
        // }
        
        if ($note !== null && (!is_string($note) || mb_strlen($note) > 5000)) {
            $errors['note'] = 'Note must be a string of 5,000 characters or fewer.';
        }
        if (!is_array($tags) || !array_is_list($tags) || count($tags) > 20) {
            $errors['tags'] = 'Tags must be an array of up to 20 strings.';
        } else {
            foreach ($tags as $index => $tag) {
                if (!is_string($tag) || trim($tag) === '' || mb_strlen(trim($tag)) > 50) {
                    $errors['tags'] = 'Each tag must be a non-empty string of up to 50 characters.';
                    break;
                }
                $tags[$index] = trim($tag);
            }
        }
        if (!is_string($loggedOn) || !$this->isValidDate($loggedOn)) {
            $errors['logged_on'] = 'Provide a valid date in YYYY-MM-DD format.';
        } elseif ($loggedOn > date('Y-m-d')) {
            $errors['logged_on'] = 'A mood log cannot be dated in the future.';
        }

        if ($errors !== []) {
            return $this->fail('Validation failed.', 422, $errors);
        }

        $entry = $moods->saveForUser(
            (int) $request->attribute('api_user')['id'],
            $moodId,
            $score ? $score : 5,
            is_string($note) ? trim($note) : null,
            array_values($tags),
            $loggedOn
        );

        return $this->json([
            'success' => true,
            'message' => 'Mood log saved.',
            'mood_log' => $entry,
        ]);
    }

    public function analytics(Request $request, MoodLog $moods): Response
    {
        return $this->json([
            'success' => true,
            ...$moods->analyticsForUser((int) $request->attribute('api_user')['id']),
        ]);
    }

    public function latest(Request $request, MoodLog $moods): Response
    {
        return $this->json([
            'success' => true,
            'latest_mood' => $moods->latestForUser((int) $request->attribute('api_user')['id']),
        ]);
    }

    public function suggestions(Request $request, MoodActivitySuggestion $activities): Response
    {
        $moodId = $request->query('mood');
        if (!is_string($moodId) || !isset(MoodLog::MOODS[$moodId])) {
            return $this->fail(
                'A valid mood query parameter is required.',
                422,
                ['mood' => 'Allowed values: ' . implode(', ', array_keys(MoodLog::MOODS)) . '.']
            );
        }

        $moodSuggestions = $activities->suggestionsForMood($moodId);

        return $this->json([
            'success' => true,
            'mood' => [
                'id' => $moodId,
                'label' => MoodLog::MOODS[$moodId]['label'],
            ],
            'suggestions' => $moodSuggestions !== [] ? $moodSuggestions : new \stdClass(),
        ]);
    }

    private function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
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
