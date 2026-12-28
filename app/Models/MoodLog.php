<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class MoodLog extends Model
{
    protected string $table = 'mood_logs';

    public const MOODS = [
        'anxious_stressed' => ['label' => 'Anxious / stressed', 'scale' => 1],
        'low_energy' => ['label' => 'Low energy', 'scale' => 2],
        'natural' => ['label' => 'Natural', 'scale' => 3],
        'calm' => ['label' => 'Calm', 'scale' => 4],
        'happy_joyous' => ['label' => 'Happy / Joyous', 'scale' => 5],
    ];

    public const STAGES = [
        'beginner' => 'Beginner',
        'intermediate' => 'Intermediate',
        'advanced' => 'Advanced',
    ];

    public const SUGGESTIONS = [
        'Write' => [
            'Daily journal',
            'Gratitude journal',
            'Reframe thoughts',
            'Worry tree',
            'Dream diary',
        ],
        'Breathe' => [
            'Calm breathing',
            'Pranayama',
            'Meditate',
        ],
        'Move' => [
            'Yoga',
            'Riyaz',
        ],
        'Listen' => [
            'Sound of India track',
            'Nature sound',
            'Music',
            'Noise generator',
            'Poetry',
            'Story',
        ],
    ];

    public function saveForUser(
        int $userId,
        string $moodId,
        int $score,
        ?string $note,
        array $tags,
        string $loggedOn,
        string $stage = 'beginner',
        array $suggestedActivities = []
    ): array {
        $statement = $this->db->connection()->prepare(
            "INSERT INTO {$this->table}
                (app_user_id, logged_on, mood_id, stage, score, note, tags, suggested_activities)
             VALUES
                (:app_user_id, :logged_on, :mood_id, :stage, :score, :note, :tags,
                 :suggested_activities)
             ON DUPLICATE KEY UPDATE
                mood_id = VALUES(mood_id),
                score = VALUES(score),
                note = VALUES(note),
                tags = VALUES(tags),
                updated_at = CURRENT_TIMESTAMP"
        );
        $statement->execute([
            'app_user_id' => $userId,
            'logged_on' => $loggedOn,
            'mood_id' => $moodId,
            'stage' => $stage,
            'score' => $score,
            'note' => $note,
            'tags' => json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'suggested_activities' => $suggestedActivities === []
                ? null
                : json_encode($suggestedActivities, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);

        return $this->findForUserAndDate($userId, $loggedOn)
            ?? throw new \RuntimeException('Mood log was saved but could not be loaded.');
    }

    public function findForUserAndDate(int $userId, string $loggedOn): ?array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT id, mood_id, stage, score, note, tags, suggested_activities,
                    logged_on, created_at, updated_at
             FROM {$this->table}
             WHERE app_user_id = :app_user_id AND logged_on = :logged_on
             LIMIT 1"
        );
        $statement->execute(['app_user_id' => $userId, 'logged_on' => $loggedOn]);
        $row = $statement->fetch();

        return $row !== false ? $this->present($row) : null;
    }

    public function findForUserById(int $userId, int $id): ?array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT id, mood_id, stage, score, note, tags, suggested_activities,
                    logged_on, created_at, updated_at
             FROM {$this->table}
             WHERE app_user_id = :app_user_id AND id = :id
             LIMIT 1"
        );
        $statement->execute(['app_user_id' => $userId, 'id' => $id]);
        $row = $statement->fetch();

        return $row !== false ? $this->present($row) : null;
    }

    public function latestForUser(int $userId): ?array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT id, mood_id, stage, score, note, tags, suggested_activities,
                    logged_on, created_at, updated_at
             FROM {$this->table}
             WHERE app_user_id = :app_user_id
             ORDER BY logged_on DESC, updated_at DESC, id DESC
             LIMIT 1"
        );
        $statement->execute(['app_user_id' => $userId]);
        $row = $statement->fetch();

        return $row !== false ? $this->present($row) : null;
    }

    /** @return array{weekly_distribution:array<int,array{mood_id:string,mood:string,count:int}>,monthly_trend:array<int,array{month:string,average_score:?float,entries_count:int}>} */
    public function analyticsForUser(int $userId): array
    {
        $connection = $this->db->connection();
        $today = new \DateTimeImmutable('today');
        $weekStart = $today->modify('-6 days')->format('Y-m-d');
        $tomorrow = $today->modify('+1 day')->format('Y-m-d');

        $weekly = $connection->prepare(
            "SELECT mood_id, COUNT(*) AS entry_count
             FROM {$this->table}
             WHERE app_user_id = :app_user_id AND logged_on >= :week_start AND logged_on < :tomorrow
             GROUP BY mood_id"
        );
        $weekly->execute([
            'app_user_id' => $userId,
            'week_start' => $weekStart,
            'tomorrow' => $tomorrow,
        ]);
        $counts = [];
        foreach ($weekly->fetchAll() as $row) {
            $counts[$row['mood_id']] = (int) $row['entry_count'];
        }

        $monthlyStart = $today->modify('first day of this month')->modify('-11 months');
        $nextMonth = $today->modify('first day of next month');
        $monthly = $connection->prepare(
            "SELECT DATE_FORMAT(logged_on, '%Y-%m') AS month,
                    AVG(score) AS average_score,
                    COUNT(*) AS entries_count
             FROM {$this->table}
             WHERE app_user_id = :app_user_id
               AND logged_on >= :month_start
               AND logged_on < :next_month
             GROUP BY DATE_FORMAT(logged_on, '%Y-%m')"
        );
        $monthly->execute([
            'app_user_id' => $userId,
            'month_start' => $monthlyStart->format('Y-m-d'),
            'next_month' => $nextMonth->format('Y-m-d'),
        ]);
        $trends = [];
        foreach ($monthly->fetchAll() as $row) {
            $trends[$row['month']] = [
                'month' => $row['month'],
                'average_score' => (float) $row['average_score'],
                'entries_count' => (int) $row['entries_count'],
            ];
        }

        $monthlyTrend = [];
        for ($month = $monthlyStart; $month < $nextMonth; $month = $month->modify('+1 month')) {
            $monthKey = $month->format('Y-m');
            $monthlyTrend[] = $trends[$monthKey] ?? [
                'month' => $monthKey,
                'average_score' => 0,
                'entries_count' => 0,
            ];
        }

        $distribution = [];
        foreach (self::MOODS as $moodId => $mood) {
            $distribution[] = [
                'mood_id' => $moodId,
                'mood' => $mood['label'],
                'count' => $counts[$moodId] ?? 0,
            ];
        }

        return [
            'weekly_distribution' => $distribution,
            'monthly_trend' => $monthlyTrend,
        ];
    }

    private function present(array $row): array
    {
        $tags = json_decode((string) $row['tags'], true, 512, JSON_THROW_ON_ERROR);
        $suggestedActivities = $row['suggested_activities'] === null
            ? []
            : json_decode((string) $row['suggested_activities'], true, 512, JSON_THROW_ON_ERROR);

        return [
            'id' => (int) $row['id'],
            'mood_id' => $row['mood_id'],
            'mood' => self::MOODS[$row['mood_id']]['label'],
            'stage' => $row['stage'],
            'suggested_activities' => $suggestedActivities,
            'score' => (int) $row['score'],
            'note' => $row['note'],
            'tags' => $tags,
            'logged_on' => $row['logged_on'],
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }
}
