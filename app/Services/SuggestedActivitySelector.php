<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MoodSuggestionOccurrence;
use App\Models\SuggestedActivitySet;

class SuggestedActivitySelector
{
    public function __construct(
        private readonly SuggestedActivitySet $sets,
        private readonly MoodSuggestionOccurrence $occurrences
    ) {
    }

    public function select(int $userId, string $moodId, string $stage): array
    {
        $occurrence = $this->occurrences->incrementAndGet($userId, $moodId, $stage);
        $sets = $this->sets->activeForMoodStage($moodId, $stage);
        if ($sets === []) {
            return [];
        }

        $k = $occurrence - 1;
        $n = count($sets);
        $row = $k % $n;
        $cycle = intdiv($k, $n);
        $activityDetails = [];
        foreach ($sets as $set) {
            foreach ([1, 2, 3] as $column) {
                $activityDetails[(int) $set['activity' . $column . '_id']] = [
                    'id' => (int) $set['activity' . $column . '_id'],
                    'category' => $set['activity' . $column . '_category'],
                    'activity' => $set['activity' . $column . '_activity'],
                    'target_url' => $set['activity' . $column . '_target_url'],
                ];
            }
        }

        $candidate = [
            $sets[$row]['activity1_id'],
            $sets[(($row + $cycle) % $n)]['activity2_id'],
            $sets[(($row + 2 * $cycle) % $n)]['activity3_id'],
        ];
        $candidateSet = $this->setFromIds($sets[$row], $candidate, $activityDetails);
        if ($this->validSet($candidateSet)) {
            return $candidateSet;
        }

        $originalSet = $this->setFromIds($sets[$row], [
            $sets[$row]['activity1_id'],
            $sets[$row]['activity2_id'],
            $sets[$row]['activity3_id'],
        ], $activityDetails);
        if ($this->validSet($originalSet)) {
            return $originalSet;
        }

        foreach ($sets as $set) {
            $fallback = $this->setFromIds($set, [
                $set['activity1_id'],
                $set['activity2_id'],
                $set['activity3_id'],
            ], $activityDetails);
            if ($this->validSet($fallback)) {
                return $fallback;
            }
        }

        return [];
    }

    private function setFromIds(array $row, array $activityIds, array $activityDetails): array
    {
        $activities = [];
        foreach ($activityIds as $activityId) {
            $activities[] = $activityDetails[(int) $activityId];
        }

        return [
            'set_id' => $row['set_id'],
            'sequence' => (int) $row['sequence'],
            'mood_id' => $row['mood_id'],
            'stage' => $row['stage'],
            'activities' => $activities,
        ];
    }

    private function validSet(array $set): bool
    {
        $ids = [];
        foreach ($set['activities'] as $activity) {
            $id = (int) $activity['id'];
            if ($id < 1 || isset($ids[$id]) || !is_string($activity['target_url']) || trim($activity['target_url']) === '') {
                return false;
            }
            $ids[$id] = true;
        }

        return count($ids) === 3;
    }
}
