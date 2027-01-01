<?php

namespace App\Livewire;

use App\Models\Task;
use App\Models\TaskTimeLog;
use App\Models\Workspace;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
#[Layout('layouts::app')]
class Dashboard extends Component
{
    public string $taskFilter = 'all'; // 'all' | 'overdue' | 'today' | 'week'

    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'dashboard']);
    }

    public function render()
    {
        $user = Auth::user();
        $isGlobalManager = $user->hasRole(['Manager', 'Super Admin']);

        $workspacesQuery = Workspace::with([
            'users:id,name,avatar',
            'objectives.keyResults',
            'kpis',
        ])
            ->where('is_active', true)
            ->when(! $isGlobalManager, function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->where('owner_id', $user->id)
                        ->orWhereHas('users', fn ($u) => $u->where('user_id', $user->id));
                });
            })
            ->orderBy('name');

        $workspaces = $workspacesQuery->get();
        $workspaceIds = $workspaces->pluck('id')->all();

        $managedWorkspaceIds = $workspaces->filter(function ($ws) use ($user, $isGlobalManager) {
            if ($isGlobalManager || (int) $ws->owner_id === (int) $user->id) {
                return true;
            }
            $role = $ws->users->firstWhere('id', $user->id)?->pivot?->role;

            return in_array($role, ['admin', 'leader'], true);
        })->pluck('id')->all();

        $observerWorkspaceIds = $workspaces->filter(function ($ws) use ($user, $managedWorkspaceIds) {
            if (in_array($ws->id, $managedWorkspaceIds, true)) {
                return false;
            }

            return $ws->users->firstWhere('id', $user->id)?->pivot?->role === 'pengawas';
        })->pluck('id')->all();

        $portfolioWorkspaceIds = array_values(array_unique(array_merge($managedWorkspaceIds, $observerWorkspaceIds)));

        // My Tasks across accessible active workspaces
        $myTasks = collect();
        if (! empty($workspaceIds)) {
            $myTasks = Task::query()
                ->with(['workspace:id,name', 'workspaceColumn:id,title,type,is_hidden', 'labels:id,name,color'])
                ->whereIn('workspace_id', $workspaceIds)
                ->whereNull('completed_at')
                ->whereHas('workspaceColumn', function ($q) use ($managedWorkspaceIds) {
                    $q->whereNotIn('type', ['done', 'arsip'])
                        ->where(function ($hiddenQ) use ($managedWorkspaceIds) {
                            $hiddenQ->where('is_hidden', false);
                            if (! empty($managedWorkspaceIds)) {
                                $hiddenQ->orWhereIn('workspace_id', $managedWorkspaceIds);
                            }
                        });
                })
                ->whereHas('assignees', fn ($q) => $q->where('user_id', $user->id))
                ->orderByRaw('due_date IS NULL, due_date ASC')
                ->get();
        }

        $today = Carbon::today();
        $nextWeek = $today->copy()->addDays(7);

        $overdueTasks = $myTasks->filter(fn ($t) => $t->due_date && $t->due_date->lt($today));
        $todayTasks = $myTasks->filter(fn ($t) => $t->due_date && $t->due_date->equalTo($today));
        $weekTasks = $myTasks->filter(fn ($t) => $t->due_date && $t->due_date->gt($today) && $t->due_date->lte($nextWeek));

        $filteredMyTasks = match ($this->taskFilter) {
            'overdue' => $overdueTasks,
            'today' => $todayTasks,
            'week' => $weekTasks,
            default => $myTasks,
        };

        // Portfolio Health (only for Leaders/Admins/Managers/Observers)
        $allWorkspaceTasks = empty($portfolioWorkspaceIds)
            ? collect()
            : Task::query()
                ->with(['workspaceColumn:id,type,is_hidden', 'assignees:id,name'])
                ->whereIn('workspace_id', $portfolioWorkspaceIds)
                ->whereHas('workspaceColumn', function ($q) use ($managedWorkspaceIds) {
                    $q->where('type', '!=', 'arsip')
                        ->where(function ($hiddenQ) use ($managedWorkspaceIds) {
                            $hiddenQ->where('is_hidden', false);
                            if (! empty($managedWorkspaceIds)) {
                                $hiddenQ->orWhereIn('workspace_id', $managedWorkspaceIds);
                            }
                        });
                })
                ->get(['id', 'workspace_id', 'workspace_column_id', 'priority', 'due_date', 'completed_at']);

        $portfolio = $workspaces
            ->whereIn('id', $portfolioWorkspaceIds)
            ->map(function ($ws) use ($allWorkspaceTasks, $today) {
                $wsTasks = $allWorkspaceTasks->where('workspace_id', $ws->id);
                $total = $wsTasks->count();
                $done = $wsTasks->filter(fn ($t) => $t->completed_at !== null || ($t->workspaceColumn?->type === 'done'))->count();
                $overdue = $wsTasks->filter(function ($t) use ($today) {
                    if ($t->completed_at !== null || in_array($t->workspaceColumn?->type, ['done', 'arsip'], true)) {
                        return false;
                    }

                    return $t->due_date && $t->due_date->lt($today);
                })->count();

                $okrAvg = $ws->objectives->isNotEmpty()
                    ? round($ws->objectives->avg(fn ($o) => $o->progress), 1)
                    : 0.0;

                return [
                    'id' => $ws->id,
                    'name' => $ws->name,
                    'total_tasks' => $total,
                    'done_tasks' => $done,
                    'completion_pct' => $total > 0 ? round(($done / $total) * 100) : 0,
                    'overdue_tasks' => $overdue,
                    'okr_avg' => $okrAvg,
                    'kpi_count' => $ws->kpis->where('is_active', true)->count(),
                    'members_count' => $ws->users->count(),
                ];
            })
            ->values();

        // Team Workload across managed workspaces
        $teamWorkload = collect();
        if (! empty($managedWorkspaceIds)) {
            $managedTasks = $allWorkspaceTasks->whereIn('workspace_id', $managedWorkspaceIds)
                ->filter(fn ($t) => $t->completed_at === null && ! in_array($t->workspaceColumn?->type, ['done', 'arsip'], true));

            $recentLogsByUser = TaskTimeLog::query()
                ->whereHas('task', fn ($q) => $q->whereIn('workspace_id', $managedWorkspaceIds))
                ->where('created_at', '>=', now()->subDays(7))
                ->get(['user_id', 'duration_minutes'])
                ->groupBy('user_id');

            $managedMembers = $workspaces
                ->whereIn('id', $managedWorkspaceIds)
                ->flatMap->users
                ->unique('id')
                ->values();

            $teamWorkload = $managedMembers->map(function ($member) use ($managedTasks, $recentLogsByUser, $today) {
                $assigned = $managedTasks->filter(fn ($t) => $t->assignees->contains('id', $member->id));
                $highPriority = $assigned->filter(fn ($t) => in_array($t->priority, ['critical', 'high'], true))->count();
                $overdue = $assigned->filter(fn ($t) => $t->due_date && $t->due_date->lt($today))->count();
                $logged7d = (int) ($recentLogsByUser->get($member->id)?->sum('duration_minutes') ?? 0);

                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'active_count' => $assigned->count(),
                    'high_priority_count' => $highPriority,
                    'overdue_count' => $overdue,
                    'logged_minutes_7d' => $logged7d,
                ];
            })->sortByDesc('active_count')->values();
        }

        return view('livewire.dashboard', [
            'myTasks' => $filteredMyTasks,
            'counts' => [
                'total' => $myTasks->count(),
                'overdue' => $overdueTasks->count(),
                'today' => $todayTasks->count(),
                'week' => $weekTasks->count(),
            ],
            'portfolio' => $portfolio,
            'teamWorkload' => $teamWorkload,
            'hasManagedWorkspaces' => ! empty($managedWorkspaceIds),
            'canSeePortfolio' => ! empty($portfolioWorkspaceIds),
        ]);
    }
}
