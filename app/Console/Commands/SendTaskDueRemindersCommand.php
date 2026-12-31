<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Notifications\TaskDueSoonNotification;
use App\Services\WorkspaceNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendTaskDueRemindersCommand extends Command
{
    protected $signature = 'workspace:send-due-reminders';

    protected $description = 'Kirim notifikasi pengingat untuk task yang mendekati atau melewati due date.';

    public function handle(): int
    {
        $today = Carbon::today();
        $tomorrow = Carbon::tomorrow();

        $tasks = Task::query()
            ->with(['assignees', 'workspace'])
            ->whereNull('completed_at')
            ->whereHas('workspace', fn ($q) => $q->where('is_active', true))
            ->whereDoesntHave('workspaceColumn', fn ($q) => $q->whereIn('type', ['done', 'arsip']))
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $tomorrow)
            ->get();

        $sentCount = 0;

        foreach ($tasks as $task) {
            if (! $task->workspace_id || $task->assignees->isEmpty()) {
                continue;
            }

            $dueDate = Carbon::parse($task->due_date)->startOfDay();
            $urgency = match (true) {
                $dueDate->lt($today) => 'Terlambat',
                $dueDate->equalTo($today) => 'Hari Ini',
                default => 'Besok',
            };

            foreach ($task->assignees as $assignee) {
                $alreadySentToday = $assignee->notifications()
                    ->where('type', TaskDueSoonNotification::class)
                    ->whereDate('created_at', $today)
                    ->where('data->task_id', $task->id)
                    ->exists();

                if ($alreadySentToday) {
                    continue;
                }

                WorkspaceNotificationService::send($assignee, new TaskDueSoonNotification($task, $urgency));
                $sentCount++;
            }
        }

        $this->info("Due date reminders sent: {$sentCount}");

        return self::SUCCESS;
    }
}
