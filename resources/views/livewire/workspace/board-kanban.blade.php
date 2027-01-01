<?php

use App\Models\User;
use App\Events\WorkspaceTaskUpdated;
use App\Notifications\WorkspaceMembershipNotification;
use App\Services\WorkspaceNotificationService;
use App\Models\Task;
use App\Models\TaskSubtask;
use App\Models\TaskComment;
use App\Models\TaskAttachment;
use App\Models\TaskTimeLog;
use App\Models\TaskActivity;
use Illuminate\Support\Carbon;
use Livewire\WithFileUploads;
use Livewire\Volt\Component;
use App\Models\TaskLabel;
use App\Support\HtmlSanitizer;
use App\Support\ImageUploadHelper;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;

new #[Lazy] class extends Component {
    use WithFileUploads;

    #[Locked]
    public $workspace;
    public array $projects = [];
    
    public array $columns = [];
    public string $search = '';
    public string $filterAssignee = '';
    public string $filterPriority = '';
    public string $filterLabel = '';
    public string $filterDue = '';

    public string $viewMode = 'kanban'; // 'kanban' | 'table' | 'calendar' | 'timeline'
    public string $tableSortField = 'position';
    public string $tableSortDirection = 'asc';
    public array $selectedTaskIds = [];
    public string $bulkTargetColumnId = '';
    public string $bulkPriority = '';
    public int $calendarYear = 0;
    public int $calendarMonth = 0;

    public $selectedProject = null;
    public string $newSubtaskTitle = '';
    public bool $showProjectModal = false;
    public bool $showOkrModal = false;
    public bool $showKpiModal = false;
    public bool $showAnalyticsModal = false;
    public bool $showTrashModal = false;
    public bool $showInfoModal = false;
    public bool $showRichEditorModal = false;
    public string $tempWorkspaceDescription = '';
    public array $availableLabels = [];

    // State for new items
    public string $newComment = '';
    public $attachmentFile = null;
    public string $timeLogHours = '';
    public string $timeLogMinutes = '';
    public string $timeLogDescription = '';

    public ?string $addingTaskToColumn = null;
    public string $newTaskTitle = '';
    
    public bool $isAddingColumn = false;
    public string $newColumnTitle = '';
    public string $newColumnColor = 'gray';
    
    public ?string $editingColumnId = null;
    public string $editingColumnTitle = '';
    public string $editingColumnColor = 'gray';
    public string $editingColumnType = 'normal';
    public bool $editingColumnIsHidden = false;
    public $editingColumnWipLimit = '';
    public bool $showEditColumnModal = false;
    
    public ?string $columnToDeleteId = null;
    public ?string $fallbackColumnId = null;
    public int $tasksCountToMove = 0;
    
    // Sub-column add form state
    public ?string $addingSubColumnToParent = null;
    public string $newSubColumnTitle = '';

    // Member Management State
    public bool $showMembersModal = false;
    public string $searchUserQuery = '';
    public array $searchResults = [];
    #[Locked]
    public bool $isAdminOrLeader = false;
    #[Locked]
    public bool $isObserver = false;

    public function mount(\App\Models\Workspace $workspace) {
        $this->workspace = $workspace;

        // Compute role once — used in view and loadProjects
        $user = auth()->user();
        $workspaceRole = $workspace->users()->where('user_id', $user->id)->first()?->pivot->role ?? null;
        
        $isOwner = $workspace->owner_id === $user->id;
        $isSuperAdmin = $user->hasRole(['Manager', 'Super Admin']);
        
        $this->isAdminOrLeader = $isOwner || in_array($workspaceRole, ['admin', 'leader']) || $isSuperAdmin;
        $this->isObserver = $workspaceRole === 'pengawas';

        // Block access if user has no role in this workspace (not member, not owner, not superadmin)
        if (!$this->isAdminOrLeader && !$this->isObserver && $workspaceRole !== 'member') {
            abort(403, 'Anda tidak di-assign atau tidak memiliki akses ke Workspace ini.');
        }

        if (!$workspace->is_active) {
            abort(403, 'Workspace ini sedang dinonaktifkan.');
        }

        $this->calendarYear = (int) now()->year;
        $this->calendarMonth = (int) now()->month;

        $this->loadColumns();
        $this->availableLabels = TaskLabel::forWorkspace($workspace->id)->get()->toArray();
        $this->loadProjects();
        if ($this->isAdminOrLeader) {
            $this->loadMembers();
        } else {
            $this->workspace->load('users');
        }
    }

    private function loadColumns(): void
    {
        $query = $this->workspace->columns()->orderBy('position');
        if (!$this->isAdminOrLeader) {
            $query->where('is_hidden', false)
                ->where(function ($q) {
                    $q->whereNull('parent_id')
                        ->orWhereHas('parent', fn ($p) => $p->where('is_hidden', false));
                });
        }
        $this->columns = $query->get()->toArray();
    }

    public function loadMembers() {
        if (!$this->isAdminOrLeader) {
            $this->workspace->load('users');
            return;
        }
        $this->workspace->load('users');
        $this->updatedSearchUserQuery();
    }

    public function placeholder()
    {
        return '
        <div class="h-screen w-full flex flex-col bg-zinc-50 dark:bg-zinc-950 overflow-hidden">
            <!-- Header Skeleton -->
            <div class="h-[72px] border-b border-zinc-200 dark:border-zinc-800 bg-white/80 dark:bg-zinc-900/80 backdrop-blur-md flex items-center justify-between px-6 shrink-0 relative z-20">
                <div class="flex items-center gap-4">
                    <div class="w-8 h-8 rounded-full bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
                    <div class="w-64 h-6 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
                </div>
                <div class="flex items-center gap-4">
                    <div class="w-32 h-8 rounded-lg bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
                    <div class="w-8 h-8 rounded-full bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
                </div>
            </div>
            
            <!-- Board Body Skeleton -->
            <div class="flex-1 overflow-x-auto overflow-y-hidden p-6 relative z-10">
                <div class="flex h-full gap-6 h-full items-start">
                    <!-- Column 1 -->
                    <div class="w-80 shrink-0 flex flex-col rounded-2xl bg-zinc-100/50 dark:bg-zinc-900/50 p-4 border border-zinc-200/50 dark:border-zinc-800/50">
                        <div class="w-32 h-5 mb-5 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
                        <div class="w-full h-24 mb-3 rounded-xl bg-white dark:bg-zinc-800 shadow-sm animate-pulse"></div>
                        <div class="w-full h-32 mb-3 rounded-xl bg-white dark:bg-zinc-800 shadow-sm animate-pulse"></div>
                        <div class="w-full h-20 mb-3 rounded-xl bg-white dark:bg-zinc-800 shadow-sm animate-pulse"></div>
                    </div>
                    <!-- Column 2 -->
                    <div class="w-80 shrink-0 flex flex-col rounded-2xl bg-zinc-100/50 dark:bg-zinc-900/50 p-4 border border-zinc-200/50 dark:border-zinc-800/50">
                        <div class="w-24 h-5 mb-5 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
                        <div class="w-full h-32 mb-3 rounded-xl bg-white dark:bg-zinc-800 shadow-sm animate-pulse"></div>
                        <div class="w-full h-20 mb-3 rounded-xl bg-white dark:bg-zinc-800 shadow-sm animate-pulse"></div>
                    </div>
                    <!-- Column 3 -->
                    <div class="w-80 shrink-0 flex flex-col rounded-2xl bg-zinc-100/50 dark:bg-zinc-900/50 p-4 border border-zinc-200/50 dark:border-zinc-800/50">
                        <div class="w-40 h-5 mb-5 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
                        <div class="w-full h-24 mb-3 rounded-xl bg-white dark:bg-zinc-800 shadow-sm animate-pulse"></div>
                        <div class="w-full h-24 mb-3 rounded-xl bg-white dark:bg-zinc-800 shadow-sm animate-pulse"></div>
                        <div class="w-full h-24 mb-3 rounded-xl bg-white dark:bg-zinc-800 shadow-sm animate-pulse"></div>
                    </div>
                    <!-- Column 4 -->
                    <div class="w-80 shrink-0 flex flex-col rounded-2xl bg-zinc-100/50 dark:bg-zinc-900/50 p-4 border border-zinc-200/50 dark:border-zinc-800/50">
                        <div class="w-32 h-5 mb-5 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
                        <div class="w-full h-40 mb-3 rounded-xl bg-white dark:bg-zinc-800 shadow-sm animate-pulse"></div>
                    </div>
                </div>
            </div>
        </div>
        ';
    }

    public function openWorkspaceEditor() {
        if (!$this->isAdminOrLeader) return;
        $this->tempWorkspaceDescription = $this->workspace->description ?? '';
        $this->showInfoModal = false;
        $this->showRichEditorModal = true;
    }

    public function saveWorkspaceDescription() {
        if (!$this->isAdminOrLeader) return;
        $this->workspace->update(['description' => HtmlSanitizer::clean($this->tempWorkspaceDescription)]);
        $this->showRichEditorModal = false;
        $this->showInfoModal = true;
    }

    public function updatedSearch(): void
    {
        $this->loadProjects();
    }

    public function updatedFilterAssignee(): void
    {
        $this->loadProjects();
    }

    public function updatedFilterPriority(): void
    {
        $this->loadProjects();
    }

    public function updatedFilterLabel(): void
    {
        $this->loadProjects();
    }

    public function updatedFilterDue(): void
    {
        $this->loadProjects();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->filterAssignee = '';
        $this->filterPriority = '';
        $this->filterLabel = '';
        $this->filterDue = '';
        $this->loadProjects();
    }

    public function setViewMode(string $mode): void
    {
        if (!in_array($mode, ['kanban', 'table', 'calendar', 'timeline'], true)) return;
        $this->viewMode = $mode;
        if ($mode === 'kanban') {
            $this->dispatch('kanban-reinit');
        }
    }

    public function cycleViewMode(): void
    {
        $modes = ['kanban', 'table', 'calendar', 'timeline'];
        $currentIndex = array_search($this->viewMode, $modes, true);
        $nextMode = $modes[($currentIndex === false ? 0 : $currentIndex + 1) % count($modes)];
        $this->setViewMode($nextMode);
    }

    public function prevCalendarMonth(): void
    {
        $dt = Carbon::create($this->calendarYear, $this->calendarMonth, 1)->subMonth();
        $this->calendarYear = (int) $dt->year;
        $this->calendarMonth = (int) $dt->month;
    }

    public function nextCalendarMonth(): void
    {
        $dt = Carbon::create($this->calendarYear, $this->calendarMonth, 1)->addMonth();
        $this->calendarYear = (int) $dt->year;
        $this->calendarMonth = (int) $dt->month;
    }

    public function goToCalendarToday(): void
    {
        $this->calendarYear = (int) now()->year;
        $this->calendarMonth = (int) now()->month;
    }

    public function sortTable(string $field): void
    {
        if (!in_array($field, ['title', 'priority', 'due_date', 'position'], true)) return;
        if ($this->tableSortField === $field) {
            $this->tableSortDirection = $this->tableSortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->tableSortField = $field;
            $this->tableSortDirection = 'asc';
        }
        $this->loadProjects();
    }

    public function toggleSelectAllTasks(): void
    {
        if (!$this->isAdminOrLeader) return;
        $allIds = collect($this->projects)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->selectedTaskIds = count($this->selectedTaskIds) === count($allIds) ? [] : $allIds;
    }

    public function applyBulkMove(): void
    {
        if (!$this->isAdminOrLeader || empty($this->selectedTaskIds) || empty($this->bulkTargetColumnId)) return;
        $targetCol = collect($this->columns)->firstWhere('id', (int) $this->bulkTargetColumnId);
        if (!$targetCol) return;
        if (collect($this->columns)->where('parent_id', $targetCol['id'])->isNotEmpty()) return;

        $isDoneCol = ($targetCol['type'] ?? 'normal') === 'done';
        $tasks = Task::where('workspace_id', $this->workspace->id)->whereIn('id', $this->selectedTaskIds)->get();
        foreach ($tasks as $t) {
            $t->update([
                'workspace_column_id' => $targetCol['id'],
                'completed_at' => $isDoneCol ? now() : null,
                'last_significant_update_at' => now(),
            ]);
            $t->recalculateLinkedKeyResults();
            $this->recordActivity($t->id, 'Memindahkan tugas (bulk) ke kolom ' . $targetCol['title']);
        }
        $this->selectedTaskIds = [];
        $this->bulkTargetColumnId = '';
        $this->loadProjects();
        $this->dispatch('kanban-reinit');
        \Flux::toast('Tugas terpilih berhasil dipindahkan.', variant: 'success');
    }

    public function applyBulkPriority(): void
    {
        if (!$this->isAdminOrLeader || empty($this->selectedTaskIds)) return;
        if (!in_array($this->bulkPriority, ['critical', 'high', 'normal', 'low'], true)) return;

        Task::where('workspace_id', $this->workspace->id)
            ->whereIn('id', $this->selectedTaskIds)
            ->update(['priority' => $this->bulkPriority, 'last_significant_update_at' => now()]);

        $this->selectedTaskIds = [];
        $this->bulkPriority = '';
        $this->loadProjects();
        \Flux::toast('Prioritas tugas terpilih diperbarui.', variant: 'success');
    }

    #[\Livewire\Attributes\On('task-updated')]
    public function loadProjects() {
        $query = $this->workspace->tasks()->with([
            'subtasks:id,task_id,is_completed', 
            'assignees:id,name,avatar',
            'labels:id,name,color',
            'timeLogs:id,task_id,user_id,start_time,end_time,duration_minutes',
            'linkedFrom:id,from_project_id,to_project_id,relation_type',
            'linkedFrom.fromProject:id,title,completed_at,workspace_column_id',
            'linkedFrom.fromProject.workspaceColumn:id,type',
            'userReads' => function($q) {
                $q->where('user_id', auth()->id())->select('last_read_at');
            }
        ])->withCount(['comments', 'attachments', 'urls']);

        if ($this->viewMode === 'table' && in_array($this->tableSortField, ['title', 'priority', 'due_date', 'position'], true)) {
            $query->orderBy($this->tableSortField, $this->tableSortDirection);
        } else {
            $query->orderBy('position', 'asc');
        }

        if (!$this->isAdminOrLeader) {
            $query->whereHas('workspaceColumn', function ($q) {
                $q->where('is_hidden', false)
                    ->where(function ($p) {
                        $p->whereNull('parent_id')
                            ->orWhereHas('parent', fn ($pp) => $pp->where('is_hidden', false));
                    });
            });
        }

        // Non-admin/manager members only see tasks assigned to themselves
        // Observers see all tasks but cannot edit them (handled in UI)
        if (!$this->isAdminOrLeader && !$this->isObserver) {
            $query->whereHas('assignees', fn($q) => $q->where('user_id', auth()->id()));
        }

        $term = trim($this->search);
        if ($term !== '') {
            $escaped = addcslashes($term, '%_');
            $query->where(function ($q) use ($escaped) {
                $q->where('title', 'like', "%{$escaped}%")
                    ->orWhere('platform', 'like', "%{$escaped}%");
            });
        }

        if ($this->isAdminOrLeader || $this->isObserver) {
            if ($this->filterAssignee === 'me') {
                $query->whereHas('assignees', fn ($q) => $q->where('user_id', auth()->id()));
            } elseif ($this->filterAssignee !== '') {
                $assigneeId = (int) $this->filterAssignee;
                $query->whereHas('assignees', fn ($q) => $q->where('user_id', $assigneeId));
            }
        }

        if ($this->filterPriority !== '') {
            $pFilter = $this->filterPriority;
            if ($pFilter === 'normal') {
                $query->whereIn('priority', ['normal', 'medium']);
            } else {
                $query->where('priority', $pFilter);
            }
        }

        if ($this->filterLabel !== '') {
            $labelId = (int) $this->filterLabel;
            $query->whereHas('labels', fn ($q) => $q->where('task_labels.id', $labelId));
        }

        if ($this->filterDue === 'overdue') {
            $query->whereNull('completed_at')->whereNotNull('due_date')->whereDate('due_date', '<', Carbon::today());
        } elseif ($this->filterDue === 'today') {
            $query->whereNull('completed_at')->whereDate('due_date', Carbon::today());
        } elseif ($this->filterDue === 'week') {
            $query->whereNull('completed_at')->whereBetween('due_date', [Carbon::today(), Carbon::today()->addDays(7)]);
        } elseif ($this->filterDue === 'none') {
            $query->whereNull('due_date');
        }

        $this->projects = $query->get()->toArray();
    }

    private function recordActivity($projectId, $description) {
        TaskActivity::create([
            'task_id' => $projectId,
            'user_id' => auth()->id(),
            'action' => 'update',
            'description' => $description,
        ]);
    }

    public function showAddTask($status) {
        if (!$this->isAdminOrLeader) return;
        if (!$this->workspace->columns()->where('id', $status)->exists()) return;
        $this->addingTaskToColumn = $status;
        $this->newTaskTitle = '';
    }

    public function cancelAddTask() {
        $this->addingTaskToColumn = null;
        $this->newTaskTitle = '';
    }

    public function addTask() {
        if (!$this->isAdminOrLeader) return;
        $title = trim($this->newTaskTitle);
        if ($title === '' || !$this->addingTaskToColumn) return;
        $targetCol = $this->workspace->columns()->find($this->addingTaskToColumn);
        if (!$targetCol) return;

        $maxPosition = collect($this->projects)
            ->where('workspace_column_id', $this->addingTaskToColumn)
            ->max('position');
            
        $maxPosition = $maxPosition ?? -1;

        $project = Task::create([
            'title' => $title,
            'workspace_column_id' => $this->addingTaskToColumn,
            'workspace_id' => $this->workspace->id,
            'position' => $maxPosition + 1,
            'platform' => 'General',
            'priority' => 'normal',
            'completed_at' => $targetCol->type === 'done' ? now() : null,
        ]);

        $this->recordActivity($project->id, 'Membuat tugas baru');

        $this->addingTaskToColumn = null;
        $this->newTaskTitle = '';
        $this->loadProjects();
        WorkspaceTaskUpdated::safeDispatch($this->workspace->id, 'task_added', [
            'task_id' => $project->id,
            'assignee_ids' => [],
            'user' => auth()->user()->name,
            'user_avatar' => auth()->user()->avatar ? \Illuminate\Support\Facades\Storage::url(auth()->user()->avatar) : null,
            'message' => 'Membuat tugas baru "' . $title . '"'
        ]);
    }

    private function normalizeColumnColor(?string $color): string
    {
        $allowedNames = ['slate', 'gray', 'zinc', 'red', 'orange', 'amber', 'green', 'emerald', 'teal', 'cyan', 'blue', 'indigo', 'violet', 'purple', 'pink', 'rose'];
        $color = trim((string) $color);
        if (in_array($color, $allowedNames, true) || ImageUploadHelper::isValidHexColor($color)) {
            return $color;
        }

        return 'gray';
    }

    public function addNewColumn() {
        if (!$this->isAdminOrLeader) return;
        if (empty(trim($this->newColumnTitle))) return;
        
        $maxPosition = $this->workspace->columns()->max('position') ?? -1;
        
        $this->workspace->columns()->create([
            'title' => trim($this->newColumnTitle),
            'color' => $this->normalizeColumnColor($this->newColumnColor),
            'position' => $maxPosition + 1,
        ]);
        
        $this->newColumnTitle = '';
        $this->newColumnColor = 'gray';
        $this->isAddingColumn = false;
        
        $this->loadColumns();
        $this->dispatch('kanban-reinit');
        $this->dispatch('close-add-column-modal');
        WorkspaceTaskUpdated::safeDispatch($this->workspace->id, 'column_added', [
            'user' => auth()->user()->name,
            'user_avatar' => auth()->user()->avatar ? \Illuminate\Support\Facades\Storage::url(auth()->user()->avatar) : null,
            'message' => 'Menambahkan kolom baru'
        ]);
    }
    
    public function showAddSubColumnForm($parentId) {
        if (!$this->isAdminOrLeader) return;
        if (!$this->workspace->columns()->where('id', $parentId)->exists()) return;
        $this->addingSubColumnToParent = $parentId;
        $this->newSubColumnTitle = '';
    }
    
    public function cancelAddSubColumn() {
        $this->addingSubColumnToParent = null;
        $this->newSubColumnTitle = '';
    }

    private function getColumnDepth($columnId): int
    {
        $cols = $this->workspace->columns()->get(['id', 'parent_id'])->keyBy('id');
        $depth = 0;
        $curr = $columnId;
        $visited = [];
        while ($curr && isset($cols[$curr]) && !isset($visited[$curr])) {
            $visited[$curr] = true;
            $depth++;
            $curr = $cols[$curr]->parent_id;
        }

        return $depth;
    }

    private function getColumnSubtreeDepth($columnId, $colsByParent): int
    {
        $children = $colsByParent[$columnId] ?? [];
        if (empty($children)) {
            return 1;
        }
        $max = 1;
        foreach ($children as $child) {
            $max = max($max, 1 + $this->getColumnSubtreeDepth($child->id, $colsByParent));
        }

        return $max;
    }

    private function collectDescendantColumnIds($columnId): array
    {
        $all = $this->workspace->columns()->get(['id', 'parent_id']);
        $byParent = $all->groupBy('parent_id');
        $ids = [$columnId];
        $queue = [$columnId];

        while (!empty($queue)) {
            $current = array_shift($queue);
            foreach ($byParent[$current] ?? [] as $child) {
                $ids[] = $child->id;
                $queue[] = $child->id;
            }
        }

        return $ids;
    }
    
    public function addSubColumn() {
        if (!$this->isAdminOrLeader || !$this->addingSubColumnToParent) return;
        if (!$this->workspace->columns()->where('id', $this->addingSubColumnToParent)->exists()) return;
        
        $title = trim($this->newSubColumnTitle);
        if (empty($title)) return;

        if ($this->getColumnDepth($this->addingSubColumnToParent) >= 3) {
            \Flux::toast('Maksimal 3 level grup kolom.', variant: 'danger');
            return;
        }
        
        $maxPosition = $this->workspace->columns()->where('parent_id', $this->addingSubColumnToParent)->max('position') ?? -1;
        
        $newSubCol = $this->workspace->columns()->create([
            'title' => $title,
            'color' => 'gray',
            'position' => $maxPosition + 1,
            'parent_id' => $this->addingSubColumnToParent
        ]);

        // If parent column held tasks previously, move them into the new sub-column so they don't vanish
        Task::where('workspace_id', $this->workspace->id)
            ->where('workspace_column_id', $this->addingSubColumnToParent)
            ->update(['workspace_column_id' => $newSubCol->id]);
        
        $this->addingSubColumnToParent = null;
        $this->newSubColumnTitle = '';
        $this->loadColumns();
        $this->loadProjects();
        $this->dispatch('kanban-reinit');
    }
    
    public function makeColumnGroup($columnId) {
        if (!$this->isAdminOrLeader) return;
        if (!$this->workspace->columns()->where('id', $columnId)->exists()) return;
        if ($this->getColumnDepth($columnId) >= 3) {
            \Flux::toast('Maksimal 3 level grup kolom.', variant: 'danger');
            return;
        }
        
        $newSubCol = $this->workspace->columns()->create([
            'title' => 'Sub Kolom',
            'color' => 'gray',
            'position' => 0,
            'parent_id' => $columnId
        ]);

        Task::where('workspace_id', $this->workspace->id)
            ->where('workspace_column_id', $columnId)
            ->update(['workspace_column_id' => $newSubCol->id]);
        
        $this->loadColumns();
        $this->loadProjects();
        $this->dispatch('kanban-reinit');
    }
    
    public function editColumn($columnId) {
        if (!$this->isAdminOrLeader) return;
        
        $col = collect($this->columns)->firstWhere('id', (int)$columnId)
            ?? collect($this->columns)->firstWhere('id', $columnId);
        if ($col) {
            $this->editingColumnId = $columnId;
            $this->editingColumnTitle = $col['title'];
            $this->editingColumnColor = $col['color'] ?? 'gray';
            $this->editingColumnType = $col['type'] ?? 'normal';
            $this->editingColumnIsHidden = (bool)($col['is_hidden'] ?? false);
            $this->editingColumnWipLimit = $col['wip_limit'] ?? '';
            $this->dispatch('open-edit-column-modal');
        }
    }
    
    public function updateColumn() {
        if (!$this->isAdminOrLeader || !$this->editingColumnId) return;
        $allowedTypes = ['normal', 'backlog', 'review', 'done', 'arsip'];
        $type = in_array($this->editingColumnType, $allowedTypes, true) ? $this->editingColumnType : 'normal';
        $wipLimit = ($this->editingColumnWipLimit === '' || $this->editingColumnWipLimit === null)
            ? null
            : max(1, (int) $this->editingColumnWipLimit);
        
        $this->workspace->columns()->where('id', $this->editingColumnId)->update([
            'title' => trim($this->editingColumnTitle) ?: 'Kolom',
            'color' => $this->normalizeColumnColor($this->editingColumnColor),
            'type' => $type,
            'is_hidden' => $this->editingColumnIsHidden,
            'wip_limit' => $wipLimit,
        ]);
        
        $this->loadColumns();
        $this->dispatch('close-edit-column-modal');
    }
    
    public function deleteColumn($columnId) {
        if (!$this->isAdminOrLeader) return;
        if (!$this->workspace->columns()->where('id', $columnId)->exists()) return;

        $this->fallbackColumnId = null;
        $deletedColumnIds = $this->collectDescendantColumnIds($columnId);
        
        $count = Task::where('workspace_id', $this->workspace->id)
            ->whereIn('workspace_column_id', $deletedColumnIds)
            ->count();
        
        if ($count > 0) {
            $this->columnToDeleteId = $columnId;
            $this->tasksCountToMove = $count;
            // Set default fallback to first available leaf column
            $available = collect($this->columns)->whereNotIn('id', $deletedColumnIds);
            foreach ($available->sortBy('position') as $col) {
                if ($available->where('parent_id', $col['id'])->count() == 0) {
                    $this->fallbackColumnId = $col['id'];
                    break;
                }
            }
            $this->dispatch('open-delete-column-modal');
        } else {
            // Delete directly
            $this->workspace->columns()->whereIn('id', $deletedColumnIds)->delete();
            $this->loadColumns();
            $this->loadProjects();
            $this->dispatch('kanban-reinit');
        }
    }
    
    public function confirmDeleteColumn() {
        if (!$this->isAdminOrLeader || !$this->columnToDeleteId) return;
        if (!$this->workspace->columns()->where('id', $this->columnToDeleteId)->exists()) return;
        
        $deletedColumnIds = $this->collectDescendantColumnIds($this->columnToDeleteId);
        
        if ($this->fallbackColumnId && !in_array($this->fallbackColumnId, $deletedColumnIds) && $this->workspace->columns()->where('id', $this->fallbackColumnId)->exists()) {
            // Move tasks to fallback column
            $maxPosition = Task::where('workspace_id', $this->workspace->id)->where('workspace_column_id', $this->fallbackColumnId)->max('position') ?? -1;
            $tasks = Task::where('workspace_id', $this->workspace->id)->whereIn('workspace_column_id', $deletedColumnIds)->orderBy('position')->get();
            
            foreach ($tasks as $task) {
                $maxPosition++;
                $task->update([
                    'workspace_column_id' => $this->fallbackColumnId,
                    'position' => $maxPosition
                ]);
            }
        } else {
            \Flux::toast('Tidak ada kolom tujuan yang tersedia. Task tidak dihapus; buat kolom baru terlebih dahulu.', variant: 'danger');
            $this->dispatch('close-delete-column-modal');
            return;
        }
        
        $this->workspace->columns()->whereIn('id', $deletedColumnIds)->delete();
        $this->loadColumns();
        $this->loadProjects();
        $this->dispatch('close-delete-column-modal');
        $this->columnToDeleteId = null;
        $this->fallbackColumnId = null;
        $this->dispatch('kanban-reinit');
    }
    
    public function moveColumnAndReorder($columnId, $newParentId, $orderedIds): bool {
        if (!$this->isAdminOrLeader) return false;
        if (!$this->workspace->columns()->where('id', $columnId)->exists()) return false;
        
        $newParentId = empty($newParentId) ? null : $newParentId;
        if ((string)$newParentId === (string)$columnId) return false; // Prevent setting itself as parent

        if ($newParentId !== null) {
            if (!$this->workspace->columns()->where('id', $newParentId)->exists()) return false;
            $descendants = $this->collectDescendantColumnIds($columnId);
            if (in_array((int)$newParentId, array_map('intval', $descendants), true)) {
                $this->loadColumns();
                return false;
            }
            $allCols = $this->workspace->columns()->get(['id', 'parent_id']);
            $byParent = $allCols->groupBy('parent_id');
            $parentDepth = $this->getColumnDepth($newParentId);
            $subtreeDepth = $this->getColumnSubtreeDepth($columnId, $byParent);
            if ($parentDepth + $subtreeDepth > 3) {
                \Flux::toast('Maksimal 3 level grup kolom.', variant: 'danger');
                $this->loadColumns();
                return false;
            }
        }
        
        $this->workspace->columns()->where('id', $columnId)->update(['parent_id' => $newParentId]);
        
        foreach ($orderedIds as $index => $id) {
            $this->workspace->columns()->where('id', $id)->update(['position' => $index]);
        }
        
        $this->loadColumns();
        $this->dispatch('kanban-reinit');
        $this->dispatch('close-add-column-modal');

        return true;
    }

    // --- Member Management Methods ---
    
    public function updatedSearchUserQuery() {
        if (!$this->isAdminOrLeader) {
            $this->searchResults = [];
            return;
        }

        $existingUserIds = $this->workspace->users->pluck('id')->toArray();

        $query = User::whereNotIn('id', $existingUserIds);

        if (trim($this->searchUserQuery) !== '') {
            $escaped = addcslashes(trim($this->searchUserQuery), '%_');
            $query->where(function($q) use ($escaped) {
                $q->where('name', 'like', '%' . $escaped . '%')
                  ->orWhere('email', 'like', '%' . $escaped . '%');
            });
        }

        $this->searchResults = $query->take(10)->get(['id', 'name', 'email'])->toArray();
    }

    public function addMember($userId) {
        if (!$this->isAdminOrLeader) return;

        if (!$this->workspace->users()->where('user_id', $userId)->exists()) {
            $this->workspace->users()->attach($userId, ['role' => 'member']);
            $targetUser = User::find($userId);
            if ($targetUser && (int) $targetUser->id !== (int) auth()->id()) {
                WorkspaceNotificationService::send(
                    $targetUser,
                    new WorkspaceMembershipNotification($this->workspace, auth()->user(), 'member', true)
                );
            }
        }
        $this->searchUserQuery = '';
        $this->searchResults = [];
        $this->loadMembers();
    }

    private function canManageAdminMembers(): bool
    {
        $user = auth()->user();
        if (!$user) return false;
        if ($this->workspace->owner_id === $user->id || $user->hasRole('Super Admin')) {
            return true;
        }
        $myRole = $this->workspace->users()->where('user_id', $user->id)->first()?->pivot?->role;

        return $myRole === 'admin';
    }

    public function removeMember($userId) {
        if (!$this->isAdminOrLeader) return;

        // Cannot remove the owner
        if ($this->workspace->owner_id == $userId) return;

        $targetRole = $this->workspace->users()->where('user_id', $userId)->first()?->pivot?->role;
        if ($targetRole === 'admin' && !$this->canManageAdminMembers()) return;

        $this->workspace->users()->detach($userId);
        $this->loadMembers();
    }

    public function updateRole($userId, $newRole) {
        if (!$this->isAdminOrLeader) return;
        if (!in_array($newRole, ['admin', 'leader', 'pengawas', 'member'], true)) return;

        if ($this->workspace->owner_id == $userId) return; // Owner is always admin

        $targetRole = $this->workspace->users()->where('user_id', $userId)->first()?->pivot?->role;
        if (($targetRole === 'admin' || $newRole === 'admin') && !$this->canManageAdminMembers()) return;

        $this->workspace->users()->updateExistingPivot($userId, ['role' => $newRole]);
        $targetUser = User::find($userId);
        if ($targetUser && (int) $targetUser->id !== (int) auth()->id()) {
            WorkspaceNotificationService::send(
                $targetUser,
                new WorkspaceMembershipNotification($this->workspace, auth()->user(), $newRole, false)
            );
        }
        $this->loadMembers();
    }
    // --------------------------------

    private function canMoveTask($project, $newStatusId) {
        if ((int)$project->workspace_id !== (int)$this->workspace->id) return false;
        if ($this->isObserver) return false;

        $newColumn = collect($this->columns)->firstWhere('id', (int)$newStatusId);
        if (!$newColumn) return false;

        $isParentGroup = collect($this->columns)->where('parent_id', $newColumn['id'])->isNotEmpty();
        if ($isParentGroup) return false;

        if ($this->isAdminOrLeader) return true;

        if ($newColumn['is_hidden'] ?? false) return false;

        if (!$project->assignees()->where('user_id', auth()->id())->exists()) return false;

        $oldColumn = collect($this->columns)->firstWhere('id', $project->workspace_column_id);

        $oldType = $oldColumn['type'] ?? 'normal';
        $newType = $newColumn['type'] ?? 'normal';

        // Members cannot move out of or reorder inside Backlog, Review, Done, or Arsip
        if (in_array($oldType, ['backlog', 'review', 'done', 'arsip'], true)) {
            return false;
        }

        // Members cannot move INTO Backlog, Done, or Arsip
        if (in_array($newType, ['backlog', 'done', 'arsip'], true) && (int)$project->workspace_column_id !== (int)$newStatusId) {
            return false;
        }

        return true;
    }

    private function checkWipLimitWarning(array $targetColumn, int $newColumnId, int $movingCount = 1): void
    {
        $wipLimit = isset($targetColumn['wip_limit']) && $targetColumn['wip_limit'] > 0 ? (int) $targetColumn['wip_limit'] : null;
        if ($wipLimit === null) {
            return;
        }
        $currentCount = Task::where('workspace_id', $this->workspace->id)
            ->where('workspace_column_id', $newColumnId)
            ->count();
        if ($currentCount > $wipLimit) {
            \Flux::toast("Peringatan WIP Limit: kolom '{$targetColumn['title']}' kini berisi {$currentCount}/{$wipLimit} task.", variant: 'warning');
        }
    }

    public function reorder($orderedIds, $newStatus) {
        $targetColumn = collect($this->columns)->firstWhere('id', (int)$newStatus);
        if (!$targetColumn) {
            $this->loadProjects();
            return;
        }

        $columnTitle = $targetColumn['title'] ?? $newStatus;
        $isDoneColumn = ($targetColumn['type'] ?? 'normal') === 'done';
        $movedTaskId = null;
        $movedAssigneeIds = [];
        $hasMovedIntoColumn = false;
        $hadBlockedMove = false;

        foreach ($orderedIds as $index => $id) {
            $project = Task::where('workspace_id', $this->workspace->id)->find($id);
            if ($project) {
                if (!$this->canMoveTask($project, $newStatus)) {
                    \Flux::toast('Anda tidak memiliki izin memindahkan task ini.', variant: 'danger');
                    $hadBlockedMove = true;
                    continue;
                }
                $isNewColumn = (int)$project->workspace_column_id !== (int)$newStatus;
                if ($isNewColumn) {
                    $this->recordActivity($id, 'Memindahkan tugas ke kolom ' . $columnTitle);
                    $movedTaskId = $project->id;
                    $movedAssigneeIds = $project->assignees()->pluck('users.id')->toArray();
                    $hasMovedIntoColumn = true;
                }

                $updateData = [
                    'workspace_column_id' => (int)$newStatus,
                    'position' => $index,
                ];
                
                if ($isNewColumn) {
                    $updateData['last_significant_update_at'] = now();
                    $updateData['completed_at'] = $isDoneColumn ? now() : null;
                }
                
                $project->update($updateData);
                
                if ($isNewColumn) {
                    $project->recalculateLinkedKeyResults();
                    $project->userReads()->syncWithoutDetaching([auth()->id() => ['last_read_at' => now()]]);
                }
            }
        }
        if ($hasMovedIntoColumn) {
            $this->checkWipLimitWarning($targetColumn, (int) $newStatus);
        }
        $this->loadProjects();
        if ($hadBlockedMove) {
            $this->dispatch('kanban-reinit');
        }
        WorkspaceTaskUpdated::safeDispatch($this->workspace->id, 'task_reordered', [
            'task_id' => $movedTaskId,
            'assignee_ids' => $movedAssigneeIds,
            'user' => auth()->user()->name,
            'user_avatar' => auth()->user()->avatar ? \Illuminate\Support\Facades\Storage::url(auth()->user()->avatar) : null,
            'message' => 'Mengurutkan ulang kartu tugas'
        ]);
    }

    public function move($projectId, $newStatus) {
        $targetColumn = collect($this->columns)->firstWhere('id', (int)$newStatus);
        if (!$targetColumn) {
            $this->loadProjects();
            return;
        }

        $columnTitle = $targetColumn['title'] ?? $newStatus;
        $isDoneColumn = ($targetColumn['type'] ?? 'normal') === 'done';
        $project = Task::where('workspace_id', $this->workspace->id)->find($projectId);
        $assigneeIds = [];

        if ($project && (int)$project->workspace_column_id !== (int)$newStatus) {
            if (!$this->canMoveTask($project, $newStatus)) {
                \Flux::toast('Anda tidak memiliki izin memindahkan task ini.', variant: 'danger');
                $this->loadProjects();
                $this->dispatch('kanban-reinit');
                return;
            }
            $this->recordActivity($projectId, 'Memindahkan tugas ke kolom ' . $columnTitle);
            $project->update([
                'workspace_column_id' => (int)$newStatus,
                'last_significant_update_at' => now(),
                'completed_at' => $isDoneColumn ? now() : null,
            ]);
            $project->recalculateLinkedKeyResults();
            $project->userReads()->syncWithoutDetaching([auth()->id() => ['last_read_at' => now()]]);
            $assigneeIds = $project->assignees()->pluck('users.id')->toArray();
            $this->checkWipLimitWarning($targetColumn, (int) $newStatus);
        }
        
        $this->loadProjects();
        WorkspaceTaskUpdated::safeDispatch($this->workspace->id, 'task_moved', [
            'task_id' => $projectId,
            'assignee_ids' => $assigneeIds,
            'user' => auth()->user()->name,
            'user_avatar' => auth()->user()->avatar ? \Illuminate\Support\Facades\Storage::url(auth()->user()->avatar) : null,
            'message' => 'Memindahkan tugas ke kolom lain'
        ]);
        
        if ($this->selectedProject && $this->selectedProject['id'] == $projectId) {
            $this->selectedProject = collect($this->projects)->firstWhere('id', $projectId);
        }
    }

    public function openAnalyticsModal(): void
    {
        if (!$this->isAdminOrLeader) {
            return;
        }
        $this->showTrashModal = false;
        $this->showAnalyticsModal = true;
    }

    public function openTrashModal(): void
    {
        if (!$this->isAdminOrLeader) {
            return;
        }
        $this->showAnalyticsModal = false;
        $this->showTrashModal = true;
    }

    #[Computed]
    public function trashedTasks()
    {
        if (!$this->isAdminOrLeader) {
            return collect();
        }
        return Task::onlyTrashed()
            ->where('workspace_id', $this->workspace->id)
            ->orderByDesc('deleted_at')
            ->get();
    }

    public function restoreTask(int $taskId): void
    {
        if (!$this->isAdminOrLeader) return;
        $task = Task::onlyTrashed()->where('workspace_id', $this->workspace->id)->find($taskId);
        if (!$task) return;

        $task->restore();
        $task->recalculateLinkedKeyResults();
        $this->recordActivity($task->id, 'Memulihkan tugas dari Trash');
        $this->loadProjects();
        $this->dispatch('kanban-reinit');
        \Flux::toast('Tugas dipulihkan.', variant: 'success');
    }

    public function forceDeleteTask(int $taskId): void
    {
        if (!$this->isAdminOrLeader) return;
        $task = Task::onlyTrashed()->where('workspace_id', $this->workspace->id)->find($taskId);
        if (!$task) return;

        $task->forceDelete();
        \Flux::toast('Tugas dihapus permanen.', variant: 'warning');
    }

    #[Computed]
    public function workspaceAnalytics(): array
    {
        if (!$this->isAdminOrLeader) {
            return [
                'total_count' => 0,
                'done_count' => 0,
                'on_time_rate' => 0.0,
                'avg_cycle_days' => 0.0,
                'overdue_count' => 0,
                'by_column' => [],
                'member_workload' => [],
                'time_by_stage' => [],
            ];
        }
        $tasks = $this->workspace->tasks()->with(['assignees:id,name', 'timeLogs', 'workspaceColumn:id,title,type'])->get();
        $total = $tasks->count();
        $doneTasks = $tasks->filter(fn ($t) => $t->completed_at !== null || ($t->workspaceColumn?->type === 'done'));
        $doneCount = $doneTasks->count();

        $withDueAndDone = $doneTasks->filter(fn ($t) => $t->due_date !== null && $t->completed_at !== null);
        $onTimeCount = $withDueAndDone->filter(fn ($t) => $t->completed_at->startOfDay()->lte($t->due_date->endOfDay()))->count();
        $onTimeRate = $withDueAndDone->isNotEmpty() ? round(($onTimeCount / $withDueAndDone->count()) * 100, 1) : 100.0;

        $cycleTasks = $doneTasks->filter(fn ($t) => $t->completed_at !== null && $t->created_at !== null);
        $avgCycleDays = $cycleTasks->isNotEmpty()
            ? round($cycleTasks->avg(fn ($t) => max(0, $t->created_at->diffInHours($t->completed_at)) / 24), 1)
            : 0.0;

        $overdueCount = $tasks->filter(function ($t) {
            if ($t->completed_at !== null) return false;
            if (in_array($t->workspaceColumn?->type, ['done', 'arsip'], true)) return false;
            return $t->due_date !== null && $t->due_date->endOfDay()->isPast();
        })->count();

        $byColumn = collect($this->columns)
            ->filter(fn ($c) => collect($this->columns)->where('parent_id', $c['id'])->isEmpty())
            ->map(fn ($c) => [
                'title' => $c['title'],
                'count' => $tasks->where('workspace_column_id', $c['id'])->count(),
            ])->values()->all();

        $members = $this->workspace->users;
        $memberWorkload = $members->map(function ($m) use ($tasks) {
            $assigned = $tasks->filter(fn ($t) => $t->assignees->contains('id', $m->id));
            $done = $assigned->filter(fn ($t) => $t->completed_at !== null || ($t->workspaceColumn?->type === 'done'))->count();
            $logged = (int) $tasks->flatMap->timeLogs->where('user_id', $m->id)->sum('duration_minutes');
            return [
                'name' => $m->name,
                'active_tasks' => $assigned->count() - $done,
                'done_tasks' => $done,
                'logged_minutes' => $logged,
            ];
        })->values()->all();

        $timeByStage = $tasks->flatMap->timeLogs
            ->whereNotNull('end_time')
            ->groupBy(fn ($log) => trim((string) ($log->description ?: 'Umum')))
            ->map(fn ($group, $stage) => [
                'stage' => $stage,
                'minutes' => (int) $group->sum('duration_minutes'),
            ])
            ->sortByDesc('minutes')
            ->values()
            ->all();

        return [
            'total_count' => $total,
            'done_count' => $doneCount,
            'on_time_rate' => $onTimeRate,
            'avg_cycle_days' => $avgCycleDays,
            'overdue_count' => $overdueCount,
            'by_column' => $byColumn,
            'member_workload' => $memberWorkload,
            'time_by_stage' => $timeByStage,
        ];
    }

    public function exportTasksCsv()
    {
        abort_unless($this->isAdminOrLeader, 403);
        $tasks = $this->workspace->tasks()->with(['workspaceColumn:id,title', 'assignees:id,name', 'timeLogs'])->orderBy('position')->get();
        $filename = \Illuminate\Support\Str::slug($this->workspace->name ?: 'workspace') . '-tasks-' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($tasks) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Judul', 'Kolom', 'Prioritas', 'Platform', 'Assignees', 'Start Date', 'Due Date', 'Completed At', 'Budget', 'Time Logged (Menit)']);
            foreach ($tasks as $t) {
                fputcsv($handle, [
                    $t->id,
                    $t->title,
                    $t->workspaceColumn?->title ?? '-',
                    Task::normalizePriority($t->priority),
                    $t->platform ?? '-',
                    $t->assignees->pluck('name')->implode(', '),
                    $t->start_date?->format('Y-m-d') ?? '',
                    $t->due_date?->format('Y-m-d') ?? '',
                    $t->completed_at?->format('Y-m-d H:i') ?? '',
                    $t->budget ?? '',
                    (int) $t->timeLogs->sum('duration_minutes'),
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

};
?>

<div
    class="h-full flex flex-col flex-1 relative bg-slate-50 dark:bg-zinc-900 overflow-hidden"
    x-data="{ bgOpacity: localStorage.getItem('board_bgOpacity') !== null ? Number(localStorage.getItem('board_bgOpacity')) : 15, showWorkspaceEditor: false }"
    @bg-opacity-changed.window="
        bgOpacity = Number($event.detail); 
        localStorage.setItem('board_bgOpacity', bgOpacity);
        if (document.getElementById('board-background-layer')) {
            document.getElementById('board-background-layer').style.opacity = bgOpacity / 100;
        }
    "
    x-on:open-edit-column-modal.window="$nextTick(() => $flux.modal('edit-column').show())"
>
    <style>
        @keyframes corner-wave {
            0% { transform: scale(0); opacity: 0.8; }
            75% { transform: scale(25); opacity: 0; }
            100% { transform: scale(25); opacity: 0; }
        }
        .animate-card-wave::after {
            content: '';
            position: absolute;
            top: -30px;
            right: -30px;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(14,165,233,0.5) 0%, rgba(14,165,233,0.15) 50%, transparent 90%);
            animation: corner-wave 4.5s infinite cubic-bezier(0.2, 0.8, 0.2, 1);
            pointer-events: none;
        }
        .dark .animate-card-wave::after {
            background: radial-gradient(circle, rgba(14,165,233,0.6) 0%, rgba(14,165,233,0.2) 50%, transparent 90%);
        }
        @keyframes card-shake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-3px) rotate(-1deg); }
            20%, 40%, 60%, 80% { transform: translateX(3px) rotate(1deg); }
        }
        .animate-card-shake {
            animation: card-shake 0.7s cubic-bezier(0.36, 0.07, 0.19, 0.97) 1;
        }
    </style>

    {{-- Background Layer --}}
    <div id="board-background-layer" class="absolute inset-0 z-0 pointer-events-none transition-opacity duration-300" :style="`opacity: ${bgOpacity / 100}`">
        @if($workspace->cover_image)
            <img src="{{ \Illuminate\Support\Facades\Storage::url($workspace->cover_image) }}" class="w-full h-full object-cover" />
            <div class="absolute inset-0 bg-gradient-to-b from-transparent to-white/70 dark:to-zinc-900/70"></div>
        @else
            <div class="absolute inset-0 opacity-[0.2]" style="background-image: radial-gradient(#000 1px, transparent 1px); background-size: 24px 24px;"></div>
            <div class="absolute inset-0 bg-gradient-to-br from-indigo-100 via-white to-blue-100 dark:from-indigo-950/70 dark:via-zinc-900 dark:to-blue-950/70"></div>
        @endif
    </div>

    {{-- Main Content --}}
    <div class="relative z-10 flex flex-col flex-1 h-full">
        <style>
            .kanban-col-container:not(:has(> [data-id])) .empty-state {
                display: flex !important;
            }
        </style>
