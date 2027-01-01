<?php

namespace App\Support;

use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Models\WorkspaceColumn;

class TaskWorkflowGuard
{
    public const MEMBER_LOCKED_SOURCE_TYPES = ['backlog', 'review', 'done', 'arsip'];
    public const MEMBER_RESTRICTED_TARGET_TYPES = ['backlog', 'done', 'arsip'];
    public const TIMER_AUTO_STOP_TARGET_TYPES = ['review', 'done', 'arsip'];

    /**
     * Return workspace columns in recursive board tree order, filtering out hidden subtrees when needed.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function orderedColumns(int $workspaceId, bool $includeHidden = false): array
    {
        $all = WorkspaceColumn::where('workspace_id', $workspaceId)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $byParent = $all->groupBy(fn ($col) => $col->parent_id ? (string) $col->parent_id : 'root');
        $result = [];

        $walk = function (string $parentKey, array $ancestors) use (&$walk, $byParent, $includeHidden, &$result): void {
            $children = $byParent->get($parentKey, collect());
            foreach ($children as $col) {
                if (!$includeHidden && $col->is_hidden) {
                    continue;
                }

                $colChildren = $byParent->get((string) $col->id, collect());
                $hasChildren = $colChildren->isNotEmpty();

                $row = $col->toArray();
                $row['has_children'] = $hasChildren;
                $row['display_title'] = count($ancestors) > 0
                    ? implode(' / ', [...$ancestors, $col->title])
                    : $col->title;

                $result[] = $row;

                if ($hasChildren) {
                    $walk((string) $col->id, [...$ancestors, $col->title]);
                }
            }
        };

        $walk('root', []);

        return $result;
    }

    /**
     * Return only leaf columns (columns without child sub-columns) in board tree order.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function orderedLeafColumns(int $workspaceId, bool $includeHidden = false): array
    {
        return array_values(array_filter(
            self::orderedColumns($workspaceId, $includeHidden),
            fn (array $col) => !($col['has_children'] ?? false)
        ));
    }

    /**
     * Extract leaf columns in tree order from an already-loaded columns array.
     *
     * @param  array<int, array<string, mixed>>  $columns
     * @return array<int, array<string, mixed>>
     */
    public static function extractLeafColumnsFromArray(array $columns, bool $includeHidden = false): array
    {
        $colCollection = collect($columns);
        $byParent = $colCollection->groupBy(fn ($col) => !empty($col['parent_id']) ? (string) $col['parent_id'] : 'root');
        $result = [];

        $walk = function (string $parentKey, array $ancestors) use (&$walk, $byParent, $includeHidden, &$result): void {
            $children = $byParent->get($parentKey, collect())
                ->sortBy([['position', 'asc'], ['id', 'asc']]);

            foreach ($children as $col) {
                if (!$includeHidden && !empty($col['is_hidden'])) {
                    continue;
                }

                $colChildren = $byParent->get((string) $col['id'], collect());
                $hasChildren = $colChildren->isNotEmpty();

                if ($hasChildren) {
                    $walk((string) $col['id'], [...$ancestors, $col['title'] ?? '']);
                    continue;
                }

                $col['has_children'] = false;
                $col['display_title'] = count($ancestors) > 0
                    ? implode(' / ', [...$ancestors, $col['title'] ?? ''])
                    : ($col['title'] ?? '');
                $result[] = $col;
            }
        };

        $walk('root', []);

        return $result;
    }

    /**
     * Check whether a task (Eloquent model or eager-loaded array) has any incomplete blocking dependency.
     */
    public static function hasIncompleteBlockers(Task|array $task): bool
    {
        if (is_array($task)) {
            if (array_key_exists('_has_incomplete_blockers', $task)) {
                return (bool) $task['_has_incomplete_blockers'];
            }

            foreach ($task['linked_from'] ?? [] as $link) {
                if (($link['relation_type'] ?? '') !== 'blocks') {
                    continue;
                }
                $blocker = $link['from_project'] ?? null;
                if (!$blocker) {
                    continue;
                }
                if (empty($blocker['completed_at']) && (($blocker['workspace_column']['type'] ?? 'normal') !== 'done')) {
                    return true;
                }
            }

            return false;
        }

        $links = $task->relationLoaded('linkedFrom')
            ? $task->linkedFrom
            : $task->linkedFrom()->with('fromProject.workspaceColumn')->get();

        return $links->contains(function ($link) {
            if (($link->relation_type ?? '') !== 'blocks') {
                return false;
            }
            $blocker = $link->fromProject;
            if (!$blocker) {
                return false;
            }

            return empty($blocker->completed_at) && (($blocker->workspaceColumn?->type ?? 'normal') !== 'done');
        });
    }

    /**
     * Check whether a task (Eloquent model or eager-loaded array, flat or nested subtasks) has incomplete subtasks.
     */
    public static function hasIncompleteSubtasks(Task|array $task): bool
    {
        if (is_array($task)) {
            $checkTree = function (array $items) use (&$checkTree): bool {
                foreach ($items as $item) {
                    if (empty($item['is_completed'])) {
                        return true;
                    }
                    $children = $item['children'] ?? $item['all_children'] ?? [];
                    if (!empty($children) && $checkTree($children)) {
                        return true;
                    }
                }

                return false;
            };

            return $checkTree($task['subtasks'] ?? []);
        }

        if ($task->relationLoaded('subtasks')) {
            return $task->subtasks->contains(fn ($s) => !$s->is_completed);
        }

        return $task->subtasks()->where('is_completed', false)->exists();
    }

    /**
     * Evaluate whether a user can move a task to a target column.
     *
     * @param  array<int, array<string, mixed>>|null  $leafColumns
     * @return array{allowed: bool, reason: ?string, target_column: ?array<string, mixed>, warning_confirm: ?string}
     */
    public static function evaluateMove(
        Task|array $task,
        int $targetColumnId,
        User|int $user,
        bool $isAdminOrLeader,
        bool $isObserver = false,
        bool $allowSameColumn = false,
        ?array $leafColumns = null
    ): array {
        $deny = fn (string $reason) => [
            'allowed' => false,
            'reason' => $reason,
            'target_column' => null,
            'warning_confirm' => null,
        ];

        if ($isObserver) {
            return $deny('Pengawas tidak memiliki izin memindahkan tugas.');
        }

        $workspaceId = is_array($task) ? (int) ($task['workspace_id'] ?? 0) : (int) $task->workspace_id;
        $currentColumnId = is_array($task) ? (int) ($task['workspace_column_id'] ?? 0) : (int) $task->workspace_column_id;
        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        $leafColumns ??= self::orderedLeafColumns($workspaceId, $isAdminOrLeader);
        $leafCollection = collect($leafColumns)->values();

        $targetIndex = $leafCollection->search(fn (array $col) => (int) $col['id'] === $targetColumnId);
        if ($targetIndex === false) {
            return $deny('Kolom tujuan tidak valid atau tersembunyi.');
        }

        $targetColumn = $leafCollection->get($targetIndex);
        $isSameColumn = $currentColumnId === $targetColumnId;

        if ($isSameColumn && !$allowSameColumn) {
            return $deny('Tugas sudah berada di kolom tersebut.');
        }

        if ($isAdminOrLeader) {
            $warningConfirm = null;
            if (!$isSameColumn && ($targetColumn['type'] ?? 'normal') === 'done') {
                $issues = [];
                if (self::hasIncompleteBlockers($task)) {
                    $issues[] = 'masih diblokir oleh tugas lain';
                }
                if (self::hasIncompleteSubtasks($task)) {
                    $issues[] = 'masih memiliki checklist yang belum selesai';
                }
                if ($issues !== []) {
                    $warningConfirm = 'Tugas ini ' . implode(' dan ', $issues) . '. Tetap pindahkan ke Selesai?';
                }
            }

            return [
                'allowed' => true,
                'reason' => null,
                'target_column' => $targetColumn,
                'warning_confirm' => $warningConfirm,
            ];
        }

        if (!self::isUserAssigned($task, $userId)) {
            return $deny('Anda harus ditugaskan pada tugas ini untuk memindahkannya.');
        }

        $currentIndex = $leafCollection->search(fn (array $col) => (int) $col['id'] === $currentColumnId);
        if ($currentIndex === false) {
            return $deny('Kolom asal tugas terkunci atau tersembunyi.');
        }

        $currentColumn = $leafCollection->get($currentIndex);
        $currentType = $currentColumn['type'] ?? 'normal';
        $targetType = $targetColumn['type'] ?? 'normal';

        if (in_array($currentType, self::MEMBER_LOCKED_SOURCE_TYPES, true)) {
            return $deny('Tugas pada tahap ini terkunci dan tidak dapat dipindahkan oleh Member.');
        }

        if ($isSameColumn) {
            return [
                'allowed' => true,
                'reason' => null,
                'target_column' => $targetColumn,
                'warning_confirm' => null,
            ];
        }

        if (in_array($targetType, self::MEMBER_RESTRICTED_TARGET_TYPES, true)) {
            return $deny('Hanya Leader/Admin yang dapat memindahkan tugas ke kolom ini.');
        }

        // Prevent skipping stages: members may only move 1 adjacent step forward or backward
        if (abs((int) $targetIndex - (int) $currentIndex) !== 1) {
            return $deny('Member hanya dapat memindahkan tugas secara bertahap (1 kolom bersebelahan), tidak boleh melompati tahap.');
        }

        // Prevent moving forward while blocked by an incomplete dependency
        if ((int) $targetIndex > (int) $currentIndex && self::hasIncompleteBlockers($task)) {
            return $deny('Tugas masih diblokir oleh dependency yang belum Done.');
        }

        // Require all subtasks to be completed before submitting to a Review column
        if ($targetType === 'review' && self::hasIncompleteSubtasks($task)) {
            return $deny('Selesaikan semua checklist/subtask sebelum memindahkan ke kolom Review.');
        }

        return [
            'allowed' => true,
            'reason' => null,
            'target_column' => $targetColumn,
            'warning_confirm' => null,
        ];
    }