<x-kanban.board
    component-id="workspace-{{ $workspace->id }}"
    :workspace-id="$workspace->id"
    :view-mode="$viewMode"
    :title="$workspace->name"
    :subtitle="!empty($workspace->description) ? \Illuminate\Support\Str::words(html_entity_decode(strip_tags($workspace->description)), 5) : 'Kelola tugas workspace Anda di sini.'"
    search-placeholder="Cari task...">
    
    <x-slot:leading>
        <flux:button href="{{ route('workspaces.index') }}" wire:navigate variant="subtle" size="sm" icon="arrow-left" class="shrink-0" title="Kembali ke Daftar Workspace" />
    </x-slot:leading>

    <x-slot:search_actions>
        @php
            $popoverFilterCount = ($filterAssignee !== '' && $filterAssignee !== 'me' ? 1 : 0)
                + ($filterPriority !== '' ? 1 : 0)
                + ($filterLabel !== '' ? 1 : 0)
                + ($filterDue !== '' ? 1 : 0);
            $hasAnyBoardFilter = $search !== '' || $filterAssignee !== '' || $filterPriority !== '' || $filterLabel !== '' || $filterDue !== '';
            $viewModesMeta = [
                'kanban' => ['label' => 'Kanban', 'icon' => 'view-columns', 'next' => 'Tabel'],
                'table' => ['label' => 'Tabel', 'icon' => 'table-cells', 'next' => 'Kalender'],
                'calendar' => ['label' => 'Kalender', 'icon' => 'calendar-days', 'next' => 'Timeline'],
                'timeline' => ['label' => 'Timeline', 'icon' => 'bars-3-bottom-left', 'next' => 'Kanban'],
            ];
            $currViewMeta = $viewModesMeta[$viewMode] ?? $viewModesMeta['kanban'];
        @endphp

        {{-- Single Cycle View Switcher --}}
        <button type="button"
                wire:click="cycleViewMode"
                title="Tampilan: {{ $currViewMeta['label'] }} (Klik untuk ganti ke {{ $currViewMeta['next'] }})"
                class="inline-flex items-center gap-1.5 h-8 px-2.5 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-xs font-semibold text-zinc-700 dark:text-zinc-200 transition-all cursor-pointer shrink-0">
            <flux:icon :name="$currViewMeta['icon']" class="w-3.5 h-3.5 text-indigo-500" />
            <span class="hidden sm:inline">{{ $currViewMeta['label'] }}</span>
            <flux:icon.arrows-right-left class="w-3 h-3 text-zinc-400 hidden lg:inline" />
        </button>

        {{-- Quick Toggle: Tugas Saya (Leader/Admin/Observer only) --}}
        @if($isAdminOrLeader || $isObserver)
        <button type="button"
                wire:click="$set('filterAssignee', '{{ $filterAssignee === 'me' ? '' : 'me' }}')"
                title="Filter Tugas Saya"
                class="inline-flex items-center gap-1.5 h-8 px-2.5 rounded-lg border text-xs font-semibold transition-all cursor-pointer shrink-0 {{ $filterAssignee === 'me' ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border-indigo-300 dark:border-indigo-700 shadow-xs' : 'bg-white dark:bg-zinc-900 text-zinc-600 dark:text-zinc-300 border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800' }}">
            <flux:icon.user class="w-3.5 h-3.5" />
            <span class="hidden xl:inline">Tugas Saya</span>
        </button>
        @endif

        {{-- Filter Popover (Assignee, Prioritas, Label, Deadline) --}}
        <div class="relative" x-data="{ openFilterPopover: false }" @click.outside="openFilterPopover = false" @keydown.escape.window="openFilterPopover = false">
            <button type="button"
                    @click="openFilterPopover = !openFilterPopover"
                    title="Filter Tugas"
                    class="inline-flex items-center gap-1.5 h-8 px-2.5 rounded-lg border text-xs font-semibold transition-all cursor-pointer shrink-0 {{ $popoverFilterCount > 0 ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border-indigo-300 dark:border-indigo-700 shadow-xs' : 'bg-white dark:bg-zinc-900 text-zinc-600 dark:text-zinc-300 border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800' }}">
                <flux:icon.funnel class="w-3.5 h-3.5" />
                <span class="hidden sm:inline">Filter</span>
                @if($popoverFilterCount > 0)
                    <span class="inline-flex items-center justify-center min-w-[16px] h-4 px-1 rounded-full text-[10px] font-bold bg-indigo-600 text-white tabular-nums">{{ $popoverFilterCount }}</span>
                @endif
            </button>

            <div x-show="openFilterPopover"
                 x-transition.opacity
                 x-cloak
                 class="absolute -left-24 sm:left-0 top-full mt-2 w-[min(19rem,calc(100vw-1.5rem))] sm:w-80 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 rounded-xl shadow-xl p-3.5 z-[9999] space-y-3">
                <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800 pb-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Filter Tugas</span>
                    @if($hasAnyBoardFilter)
                        <button type="button" wire:click="resetFilters" @click="openFilterPopover = false" class="text-[11px] font-semibold text-rose-600 hover:text-rose-700 dark:text-rose-400 cursor-pointer">
                            Reset Semua
                        </button>
                    @endif
                </div>

                <div class="space-y-2.5">
                    @if($isAdminOrLeader || $isObserver)
                    <div>
                        <label class="block text-[11px] font-semibold text-zinc-500 dark:text-zinc-400 mb-1">Assignee</label>
                        <select wire:model.live="filterAssignee" class="w-full h-8 text-xs rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 px-2.5 text-zinc-800 dark:text-zinc-200">
                            <option value="">Semua Assignee</option>
                            <option value="me">Tugas Saya</option>
                            @foreach($workspace->users as $wMember)
                                <option value="{{ $wMember->id }}">{{ $wMember->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif

                    <div>
                        <label class="block text-[11px] font-semibold text-zinc-500 dark:text-zinc-400 mb-1">Prioritas</label>
                        <select wire:model.live="filterPriority" class="w-full h-8 text-xs rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 px-2.5 text-zinc-800 dark:text-zinc-200">
                            <option value="">Semua Prioritas</option>
                            <option value="critical">Critical</option>
                            <option value="high">High</option>
                            <option value="normal">Normal</option>
                            <option value="low">Low</option>
                        </select>
                    </div>

                    @if(!empty($availableLabels))
                    <div>
                        <label class="block text-[11px] font-semibold text-zinc-500 dark:text-zinc-400 mb-1">Label</label>
                        <select wire:model.live="filterLabel" class="w-full h-8 text-xs rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 px-2.5 text-zinc-800 dark:text-zinc-200">
                            <option value="">Semua Label</option>
                            @foreach($availableLabels as $lbl)
                                <option value="{{ $lbl['id'] }}">{{ $lbl['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif

                    <div>
                        <label class="block text-[11px] font-semibold text-zinc-500 dark:text-zinc-400 mb-1">Deadline</label>
                        <select wire:model.live="filterDue" class="w-full h-8 text-xs rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 px-2.5 text-zinc-800 dark:text-zinc-200">
                            <option value="">Semua Deadline</option>
                            <option value="overdue">Terlambat</option>
                            <option value="today">Hari Ini</option>
                            <option value="week">7 Hari ke Depan</option>
                            <option value="none">Tanpa Deadline</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>
    </x-slot:search_actions>

    <x-slot:subtitleSuffix>
        <button wire:click="$set('showInfoModal', true)" class="text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300 flex items-center gap-0.5 outline-none font-semibold cursor-pointer">
            <flux:icon.information-circle class="w-3 h-3" />
            <span class="hover:underline underline-offset-2">Panduan</span>
        </button>
    </x-slot:subtitleSuffix>


    {{-- Header Actions: avatars, Members/OKR/KPI --}}
    <x-slot:actions>
        {{-- Avatars (Large desktop only) --}}
        <div class="hidden 2xl:flex -space-x-2 shrink-0">
            @foreach($workspace->users->take(3) as $i => $member)
                <div class="w-7 h-7 rounded-full border-2 border-white dark:border-zinc-900 overflow-hidden"
                     title="{{ $member->name }} ({{ $member->pivot->role }})">
                    @if($member->avatar)
                        <img src="{{ \Illuminate\Support\Facades\Storage::url($member->avatar) }}" class="w-full h-full object-cover">
                    @else
                        <div class="w-full h-full bg-indigo-100 dark:bg-indigo-900/40 flex items-center justify-center text-[11px] font-bold text-indigo-600 dark:text-indigo-300">
                            {{ substr($member->name, 0, 1) }}
                        </div>
                    @endif
                </div>
            @endforeach
            @if($workspace->users->count() > 3)
                <div class="flex w-7 h-7 rounded-full bg-zinc-100 dark:bg-zinc-800 border-2 border-white dark:border-zinc-900 items-center justify-center text-[11px] font-bold text-zinc-600 dark:text-zinc-400">
                    +{{ $workspace->users->count() - 3 }}
                </div>
            @endif
        </div>

        <div class="hidden 2xl:block w-px h-5 bg-zinc-200 dark:bg-zinc-700 mx-0.5"></div>

        {{-- Mobile: compact primary actions + notification bell + overflow menu --}}
        <div class="sm:hidden flex items-center gap-0.5">
            <flux:button wire:click="$set('showMembersModal', true)" variant="subtle" size="sm" icon="users" title="Members" />

            <button type="button"
                    x-data="{ count: {{ auth()->check() ? auth()->user()->unreadNotifications()->count() : 0 }} }"
                    @notifications-updated.window="if ($event.detail && typeof $event.detail.unreadCount === 'number') count = $event.detail.unreadCount;"
                    @click="$dispatch('open-notifications-modal')"
                    title="Notifikasi"
                    aria-label="Notifikasi"
                    class="relative inline-flex items-center justify-center h-8 w-8 rounded-lg text-zinc-500 hover:text-zinc-900 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:bg-zinc-800 transition-colors cursor-pointer"
                    :class="count > 0 ? 'bell-has-unread' : ''">
                <flux:icon.bell class="w-4 h-4" />
                <span x-show="count > 0"
                      x-text="count > 99 ? '99+' : count"
                      x-cloak
                      class="absolute top-0.5 right-0.5 inline-flex items-center justify-center px-1 min-w-[14px] h-3.5 text-[9px] font-bold leading-none rounded-full bg-red-500 text-white tabular-nums"></span>
            </button>

            <div class="relative" x-data="{ showMobileMenu: false }" @click.outside="showMobileMenu = false">
                <flux:button type="button" @click="showMobileMenu = !showMobileMenu" variant="subtle" size="sm" icon="ellipsis-horizontal" title="Menu Lainnya" />
                <div x-show="showMobileMenu" x-transition.opacity x-cloak class="absolute right-0 top-full mt-2 w-56 bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-xl shadow-xl p-2 z-[9999] space-y-1">
                    @if($isAdminOrLeader)
                    <button type="button" @click="$flux.modal('add-column-modal').show(); showMobileMenu = false" class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 rounded-lg transition-colors">
                        <flux:icon.plus-circle class="w-4 h-4 shrink-0" />
                        <span>Tambah Kolom Baru</span>
                    </button>
                    @endif
                    <button type="button" wire:click="$set('showOkrModal', true)" @click="showMobileMenu = false" class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-medium text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-700/70 rounded-lg transition-colors">
                        <flux:icon.flag class="w-4 h-4 text-indigo-500 shrink-0" />
                        <span>OKR</span>
                    </button>
                    <button type="button" wire:click="$set('showKpiModal', true)" @click="showMobileMenu = false" class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-medium text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-700/70 rounded-lg transition-colors">
                        <flux:icon.chart-bar class="w-4 h-4 text-violet-500 shrink-0" />
                        <span>KPI</span>
                    </button>
                    @if($isAdminOrLeader)
                    <button type="button" wire:click="openAnalyticsModal" @click="showMobileMenu = false" class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-medium text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-700/70 rounded-lg transition-colors">
                        <flux:icon.presentation-chart-line class="w-4 h-4 text-emerald-500 shrink-0" />
                        <span>Analitik Workspace</span>
                    </button>
                    <button type="button" wire:click="openTrashModal" @click="showMobileMenu = false" class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-medium text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-700/70 rounded-lg transition-colors">
                        <flux:icon.trash class="w-4 h-4 text-rose-500 shrink-0" />
                        <span>Trash (Tugas Terhapus)</span>
                    </button>
                    @endif
                    <button type="button" wire:click="$set('showInfoModal', true)" @click="showMobileMenu = false" class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-medium text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-700/70 rounded-lg transition-colors">
                        <flux:icon.information-circle class="w-4 h-4 text-indigo-500 shrink-0" />
                        <span>Panduan Workspace</span>
                    </button>
                    <div class="px-3 py-2 border-t border-b border-zinc-100 dark:border-zinc-700/70">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-medium text-zinc-600 dark:text-zinc-300">Opacity Background</span>
                            <span class="text-xs font-bold text-zinc-500" x-text="bgOpacity + '%'"></span>
                        </div>
                        <input type="range" :value="bgOpacity" @input="$dispatch('bg-opacity-changed', $event.target.value)" min="0" max="100" class="w-full accent-indigo-600 cursor-pointer">
                    </div>
                    <button type="button" @click="showHeader = false; showMobileMenu = false" class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-medium text-zinc-600 dark:text-zinc-300 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 rounded-lg transition-colors">
                        <flux:icon.eye-slash class="w-4 h-4 shrink-0" />
                        <span>Sembunyikan Alat</span>
                    </button>
                </div>
            </div>
        </div>
        <div class="hidden sm:flex items-center gap-1">
            <flux:button wire:click="$set('showMembersModal', true)" variant="subtle" size="sm" icon="users" title="Members"><span class="hidden xl:inline">Members</span></flux:button>
            <flux:button variant="subtle" size="sm" icon="flag" wire:click="$set('showOkrModal', true)" title="OKR">OKR</flux:button>
            <flux:button variant="subtle" size="sm" icon="chart-bar" wire:click="$set('showKpiModal', true)" title="KPI">KPI</flux:button>
            @if($isAdminOrLeader)
                <flux:button variant="subtle" size="sm" icon="presentation-chart-line" wire:click="openAnalyticsModal" title="Analitik Workspace"><span class="hidden xl:inline">Analitik</span></flux:button>
                <flux:button variant="subtle" size="sm" icon="trash" wire:click="openTrashModal" title="Trash" />
            @endif

            <div class="relative" x-data="{ showBgSettings: false }" @click.outside="showBgSettings = false">
                <button type="button" @click="showBgSettings = !showBgSettings" class="p-1.5 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800 rounded-md transition-colors" title="Background Settings">
                    <flux:icon.photo class="w-5 h-5" />
                </button>
                <div x-show="showBgSettings" x-transition.opacity style="display: none;" class="absolute right-0 top-full mt-2 w-56 bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-xl shadow-xl p-4 z-[9999]">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">Background Opacity</span>
                        <span class="text-xs font-bold text-zinc-500" x-text="bgOpacity + '%'"></span>
                    </div>
                    <input type="range" :value="bgOpacity" @input="$dispatch('bg-opacity-changed', $event.target.value)" min="0" max="100" class="w-full accent-indigo-600 cursor-pointer">
                </div>
            </div>
        </div>
    </x-slot:actions>

    <x-slot:subbar>
        @if($search !== '' || $filterAssignee !== '' || $filterPriority !== '' || $filterLabel !== '' || $filterDue !== '')
        <div class="flex flex-wrap items-center justify-end gap-1.5 px-3 lg:px-0 py-1.5 mb-1">
            @if($filterAssignee !== '')
                @php
                    $assigneeName = $filterAssignee === 'me'
                        ? 'Tugas Saya'
                        : (collect($workspace->users)->firstWhere('id', (int) $filterAssignee)?->name ?? 'Assignee');
                @endphp
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                    <span>{{ $assigneeName }}</span>
                    <button type="button" wire:click="$set('filterAssignee', '')" class="hover:text-rose-500 cursor-pointer"><flux:icon.x-mark class="w-3 h-3" /></button>
                </span>
            @endif
            @if($filterPriority !== '')
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                    <span>Prioritas: {{ ucfirst($filterPriority) }}</span>
                    <button type="button" wire:click="$set('filterPriority', '')" class="hover:text-rose-500 cursor-pointer"><flux:icon.x-mark class="w-3 h-3" /></button>
                </span>
            @endif
            @if($filterLabel !== '')
                @php
                    $lblName = collect($availableLabels)->firstWhere('id', (int) $filterLabel)['name'] ?? 'Label';
                @endphp
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-purple-50 dark:bg-purple-950/50 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800">
                    <span>Label: {{ $lblName }}</span>
                    <button type="button" wire:click="$set('filterLabel', '')" class="hover:text-rose-500 cursor-pointer"><flux:icon.x-mark class="w-3 h-3" /></button>
                </span>
            @endif
            @if($filterDue !== '')
                @php
                    $dueLabelMap = ['overdue' => 'Terlambat', 'today' => 'Hari Ini', 'week' => '7 Hari', 'none' => 'Tanpa Deadline'];
                @endphp
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800">
                    <span>Deadline: {{ $dueLabelMap[$filterDue] ?? $filterDue }}</span>
                    <button type="button" wire:click="$set('filterDue', '')" class="hover:text-rose-500 cursor-pointer"><flux:icon.x-mark class="w-3 h-3" /></button>
                </span>
            @endif
            <button type="button" wire:click="resetFilters" class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-white/90 dark:bg-zinc-900/90 text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-800 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors cursor-pointer">
                Reset
            </button>
        </div>
        @endif
    </x-slot:subbar>

    <x-slot:table_layout>
        @include('livewire.workspace.partials.board-table-view')
    </x-slot:table_layout>

    <x-slot:calendar_layout>
        @include('livewire.workspace.partials.board-calendar-view')
    </x-slot:calendar_layout>

    <x-slot:timeline_layout>
        @include('livewire.workspace.partials.board-timeline-view')
    </x-slot:timeline_layout>

    <x-slot:kanban_layout>
        {{-- 
            TOP-LEVEL SORTABLE: handles standalone columns AND group wrappers
            handle: .column-header-handle — present on group headers AND x-kanban.column headers
            Items: direct children with data-column-id
        --}}
        <div class="flex gap-3 sm:gap-4 lg:gap-6 items-stretch min-w-full w-max h-full px-2 lg:px-0 before:content-[''] before:m-auto after:content-[''] after:m-auto"
             id="kanban-top-level"
             data-parent-id=""
             x-data="{
                init() {
                    window.initKanbanColumnSortable?.(this.$el, $wire, {{ $isAdminOrLeader ? 'true' : 'false' }}, true);
                }
             }"
        >
            {{-- Kanban Columns --}}
            @php
                $parentColumns = collect($columns)->whereNull('parent_id')->sortBy('position');
            @endphp
            @foreach($parentColumns as $parentColumn)
        @php
            if (($parentColumn['is_hidden'] ?? false) && !$isAdminOrLeader) continue;
            
            $children = collect($columns)->where('parent_id', $parentColumn['id'])->sortBy('position');
            $hasChildren = $children->count() > 0;
        @endphp

        @if($hasChildren)
            {{-- GROUP WRAPPER: draggable at top level via the gray header (.column-header-handle) --}}
            <div class="group-col-wrapper grid grid-rows-[auto_minmax(0,1fr)] h-full flex-shrink-0 bg-transparent rounded-xl border border-zinc-200 dark:border-zinc-800"
                 wire:key="parent-{{ $parentColumn['id'] }}"
                 data-column-id="{{ $parentColumn['id'] }}"
                 data-is-group="true">
                
                {{-- Group Header: this is the drag handle for moving the ENTIRE group --}}
                <div class="px-4 py-2 bg-zinc-50 dark:bg-zinc-800/50 border-b border-zinc-200 dark:border-zinc-800 rounded-t-xl flex items-center justify-between {{ $isAdminOrLeader ? 'column-header-handle cursor-grab active:cursor-grabbing' : '' }} select-none relative">
                    <div class="flex items-center gap-2 sticky left-4 z-10 w-fit bg-zinc-50 dark:bg-zinc-800/50 pr-2">
                        @if($isAdminOrLeader)
                        <svg class="w-3.5 h-3.5 text-zinc-400" fill="currentColor" viewBox="0 0 20 20"><path d="M7 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm6 0a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm-6 6a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm6 0a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm-6 6a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm6 0a2 2 0 1 1-4 0 2 2 0 0 1 4 0z"/></svg>
                        @endif
                        <span class="font-bold text-zinc-800 dark:text-zinc-200 text-sm">{{ $parentColumn['title'] }}</span>
                    </div>
                    @if($isAdminOrLeader)
                        <div class="flex items-center gap-0.5 sticky right-4 z-10 bg-zinc-50 dark:bg-zinc-800/50 pl-2" @click.stop>
                            <flux:button wire:click="showAddSubColumnForm('{{ $parentColumn['id'] }}')" variant="ghost" size="sm" icon="plus" class="!px-1 !py-0.5 text-zinc-400 hover:text-zinc-600 dark:text-zinc-500 dark:hover:text-zinc-300" title="Tambah Sub Kolom" />
                            <flux:dropdown position="bottom end">
                                <flux:button variant="ghost" size="sm" icon="ellipsis-vertical" class="!px-1 !py-0.5 text-zinc-400 hover:text-zinc-600" />
                                <flux:menu>
                                    <flux:menu.item wire:click="editColumn('{{ $parentColumn['id'] }}')" icon="pencil">Edit Nama Grup</flux:menu.item>
                                    <flux:menu.item wire:click="showAddSubColumnForm('{{ $parentColumn['id'] }}')" icon="plus">Tambah Sub Kolom</flux:menu.item>
                                    <flux:menu.item wire:click="deleteColumn('{{ $parentColumn['id'] }}')" wire:confirm="Hapus grup kolom ini dan semua sub-kolom di dalamnya?" icon="trash" class="text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40">Hapus Grup Kolom</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </div>
                    @endif
                </div>
                
                {{-- 
                    INNER SORTABLE: handles sub-columns within this group
                    Items: direct children with data-column-id
                    Can receive standalone columns dropped in (they become sub-columns)
                    Can pull sub-columns out (they become standalone at top level)
                --}}
                <div class="flex flex-nowrap min-w-[220px] p-2 gap-2 items-stretch"
                     data-parent-id="{{ $parentColumn['id'] }}"
                     x-data="{
                        init() {
                            window.initKanbanColumnSortable?.(this.$el, $wire, {{ $isAdminOrLeader ? 'true' : 'false' }}, false);
                        }
                     }"
                >
                    @foreach($children as $childColumn)
                        @php
                            if (($childColumn['is_hidden'] ?? false) && !$isAdminOrLeader) continue;
                            $grandchildren = collect($columns)->where('parent_id', $childColumn['id'])->sortBy('position');
                            $hasGrandchildren = $grandchildren->count() > 0;
                        @endphp
                        {{-- IMPORTANT: wrapper div with data-column-id is required for SortableJS to track items --}}
                        <div data-column-id="{{ $childColumn['id'] }}"
                             wire:key="subcol-{{ $childColumn['id'] }}"
                             class="flex-shrink-0 h-full {{ $hasGrandchildren ? 'w-auto' : 'w-80' }}"
                             @if($hasGrandchildren) data-is-group="true" @endif>
                             
                            @if($hasGrandchildren)
                                <div class="group-col-wrapper grid grid-rows-[auto_minmax(0,1fr)] h-full bg-transparent rounded-xl border border-zinc-200 dark:border-zinc-800 min-w-full w-max">
                                    <div class="px-4 py-2 bg-zinc-50 dark:bg-zinc-800/50 border-b border-zinc-200 dark:border-zinc-800 rounded-t-xl flex items-center justify-between {{ $isAdminOrLeader ? 'column-header-handle cursor-grab active:cursor-grabbing' : '' }} select-none relative">
                                        <div class="flex items-center gap-2 sticky left-4 z-10 w-fit bg-zinc-50 dark:bg-zinc-800/50 pr-2">
                                            @if($isAdminOrLeader)
                                            <svg class="w-3.5 h-3.5 text-zinc-400" fill="currentColor" viewBox="0 0 20 20"><path d="M7 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm6 0a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm-6 6a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm6 0a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm-6 6a2 2 0 1 1-4 0 2 2 0 0 1 4 0zm6 0a2 2 0 1 1-4 0 2 2 0 0 1 4 0z"/></svg>
                                            @endif
                                            <span class="font-bold text-zinc-800 dark:text-zinc-200 text-sm">{{ $childColumn['title'] }}</span>
                                        </div>
                                        @if($isAdminOrLeader)
                                            <div class="flex items-center gap-0.5 sticky right-4 z-10 bg-zinc-50 dark:bg-zinc-800/50 pl-2" @click.stop>
                                                <flux:button wire:click="showAddSubColumnForm('{{ $childColumn['id'] }}')" variant="ghost" size="sm" icon="plus" class="!px-1 !py-0.5 text-zinc-400 hover:text-zinc-600 dark:text-zinc-500 dark:hover:text-zinc-300" title="Tambah Sub Kolom" />
                                                <flux:dropdown position="bottom end">
                                                    <flux:button variant="ghost" size="sm" icon="ellipsis-vertical" class="!px-1 !py-0.5 text-zinc-400 hover:text-zinc-600" />
                                                    <flux:menu>
                                                        <flux:menu.item wire:click="editColumn('{{ $childColumn['id'] }}')" icon="pencil">Edit Nama Grup</flux:menu.item>
                                                        <flux:menu.item wire:click="showAddSubColumnForm('{{ $childColumn['id'] }}')" icon="plus">Tambah Sub Kolom</flux:menu.item>
                                                        <flux:menu.item wire:click="deleteColumn('{{ $childColumn['id'] }}')" wire:confirm="Hapus grup ini dan semua sub-kolom di dalamnya?" icon="trash" class="text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40">Hapus Grup Kolom</flux:menu.item>
                                                    </flux:menu>
                                                </flux:dropdown>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="flex flex-nowrap min-w-[220px] p-2 gap-2 items-stretch"
                                         data-parent-id="{{ $childColumn['id'] }}"
                                         x-data="{
                                            init() {
                                                window.initKanbanColumnSortable?.(this.$el, $wire, {{ $isAdminOrLeader ? 'true' : 'false' }}, false);
                                            }
                                         }">
                                         @foreach($grandchildren as $grandchild)
                                             @php
                                                 if (($grandchild['is_hidden'] ?? false) && !$isAdminOrLeader) continue;
                                             @endphp
                                             <div data-column-id="{{ $grandchild['id'] }}" wire:key="subcol-{{ $grandchild['id'] }}" class="flex-shrink-0 h-full w-80">
                                                 @include('livewire.workspace.partials.kanban-column-content', [
                                                     'columnData' => $grandchild,
                                                     'statusKey' => $grandchild['id'],
                                                     'columnProjects' => collect($projects)->where('workspace_column_id', $grandchild['id']),
                                                     'isBacklogColumn' => false,
                                                     'canMakeGroup' => false
                                                 ])
                                             </div>
                                         @endforeach
                                         
                                         {{-- Inline form: Add Sub-sub Column --}}
                                         @if($addingSubColumnToParent == $childColumn['id'])
                                             <div class="flex-shrink-0 w-72 bg-white dark:bg-zinc-900 rounded-xl border border-indigo-200 dark:border-indigo-700/50 p-3 shadow-sm space-y-2 self-start mt-1">
                                                 <p class="text-xs font-semibold text-indigo-700 dark:text-indigo-400">Tambah Sub-sub Kolom</p>
                                                 <flux:input wire:model="newSubColumnTitle" placeholder="Nama sub-sub kolom..." wire:keydown.enter="addSubColumn" autofocus />
                                                 <div class="flex items-center gap-2 justify-end">
                                                     <flux:button wire:click="cancelAddSubColumn" size="xs" variant="ghost">Batal</flux:button>
                                                     <flux:button wire:click="addSubColumn" size="xs" variant="primary">Simpan</flux:button>
                                                 </div>
                                             </div>
                                         @endif
                                    </div>
                                </div>
                            @else
                                @include('livewire.workspace.partials.kanban-column-content', [
                                    'columnData' => $childColumn,
                                    'statusKey' => $childColumn['id'],
                                    'columnProjects' => collect($projects)->where('workspace_column_id', $childColumn['id']),
                                    'isBacklogColumn' => false,
                                    'canMakeGroup' => true
                                ])
                            @endif
                        </div>
                    @endforeach
                    
                    {{-- Inline form: Add Sub Column (NOT a sortable item, no data-column-id) --}}
                    @if($addingSubColumnToParent == $parentColumn['id'])
                        <div class="flex-shrink-0 w-72 bg-white dark:bg-zinc-900 rounded-xl border border-indigo-200 dark:border-indigo-700/50 p-3 shadow-sm space-y-2 self-start mt-1">
                            <p class="text-xs font-semibold text-indigo-700 dark:text-indigo-400">Tambah Sub Kolom</p>
                            <flux:input wire:model="newSubColumnTitle" placeholder="Nama sub kolom..." wire:keydown.enter="addSubColumn" autofocus />
                            <div class="flex items-center gap-2 justify-end">
                                <flux:button wire:click="cancelAddSubColumn" size="xs" variant="ghost">Batal</flux:button>
                                <flux:button wire:click="addSubColumn" size="xs" variant="primary">Tambah</flux:button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @else
            {{-- STANDALONE COLUMN: draggable at top level via x-kanban.column's .column-header-handle --}}
            <div class="standalone-col-wrapper flex-shrink-0 h-full w-80"
                 wire:key="col-{{ $parentColumn['id'] }}"
                 data-column-id="{{ $parentColumn['id'] }}">
                @include('livewire.workspace.partials.kanban-column-content', [
                    'columnData' => $parentColumn,
                    'statusKey' => $parentColumn['id'],
                    'columnProjects' => collect($projects)->where('workspace_column_id', $parentColumn['id']),
                    'isBacklogColumn' => $loop->first,
                    'canMakeGroup' => $isAdminOrLeader
                ])
            </div>
        @endif
    @endforeach

            {{-- Add Column --}}
            @if($isAdminOrLeader)
                <div class="flex-shrink-0 flex flex-col justify-start pt-2 h-full">
                    @if($isAddingColumn)
                        <div class="w-72 bg-white dark:bg-zinc-900 rounded-xl border border-indigo-200 dark:border-indigo-800/30 p-3 shadow-sm space-y-3">
                            <flux:input wire:model="newColumnTitle" placeholder="Nama kolom baru..." wire:keydown.enter="addNewColumn" autofocus />
                            
                            <div>
                                <p class="text-[10px] font-semibold text-zinc-500 uppercase tracking-wider mb-1.5">Warna Badge</p>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach(['slate' => '#64748b', 'red' => '#ef4444', 'orange' => '#f97316', 'amber' => '#f59e0b', 'green' => '#22c55e', 'cyan' => '#06b6d4', 'blue' => '#3b82f6', 'indigo' => '#6366f1', 'purple' => '#a855f7', 'pink' => '#ec4899'] as $name => $hex)
                                        <label class="cursor-pointer relative">
                                            <input type="radio" wire:model="newColumnColor" value="{{ $name }}" class="peer sr-only">
                                            <div class="w-5 h-5 rounded-full ring-2 ring-offset-1 ring-transparent peer-checked:ring-indigo-500 dark:ring-offset-zinc-900 transition-all hover:scale-110" style="background-color: {{ $hex }}"></div>
                                        </label>
                                    @endforeach
                                    
                                    <label class="relative flex items-center justify-center w-5 h-5 rounded-full ring-2 ring-offset-1 ring-transparent transition-all hover:scale-110 cursor-pointer overflow-hidden ml-1" 
                                           title="Warna Kustom"
                                           :class="($wire.newColumnColor || '').startsWith('#') ? 'ring-indigo-500 dark:ring-offset-zinc-900' : 'ring-zinc-200 dark:ring-zinc-700'">
                                        <div class="absolute inset-0 pointer-events-none" :class="($wire.newColumnColor || '').startsWith('#') ? 'hidden' : ''" style="background: conic-gradient(red, yellow, green, cyan, blue, magenta, red);"></div>
                                        <div class="absolute inset-0 pointer-events-none" x-show="($wire.newColumnColor || '').startsWith('#')" :style="{ backgroundColor: $wire.newColumnColor }" x-cloak></div>
                                        <input type="color" wire:model.live="newColumnColor" class="w-10 h-10 opacity-0 cursor-pointer absolute -top-2 -left-2">
                                    </label>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 justify-end">
                                <flux:button wire:click="$set('isAddingColumn', false)" size="xs" variant="ghost">Batal</flux:button>
                                <flux:button wire:click="addNewColumn" size="xs" variant="primary">Buat Kolom</flux:button>
                            </div>
                        </div>
                    @else
                        <flux:button wire:click="$set('isAddingColumn', true)" variant="ghost" class="h-auto py-3 px-4 !border-dashed border border-zinc-300 dark:border-zinc-700 rounded-xl text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300 w-64">
                            <flux:icon.plus class="w-4 h-4 mr-2"/>
                            Tambah Kolom
                        </flux:button>
                    @endif
                </div>
            @endif
        </div>
    </x-slot:kanban_layout>

</x-kanban.board>

{{-- Task Detail Modal Component --}}
<livewire:workspace.task-detail-modal :workspace="$workspace" />

    @if($isAdminOrLeader)
    {{-- Quick Add Column Modal (memudahkan tambah kolom di HP/Tablet tanpa scroll ke kanan) --}}
    <flux:modal name="add-column-modal" class="w-full max-w-sm" @close-add-column-modal.window="$flux.modal('add-column-modal').close()">
        <div class="space-y-4 p-1">
            <div class="border-b border-zinc-200 dark:border-zinc-700 pb-2.5">
                <h2 class="text-base font-bold text-zinc-900 dark:text-zinc-100">Tambah Kolom Baru</h2>
                <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Kolom baru ditambahkan di sisi kanan board.</p>
            </div>
            <flux:input wire:model="newColumnTitle" label="Nama Kolom" placeholder="Contoh: Shooting, Revisi..." wire:keydown.enter="addNewColumn" autofocus />

            <div>
                <p class="text-xs font-semibold text-zinc-600 dark:text-zinc-300 mb-2">Warna Badge</p>
                <div class="flex flex-wrap gap-2 items-center">
                    @foreach(['slate' => '#64748b', 'red' => '#ef4444', 'orange' => '#f97316', 'amber' => '#f59e0b', 'green' => '#22c55e', 'cyan' => '#06b6d4', 'blue' => '#3b82f6', 'indigo' => '#6366f1', 'purple' => '#a855f7', 'pink' => '#ec4899'] as $name => $hex)
                        <label class="cursor-pointer relative">
                            <input type="radio" wire:model="newColumnColor" value="{{ $name }}" class="peer sr-only">
                            <div class="w-6 h-6 rounded-full ring-2 ring-offset-2 ring-transparent peer-checked:ring-indigo-500 dark:ring-offset-zinc-900 transition-all" style="background-color: {{ $hex }}"></div>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <flux:button @click="$flux.modal('add-column-modal').close()" variant="ghost" size="sm">Batal</flux:button>
                <flux:button wire:click="addNewColumn" variant="primary" size="sm">Buat Kolom</flux:button>
            </div>
        </div>
    </flux:modal>
    @endif

    {{-- Edit Column Modal --}}
    <flux:modal name="edit-column" class="md:max-w-xl" @close-edit-column-modal.window="$flux.modal('edit-column').close()">
        <div class="space-y-4 p-1">
            <h2 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">Edit Kolom</h2>
            <flux:input wire:model="editingColumnTitle" label="Nama Kolom" placeholder="Nama Kolom" autofocus />
            
            <div class="pt-2">
                <flux:label>Warna Badge Kolom</flux:label>
                <div class="flex flex-wrap gap-2 mt-2">
                    @foreach(['slate' => '#64748b', 'red' => '#ef4444', 'orange' => '#f97316', 'amber' => '#f59e0b', 'green' => '#22c55e', 'cyan' => '#06b6d4', 'blue' => '#3b82f6', 'indigo' => '#6366f1', 'purple' => '#a855f7', 'pink' => '#ec4899'] as $name => $hex)
                        <label class="cursor-pointer relative" title="{{ ucfirst($name) }}">
                            <input type="radio" wire:model="editingColumnColor" value="{{ $name }}" class="peer sr-only">
                            <div class="w-6 h-6 rounded-full ring-2 ring-offset-2 ring-transparent peer-checked:ring-indigo-500 dark:ring-offset-zinc-900 transition-all hover:scale-110" style="background-color: {{ $hex }}"></div>
                        </label>
                    @endforeach
                    
                    <label class="relative flex items-center justify-center w-6 h-6 rounded-full ring-2 ring-offset-2 ring-transparent transition-all hover:scale-110 cursor-pointer overflow-hidden ml-1" 
                           title="Warna Kustom"
                           :class="($wire.editingColumnColor || '').startsWith('#') ? 'ring-indigo-500 dark:ring-offset-zinc-900' : 'ring-zinc-200 dark:ring-zinc-700'">
                        <div class="absolute inset-0 pointer-events-none" :class="($wire.editingColumnColor || '').startsWith('#') ? 'hidden' : ''" style="background: conic-gradient(red, yellow, green, cyan, blue, magenta, red);"></div>
                        <div class="absolute inset-0 pointer-events-none" x-show="($wire.editingColumnColor || '').startsWith('#')" :style="{ backgroundColor: $wire.editingColumnColor }" x-cloak></div>
                        <input type="color" wire:model.live="editingColumnColor" class="w-10 h-10 opacity-0 cursor-pointer absolute -top-2 -left-2">
                    </label>
                </div>
            </div>
            
            @php
                $isGroupCol = false;
                if ($editingColumnId) {
                    $col = collect($columns)->firstWhere('id', $editingColumnId);
                    if ($col) {
                        // A group column has no parent but has children
                        $isGroupCol = $col['parent_id'] === null && collect($columns)->where('parent_id', $editingColumnId)->count() > 0;
                    }
                }
            @endphp
            
            @if(!$isGroupCol)
            <div class="pt-4 mt-4 border-t border-zinc-200 dark:border-zinc-700">
                <h3 class="text-sm font-semibold text-zinc-800 dark:text-zinc-200 mb-3">Tipe / Sifat Kolom</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <label class="flex items-start gap-3 p-3 rounded-lg border cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors {{ $editingColumnType == 'normal' ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-900/20' : 'border-zinc-200 dark:border-zinc-700' }}">
                        <input type="radio" wire:model="editingColumnType" value="normal" class="mt-1">
                        <div>
                            <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Normal</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Bebas pindah dari/ke sini.</p>
                        </div>
                    </label>
                    <label class="flex items-start gap-3 p-3 rounded-lg border cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors {{ $editingColumnType == 'backlog' ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-900/20' : 'border-zinc-200 dark:border-zinc-700' }}">
                        <input type="radio" wire:model="editingColumnType" value="backlog" class="mt-1">
                        <div>
                            <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Backlog</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Hanya Leader yang bisa narik.</p>
                        </div>
                    </label>
                    <label class="flex items-start gap-3 p-3 rounded-lg border cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors {{ $editingColumnType == 'review' ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-900/20' : 'border-zinc-200 dark:border-zinc-700' }}">
                        <input type="radio" wire:model="editingColumnType" value="review" class="mt-1">
                        <div>
                            <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Review</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Butuh Approve Leader.</p>
                        </div>
                    </label>
                    <label class="flex items-start gap-3 p-3 rounded-lg border cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors {{ $editingColumnType == 'done' ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-900/20' : 'border-zinc-200 dark:border-zinc-700' }}">
                        <input type="radio" wire:model="editingColumnType" value="done" class="mt-1">
                        <div>
                            <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Done</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Selesai, terkunci dari anggota.</p>
                        </div>
                    </label>
                    <label class="flex items-start gap-3 p-3 rounded-lg border cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors {{ $editingColumnType == 'arsip' ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-900/20' : 'border-zinc-200 dark:border-zinc-700' }}">
                        <input type="radio" wire:model="editingColumnType" value="arsip" class="mt-1">
                        <div>
                            <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Arsip</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Ruang penyimpanan kartu lama.</p>
                        </div>
                    </label>
                </div>
            </div>
            @endif
            
            <div class="mt-4 flex items-center justify-between p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900">
                <div>
                    <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Sembunyikan Kolom</h3>
                    <p class="text-xs text-zinc-500 mt-0.5">Anggota tidak akan bisa melihat kolom ini.</p>
                </div>
                <flux:switch wire:model="editingColumnIsHidden" />
            </div>

            @if(!$isGroupCol)
            <div class="mt-3 flex items-center justify-between gap-4 p-3 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900">
                <div>
                    <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">WIP Limit (Opsional)</h3>
                    <p class="text-xs text-zinc-500 mt-0.5">Batas maksimal task di kolom ini untuk mencegah bottleneck.</p>
                </div>
                <input type="number" wire:model="editingColumnWipLimit" min="1" placeholder="∞" class="w-20 h-9 text-sm text-center rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-100" />
            </div>
            @endif
            
            <div class="flex justify-end gap-2 mt-4">
                <flux:button type="button" @click="$flux.modal('edit-column').close()" variant="ghost">Batal</flux:button>
                <flux:button wire:click="updateColumn" variant="primary">Simpan</flux:button>
            </div>
        </div>
    </flux:modal>
    
    {{-- Delete Column Confirmation Modal --}}
    <flux:modal name="delete-column" class="md:max-w-md" @open-delete-column-modal.window="$flux.modal('delete-column').show()" @close-delete-column-modal.window="$flux.modal('delete-column').close()">
        <div class="space-y-4 p-1">
            <div class="flex items-center gap-3 text-amber-600 dark:text-amber-500 mb-2">
                <flux:icon.exclamation-triangle class="w-6 h-6" />
                <h2 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">Kolom Berisi Task</h2>
            </div>
            
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                Ada <strong>{{ $tasksCountToMove }} task</strong> di dalam kolom (atau sub-kolom) ini. Pilih kolom tujuan untuk memindahkan task-task tersebut sebelum kolom ini dihapus.
            </p>
            
            <div class="pt-2">
                <flux:select wire:model="fallbackColumnId" label="Pindahkan Task ke:">
                    @php
                        // Filter out columns being deleted and parent groups
                        $subCols = collect($columns)->where('parent_id', $columnToDeleteId)->pluck('id')->toArray();
                        $subSubCols = collect($columns)->whereIn('parent_id', $subCols)->pluck('id')->toArray();
                        $deletedIds = array_merge([$columnToDeleteId], $subCols, $subSubCols);
                        
                        $availableCols = collect($columns)->whereNotIn('id', $deletedIds);
                    @endphp
                    
                    @foreach($availableCols->sortBy('position') as $col)
                        @if($availableCols->where('parent_id', $col['id'])->count() == 0)
                            <option value="{{ $col['id'] }}">{{ $col['title'] }}</option>
                        @endif
                    @endforeach
                </flux:select>
            </div>
            
            <div class="flex justify-end gap-2 mt-6">
                <flux:button type="button" @click="$flux.modal('delete-column').close()" variant="ghost">Batal</flux:button>
                <flux:button wire:click="confirmDeleteColumn" variant="danger">Pindahkan & Hapus</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Members Management Modal --}}
    <flux:modal name="board-members" wire:key="board-members-modal" wire:model="showMembersModal" class="w-full max-w-2xl">
        <div class="p-4 space-y-6 max-h-[85vh] overflow-y-auto custom-scrollbar">
            <div class="flex justify-between items-center border-b border-zinc-200 dark:border-zinc-700 pb-4">
                <h2 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">Anggota Workspace</h2>
            </div>

            {{-- Invite Form --}}
            @if($this->isAdminOrLeader)
                <div class="bg-indigo-50/50 dark:bg-indigo-900/10 p-4 rounded-xl border border-indigo-100 dark:border-indigo-800/30">
                    <h3 class="text-sm font-medium text-indigo-900 dark:text-indigo-200 mb-3">Undang Anggota Baru</h3>
                    <div class="relative" x-data="{ query: @entangle('searchUserQuery') }">
                        <flux:input wire:model.live.debounce.300ms="searchUserQuery" placeholder="Cari berdasarkan nama atau email..." icon="magnifying-glass" />
                        
                        @if(count($searchResults) > 0 || trim($searchUserQuery) !== '')
                            <div class="mt-2 w-full bg-white dark:bg-zinc-800 rounded-lg shadow-sm border border-zinc-200 dark:border-zinc-700 max-h-60 overflow-y-auto custom-scrollbar">
                                @forelse($searchResults as $user)
                                    <div class="flex items-center justify-between p-3 hover:bg-zinc-50 dark:hover:bg-zinc-700/50 cursor-pointer border-b border-zinc-100 dark:border-zinc-700/50 last:border-0" wire:click="addMember({{ $user['id'] }})">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-full bg-zinc-200 dark:bg-zinc-700 flex items-center justify-center font-bold text-xs text-zinc-600 dark:text-zinc-300">
                                                {{ substr($user['name'], 0, 1) }}
                                            </div>
                                            <div>
                                                <p class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $user['name'] }}</p>
                                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $user['email'] }}</p>
                                            </div>
                                        </div>
                                        <flux:button size="sm" variant="ghost" class="text-indigo-600 hover:text-indigo-700">Tambah</flux:button>
                                    </div>
                                @empty
                                    <div class="p-4 text-center text-sm text-zinc-500 dark:text-zinc-400">
                                        Tidak ada pengguna ditemukan.
                                    </div>
                                @endforelse
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Members List --}}
            <div class="space-y-3">
                <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">Anggota Saat Ini ({{ $workspace->users->count() }})</h3>
                <div class="divide-y divide-zinc-200 dark:divide-zinc-700 border border-zinc-200 dark:border-zinc-700 rounded-xl overflow-y-auto max-h-[50vh] custom-scrollbar">
                    @foreach($workspace->users as $member)
                        <div class="p-3 flex items-center justify-between bg-white dark:bg-zinc-900 hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full bg-indigo-100 dark:bg-indigo-900/30 border border-indigo-200 dark:border-indigo-800 flex items-center justify-center font-bold text-sm text-indigo-600 dark:text-indigo-400">
                                    {{ substr($member->name, 0, 1) }}
                                </div>
                                <div>
                                    <div class="flex items-center gap-2">
                                        <p class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $member->name }}</p>
                                        @if($workspace->owner_id == $member->id)
                                            <span class="inline-flex items-center rounded-md bg-yellow-50 dark:bg-yellow-900/20 px-1.5 py-0.5 text-[10px] font-medium text-yellow-800 dark:text-yellow-500 ring-1 ring-inset ring-yellow-600/20">Owner</span>
                                        @endif
                                    </div>
                                    @if($this->isAdminOrLeader)
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $member->email }}</p>
                                    @endif
                                </div>
                            </div>
                            
                            <div class="flex items-center gap-3">
                                @php
                                    $canManageAdmins = $this->canManageAdminMembers();
                                    $canEditThisMember = $this->isAdminOrLeader
                                        && $workspace->owner_id != $member->id
                                        && ($member->pivot->role !== 'admin' || $canManageAdmins);
                                @endphp
                                @if($canEditThisMember)
                                    <flux:select wire:change="updateRole({{ $member->id }}, $event.target.value)" size="sm" class="w-32">
                                        @if($canManageAdmins)
                                            <option value="admin" {{ $member->pivot->role === 'admin' ? 'selected' : '' }}>Admin</option>
                                        @endif
                                        <option value="leader" {{ $member->pivot->role === 'leader' ? 'selected' : '' }}>Leader</option>
                                        <option value="pengawas" {{ $member->pivot->role === 'pengawas' ? 'selected' : '' }}>Pengawas</option>
                                        <option value="member" {{ $member->pivot->role === 'member' ? 'selected' : '' }}>Member</option>
                                    </flux:select>
                                    
                                    <flux:button wire:click="removeMember({{ $member->id }})" variant="ghost" size="sm" icon="trash" class="text-red-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20" />
                                @else
                                    <span class="text-sm text-zinc-500 capitalize px-3 py-1 bg-zinc-100 dark:bg-zinc-800 rounded-md">
                                        {{ $member->pivot->role }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </flux:modal>

    {{-- OKR Modal --}}
    <flux:modal name="board-okr" wire:key="board-okr-modal" wire:model="showOkrModal" :closable="false" class="w-full md:max-w-6xl !p-0 !overflow-hidden max-sm:!m-0 max-sm:!w-[100vw] max-sm:!max-w-[100vw] max-sm:!h-[100dvh] max-sm:!max-h-[100dvh] max-sm:!rounded-none">
        <div class="flex flex-col max-h-[85vh] max-sm:h-[100dvh] max-sm:max-h-[100dvh]">
            <div class="flex items-center justify-between px-4 py-3 sm:px-6 sm:pt-4 sm:pb-1 border-b sm:border-b-0 border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shrink-0">
                <span class="sm:hidden text-sm font-bold text-zinc-900 dark:text-white tracking-tight">OKR</span>
                <flux:modal.close class="ml-auto">
                    <flux:button variant="ghost" size="sm" icon="x-mark" aria-label="{{ __('Close modal') }}" class="text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white" />
                </flux:modal.close>
            </div>
            <div class="flex-1 min-h-0 px-4 pb-6 pt-3 sm:px-6 sm:pt-0 overflow-y-auto custom-scrollbar">
                <livewire:workspace.okr :workspace="$workspace" :is-admin-or-leader="$isAdminOrLeader" />
            </div>
        </div>
    </flux:modal>

    {{-- KPI Modal --}}
    <flux:modal name="board-kpi" wire:key="board-kpi-modal" wire:model="showKpiModal" :closable="false" class="w-full md:max-w-6xl !p-0 !overflow-hidden max-sm:!m-0 max-sm:!w-[100vw] max-sm:!max-w-[100vw] max-sm:!h-[100dvh] max-sm:!max-h-[100dvh] max-sm:!rounded-none">
        <div class="flex flex-col max-h-[85vh] max-sm:h-[100dvh] max-sm:max-h-[100dvh]">
            <div class="flex items-center justify-between px-4 py-3 sm:px-6 sm:pt-4 sm:pb-1 border-b sm:border-b-0 border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shrink-0">
                <span class="sm:hidden text-sm font-bold text-zinc-900 dark:text-white tracking-tight">KPI</span>
                <flux:modal.close class="ml-auto">
                    <flux:button variant="ghost" size="sm" icon="x-mark" aria-label="{{ __('Close modal') }}" class="text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white" />
                </flux:modal.close>
            </div>
            <div class="flex-1 min-h-0 px-4 pb-6 pt-3 sm:px-6 sm:pt-0 overflow-y-auto custom-scrollbar">
                <livewire:workspace.kpi :workspace="$workspace" :is-admin-or-leader="$isAdminOrLeader" />
            </div>
        </div>
    </flux:modal>
    {{-- Custom Workspace Action Toast --}}
    <div x-data="{
        show: false,
        user: '',
        avatar: '',
        message: '',
        timeout: null,
        showNotification(data) {
            this.user = data.user;
            this.avatar = data.avatar;
            // Format pesan menjadi seolah user berbicara
            let rawMsg = data.message.trim();
            // Ubah huruf pertama menjadi huruf kecil agar nyambung dengan 'Saya baru saja...'
            if (rawMsg.length > 0) {
                rawMsg = rawMsg.charAt(0).toLowerCase() + rawMsg.slice(1);
            }
            this.message = 'Saya baru saja ' + rawMsg;
            
            this.show = true;
            clearTimeout(this.timeout);
            this.timeout = setTimeout(() => { this.show = false; }, 4000);
        }
    }" 
    @workspace-action-toast.window="showNotification($event.detail)"
    class="fixed bottom-6 right-6 z-50"
    style="display: none;"
    x-show="show"
    x-transition:enter="transition ease-out duration-300"
    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
    x-transition:leave="transition ease-in duration-200"
    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">
        
        <div class="pointer-events-auto w-[280px] sm:w-80 overflow-hidden rounded-xl bg-white dark:bg-zinc-800 shadow-lg ring-1 ring-black ring-opacity-5 dark:ring-white/10">
            <div class="p-3">
                <div class="flex items-start gap-3">
                    <div class="flex-shrink-0 pt-0.5">
                        <template x-if="avatar">
                            <img class="h-10 w-10 rounded-full object-cover shadow-sm ring-2 ring-indigo-50 dark:ring-indigo-900/30" :src="avatar" alt="">
                        </template>
                        <template x-if="!avatar">
                            <div class="flex h-10 w-10 items-center justify-center rounded-full bg-indigo-100 dark:bg-indigo-900/30 ring-2 ring-indigo-50 dark:ring-indigo-900/30">
                                <span class="text-sm font-bold text-indigo-700 dark:text-indigo-300" x-text="user.charAt(0).toUpperCase()"></span>
                            </div>
                        </template>
                    </div>
                    <div class="ml-1 flex-1">
                        <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100" x-text="user"></p>
                        <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400" x-text="message"></p>
                    </div>
                    <div class="ml-4 flex flex-shrink-0">
                        <button @click="show = false" type="button" class="inline-flex rounded-md bg-white dark:bg-zinc-800 text-zinc-400 hover:text-zinc-500 dark:hover:text-zinc-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                            <span class="sr-only">Close</span>
                            <flux:icon.x-mark class="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </div>
    
    {{-- Info / Guidelines Modal --}}
    <flux:modal name="board-info" wire:key="board-info-modal" wire:model="showInfoModal" class="w-full max-w-2xl">
        <div class="space-y-6">
            <div class="flex items-center gap-3 border-b border-zinc-200 dark:border-zinc-700 pb-4">
                <div class="p-2 bg-indigo-50 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 rounded-lg">
                    <flux:icon.information-circle class="w-6 h-6" />
                </div>
                <div>
                    <h2 class="text-xl font-bold text-zinc-900 dark:text-white">Panduan & Info Workspace</h2>
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">Deskripsi, Aturan, dan Job Deskripsi Tim.</p>
                </div>
            </div>

            <div class="prose prose-sm dark:prose-invert max-w-none prose-indigo p-4 bg-zinc-50 dark:bg-zinc-800/50 rounded-xl border border-zinc-200 dark:border-zinc-700/50 rich-text-content">
                @if(!empty($workspace->description))
                    {!! $workspace->description !!}
                @else
                    <div class="text-center py-6 opacity-50">
                        <flux:icon.document-text class="w-10 h-10 mx-auto mb-2 opacity-50" />
                        <p>Belum ada deskripsi untuk workspace ini.</p>
                        @if($isAdminOrLeader)
                            <p class="text-xs mt-1">Anda bisa menambahkannya sekarang.</p>
                        @endif
                    </div>
                @endif
            </div>

            <div class="flex justify-between pt-2">
                <div>
                    @if($isAdminOrLeader)
                        <flux:button @click="$wire.openWorkspaceEditor(); showWorkspaceEditor = true" variant="subtle" icon="pencil">Edit Panduan</flux:button>
                    @endif
                </div>
                <flux:button wire:click="$set('showInfoModal', false)" variant="primary">Tutup</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Rich Text Editor Modal for Workspace Description --}}
    @if($isAdminOrLeader)
    <x-rich-editor-modal 
        title="Edit Panduan Workspace"
        subtitle="Mode Lengkap"
        wireModel="tempWorkspaceDescription"
        onSave="await $wire.saveWorkspaceDescription(); showWorkspaceEditor = false;"
        onCancel="showWorkspaceEditor = false; $wire.set('showInfoModal', true);"
        showVariable="showWorkspaceEditor"
    />
    @endif

    @include('livewire.workspace.partials.board-analytics-modal')
    @include('livewire.workspace.partials.board-trash-modal')
</div>