    /**
     * Precompute valid move options for UI dropdown menus so menus and server checks never drift.
     *
     * @param  array<int, array<string, mixed>>  $leafColumns
     * @return array<int, array<string, mixed>>
     */
    public static function menuMoveOptions(
        Task|array $task,
        User|int $user,
        bool $isAdminOrLeader,
        bool $isObserver,
        array $leafColumns,
        bool $includeCurrent = false
    ): array {
        $currentColumnId = is_array($task) ? (int) ($task['workspace_column_id'] ?? 0) : (int) $task->workspace_column_id;
        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        $leafCollection = collect($leafColumns)->values();
        $currentIndex = $leafCollection->search(fn (array $col) => (int) $col['id'] === $currentColumnId);

        $options = [];
        foreach ($leafCollection as $idx => $col) {
            $colId = (int) $col['id'];
            $isCurrent = $colId === $currentColumnId;

            if ($isCurrent) {
                if ($includeCurrent) {
                    $options[] = array_merge($col, [
                        'is_current' => true,
                        'disabled' => true,
                        'disabled_reason' => null,
                        'warning_confirm' => null,
                    ]);
                }
                continue;
            }

            $eval = self::evaluateMove(
                $task,
                $colId,
                $userId,
                $isAdminOrLeader,
                $isObserver,
                false,
                $leafColumns
            );

            if ($eval['allowed']) {
                $options[] = array_merge($col, [
                    'is_current' => false,
                    'disabled' => false,
                    'disabled_reason' => null,
                    'warning_confirm' => $eval['warning_confirm'],
                ]);
                continue;
            }

            // Show adjacent step as disabled with a short reason when blocked by dependency or checklist
            $isAdjacentStep = !$isAdminOrLeader
                && !$isObserver
                && $currentIndex !== false
                && abs((int) $idx - (int) $currentIndex) === 1
                && !in_array($col['type'] ?? 'normal', self::MEMBER_RESTRICTED_TARGET_TYPES, true)
                && !in_array($leafCollection->get($currentIndex)['type'] ?? 'normal', self::MEMBER_LOCKED_SOURCE_TYPES, true)
                && self::isUserAssigned($task, $userId);

            if ($isAdjacentStep) {
                $badge = self::hasIncompleteBlockers($task) && (int) $idx > (int) $currentIndex
                    ? 'Diblokir'
                    : (($col['type'] ?? 'normal') === 'review' && self::hasIncompleteSubtasks($task) ? 'Lengkapi checklist' : null);

                if ($badge !== null) {
                    $options[] = array_merge($col, [
                        'is_current' => false,
                        'disabled' => true,
                        'disabled_reason' => $badge,
                        'warning_confirm' => null,
                    ]);
                }
            }
        }

        return $options;
    }

    /**
     * Automatically stop any open timers when a task enters a locked/terminal column (review, done, arsip).
     */
    public static function stopActiveTimersIfEnteringLockedStage(Task $task, array $targetColumn, int $actorUserId): int
    {
        $targetType = $targetColumn['type'] ?? 'normal';
        if (!in_array($targetType, self::TIMER_AUTO_STOP_TARGET_TYPES, true)) {
            return 0;
        }

        $activeLogs = TaskTimeLog::where('task_id', $task->id)
            ->whereNull('end_time')
            ->get();

        if ($activeLogs->isEmpty()) {
            return 0;
        }

        $endedAt = now();
        $stoppedCount = 0;

        foreach ($activeLogs as $log) {
            $minutes = max(1, (int) ceil($log->start_time->diffInSeconds($endedAt) / 60));
            $stage = $log->description && $log->description !== 'Timer aktif'
                ? $log->description
                : ($targetColumn['title'] ?? 'Umum');

            $log->update([
                'end_time' => $endedAt,
                'duration_minutes' => $minutes,
                'description' => $stage,
            ]);
            $stoppedCount++;
        }

        if ($stoppedCount > 0) {
            TaskActivity::create([
                'task_id' => $task->id,
                'user_id' => $actorUserId,
                'action' => 'update',
                'description' => "Timer otomatis dihentikan ({$stoppedCount} log) saat tugas dipindah ke {$targetColumn['title']}.",
            ]);
        }

        return $stoppedCount;
    }

    private static function isUserAssigned(Task|array $task, int $userId): bool
    {
        if (is_array($task)) {
            return collect($task['assignees'] ?? [])->contains(fn ($a) => (int) ($a['id'] ?? 0) === $userId);
        }

        return $task->relationLoaded('assignees')
            ? $task->assignees->contains('id', $userId)
            : $task->assignees()->where('user_id', $userId)->exists();
    }
}
