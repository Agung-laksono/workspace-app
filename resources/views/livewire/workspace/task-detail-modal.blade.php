<?php

use App\Models\User;
use App\Events\WorkspaceTaskUpdated;
use App\Notifications\TaskAssignedNotification;
use App\Notifications\TaskCommentedNotification;
use App\Services\WorkspaceNotificationService;
use App\Models\Task;
use App\Models\TaskSubtask;
use App\Models\ChecklistTemplate;
use App\Models\TaskComment;
use App\Models\TaskAttachment;
use App\Models\TaskUrl;
use App\Models\TaskActivity;
use App\Models\TaskLabel;
use App\Models\TaskPlatform;
use App\Models\TaskLink;
use App\Models\TaskTimeLog;
use App\Models\KeyResult;
use App\Models\Workspace;
use App\Models\WorkspaceColumn;
use App\Support\HtmlSanitizer;
use App\Support\ImageUploadHelper;
use App\Support\TaskWorkflowGuard;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Livewire\Volt\Component;

new class extends Component {
    use WithFileUploads;

    #[Locked]
    public $workspace;
    public $selectedProject = null;
    
    // State
    public string $newSubtaskTitle = '';
    public string $newComment = '';
    public string $tempDescription = '';
    public $replyToCommentId = null;
    public $referenceItem = null;
    public $attachmentFile = null;
    public $commentAttachmentFile = null;
    public $newUrlLink = '';
    public $newUrlTitle = '';
    public array $availableLabels = [];
    public array $availablePlatforms = [];
    #[Locked]
    public array $columns = []; // for list name
    public array $workspaceUsers = [];
    public bool $showProjectModal = false;
    public bool $showRichEditorModal = false;
    #[Url(as: 'task', except: null)]
    public ?int $urlTaskId = null;

    // Phase 1 & 2 PM State
    public string $manualTimeDate = '';
    public string $manualTimeStart = '';
    public string $manualTimeEnd = '';
    public string $newLinkRelation = 'blocked_by';
    public string $newLinkTargetTaskId = '';
    public string $linkSearchQuery = '';
    public string $revisionNote = '';

    public function mount(): void
    {
        if ($this->urlTaskId) {
            $this->openModal($this->urlTaskId);
            if (!$this->selectedProject) {
                $this->urlTaskId = null;
                \Flux::toast('Tugas tidak ditemukan atau Anda tidak memiliki akses.', variant: 'warning');
            }
        }
    }

    public function updatedShowProjectModal(bool $value): void
    {
        if (!$value) {
            $this->urlTaskId = null;
        }
    }

    public function updatedUrlTaskId(?int $value): void
    {
        if ($value) {
            $this->openModal($value);
            if ($this->selectedProject) {
                $this->dispatch('modal-show', name: 'task-detail');
            } else {
                $this->urlTaskId = null;
                $this->dispatch('modal-close', name: 'task-detail');
                \Flux::toast('Tugas tidak ditemukan atau Anda tidak memiliki akses.', variant: 'warning');
            }
        } else {
            $this->showProjectModal = false;
            $this->dispatch('modal-close', name: 'task-detail');
        }
    }

    // Triggered when opened
    #[\Livewire\Attributes\On('open-task-modal')]
    public function openModal($taskId, $columns = []) {
        $workspaceId = $this->getWorkspaceId();
        if ($workspaceId) {
            $this->columns = TaskWorkflowGuard::orderedColumns($workspaceId, $this->isWorkspaceAdminOrLeader());
        } else {
            $this->columns = [];
        }

        $this->loadTask($taskId);
        if (!$this->selectedProject) {
            $this->showProjectModal = false;
            $this->urlTaskId = null;
            $this->dispatch('modal-close', name: 'task-detail');
            $this->dispatch('task-loaded');
            return;
        }

        $this->availableLabels = TaskLabel::forWorkspace($workspaceId)->get()->toArray();
        $this->availablePlatforms = $workspaceId ? TaskPlatform::forWorkspace($workspaceId)->get()->toArray() : [];
        $this->newSubtaskTitle = '';
        $this->newComment = '';
        $this->manualTimeDate = now()->format('Y-m-d');
        $this->manualTimeStart = '';
        $this->manualTimeEnd = '';
        $this->newLinkTargetTaskId = '';
        $this->linkSearchQuery = '';
        $this->revisionNote = '';
        $this->urlTaskId = (int) $this->selectedProject['id'];
        $this->showProjectModal = true;
        $this->dispatch('task-loaded');
    }

    private function getWorkspaceId(): ?int
    {
        if (!$this->workspace) {
            return null;
        }

        return (int) (is_array($this->workspace) ? ($this->workspace['id'] ?? 0) : $this->workspace->id) ?: null;
    }

    private function getWorkspaceRole(): ?string
    {
        $user = auth()->user();
        $workspaceId = $this->getWorkspaceId();
        if (!$user || !$workspaceId) {
            return null;
        }

        $users = is_array($this->workspace)
            ? ($this->workspace['users'] ?? null)
            : ($this->workspace->relationLoaded('users') ? $this->workspace->users : null);

        if ($users !== null) {
            $member = collect($users)->firstWhere('id', $user->id);
            return is_array($member) ? ($member['pivot']['role'] ?? null) : ($member?->pivot?->role ?? null);
        }

        return Workspace::find($workspaceId)?->users()->where('user_id', $user->id)->first()?->pivot?->role;
    }

    private function isWorkspaceAdminOrLeader(): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        $ownerId = is_array($this->workspace) ? ($this->workspace['owner_id'] ?? null) : $this->workspace?->owner_id;
        $isWorkspaceOwner = $ownerId !== null && (int) $ownerId === (int) $user->id;
        $role = $this->getWorkspaceRole();

        return $isWorkspaceOwner || in_array($role, ['admin', 'leader'], true) || $user->hasRole(['Manager', 'Super Admin']);
    }

    private function canAccessWorkspaceTask(Task $task): bool
    {
        $user = auth()->user();
        $workspaceId = $this->getWorkspaceId();
        if (!$user || ($workspaceId && (int) $task->workspace_id !== $workspaceId)) {
            return false;
        }

        if ($this->isWorkspaceAdminOrLeader()) {
            return true;
        }

        $role = $this->getWorkspaceRole();
        if ($role === 'pengawas') {
            return !($task->workspaceColumn?->is_hidden ?? false);
        }

        if ($role !== 'member') {
            return false;
        }

        if ($task->workspaceColumn?->is_hidden) {
            return false;
        }

        return $task->assignees()->where('user_id', $user->id)->exists();
    }

    public function loadTask($taskId) {
        $workspaceId = $this->getWorkspaceId();
        $taskQuery = Task::with([
            'assignees', 
            'labels', 
            'keyResults.objective',
            'workspaceColumn',
            'subtasks' => fn ($q) => $this->applySubtaskTreeQuery($q), 
            'comments.user', 
            'comments.parent.user',
            'attachments', 
            'urls',
            'timeLogs.user',
            'linkedTo.toProject.workspaceColumn',
            'linkedFrom.fromProject.workspaceColumn',
            'activities.user'
        ]);

        if ($workspaceId) {
            $taskQuery->where('workspace_id', $workspaceId);
        }

        $task = $taskQuery->find($taskId);

        if ($task && $this->canAccessWorkspaceTask($task)) {
            // Normalize inconsistent states before loading
            $this->normalizeSubtaskStates($task->id);
            $task->refresh();
            $task->load([
                'assignees',
                'labels',
                'keyResults.objective',
                'workspaceColumn',
                'subtasks' => fn ($q) => $this->applySubtaskTreeQuery($q),
                'comments.user',
                'comments.parent.user',
                'attachments',
                'urls',
                'timeLogs.user',
                'linkedTo.toProject.workspaceColumn',
                'linkedFrom.fromProject.workspaceColumn',
                'activities.user'
            ]);

            // Catat waktu baca user (Read Receipt)
            $task->userReads()->syncWithoutDetaching([
                auth()->id() => ['last_read_at' => now()]
            ]);

            $hasAnyIncompleteBlocker = TaskWorkflowGuard::hasIncompleteBlockers($task);
            $this->selectedProject = $task->toArray();
            $this->selectedProject['_has_incomplete_blockers'] = $hasAnyIncompleteBlocker;
            $this->selectedProject['priority'] = Task::normalizePriority($this->selectedProject['priority'] ?? null);
            $this->tempDescription = (string) ($this->selectedProject['description'] ?? '');

            if (!$this->isWorkspaceAdminOrLeader()) {
                $this->selectedProject['linked_to'] = array_values(array_filter(
                    $this->selectedProject['linked_to'] ?? [],
                    fn ($lnk) => !(bool) ($lnk['to_project']['workspace_column']['is_hidden'] ?? false)
                ));
                $this->selectedProject['linked_from'] = array_values(array_filter(
                    $this->selectedProject['linked_from'] ?? [],
                    fn ($lnk) => !(bool) ($lnk['from_project']['workspace_column']['is_hidden'] ?? false)
                ));
            }
            
            // Sort time logs newest first
            if (isset($this->selectedProject['time_logs'])) {
                usort($this->selectedProject['time_logs'], fn($a, $b) => strtotime($b['created_at']) - strtotime($a['created_at']));
            }

            // Sort activities newest first
            if (isset($this->selectedProject['activities'])) {
                usort($this->selectedProject['activities'], function($a, $b) {
                    return strtotime($b['created_at']) - strtotime($a['created_at']);
                });
            }

            // Deduplicate URLs for display
            if (isset($this->selectedProject['urls'])) {
                $uniqueUrls = [];
                $seenUrls = [];
                foreach ($this->selectedProject['urls'] as $url) {
                    $normalized = rtrim(strtolower(str_replace(['http://', 'https://', 'www.'], '', $url['url'])), '/');
                    if (!in_array($normalized, $seenUrls)) {
                        $seenUrls[] = $normalized;
                        $uniqueUrls[] = $url;
                    }
                }
                $this->selectedProject['urls'] = $uniqueUrls;
            }
        } else {
            $this->selectedProject = null;
        }

        // Load users ONLY from current workspace for mentions
        if ($workspaceId) {
            $ws = Workspace::with(['users:id,name,email,avatar', 'owner:id,name,email,avatar'])->find($workspaceId);
            $members = $ws ? $ws->users->when($ws->owner, fn($c) => $c->push($ws->owner))->unique('id')->values() : collect();
            $this->workspaceUsers = $members->map(fn($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'avatar_url' => $u->avatar ? \Illuminate\Support\Facades\Storage::url($u->avatar) : null,
            ])->toArray();
        } else {
            $this->workspaceUsers = [];
        }
    }

    public function formatCommentContent($content) {
        if (empty($content)) return '';

        $normalized = str_replace(["\r\n", "\r"], "\n", (string) $content);
        $formatted = htmlspecialchars($normalized, ENT_QUOTES, 'UTF-8');

        // Format mentions @[User Name](user:id)
        $currentUserId = auth()->id();
        $formatted = preg_replace_callback('/@\[([^\]]+)\]\(user:(\d+)\)/', function ($matches) use ($currentUserId) {
            $name = $matches[1];
            $userId = (int) $matches[2];
            $isSelf = $currentUserId !== null && (int) $currentUserId === $userId;

            if ($isSelf) {
                return '<span class="inline-flex items-center gap-0.5 px-1.5 py-px mx-0.5 rounded-md text-[13px] font-semibold bg-amber-100/90 text-amber-900 border border-amber-300/90 ring-1 ring-amber-400/30 dark:bg-amber-500/20 dark:text-amber-200 dark:border-amber-500/40 align-baseline shadow-[0_1px_1px_rgba(0,0,0,0.03)]"><span class="text-amber-600 dark:text-amber-400 font-bold">@</span><span>' . $name . '</span></span>';
            }

            return '<span class="inline-flex items-center gap-0.5 px-1.5 py-px mx-0.5 rounded-md text-[13px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200/80 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 align-baseline shadow-[0_1px_1px_rgba(0,0,0,0.03)]"><span class="text-indigo-400 dark:text-indigo-400 font-bold">@</span><span>' . $name . '</span></span>';
        }, $formatted);

        // Format [attachment:path|name|isImage] + clean trailing blank lines so attachment card sits flush above text
        $attachmentPattern = '/\[attachment:([^|]+)\|([^|]+)\|([01])\](?:\s*\n){0,2}/';
        $formatted = preg_replace_callback($attachmentPattern, function($matches) {
            $rawPath = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
            $name = $matches[2];
            $isImage = $matches[3] === '1';
            $url = htmlspecialchars(\Illuminate\Support\Facades\Storage::disk('public')->url($rawPath), ENT_QUOTES, 'UTF-8');

            if ($isImage) {
                return '<div class="mb-2"><a href="'.$url.'" target="_blank" class="block w-full max-w-sm overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700 shadow-sm hover:opacity-95 transition-opacity"><img loading="lazy" src="'.$url.'" alt="'.$name.'" class="w-full h-auto object-cover"></a></div>';
            }

            return '<div class="mb-2 flex items-center gap-3 p-2.5 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-900/50 hover:bg-zinc-100/80 dark:hover:bg-zinc-800 transition-colors w-full max-w-sm group/att"><div class="p-2 bg-white dark:bg-zinc-800 rounded-lg shadow-sm border border-zinc-100 dark:border-zinc-700 text-indigo-500 dark:text-indigo-400 shrink-0"><svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg></div><a href="'.$url.'" target="_blank" class="truncate font-semibold text-xs text-zinc-700 dark:text-zinc-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors flex-1" title="'.$name.'">'.$name.'</a></div>';
        }, $formatted);

        // Find Markdown links [text](url)
        $formatted = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\s\)<]+)\)/i', '<a href="$2" target="_blank" rel="noopener noreferrer" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium">$1</a>', $formatted);

        // Convert bare URLs to links, ignoring existing HTML tags/elements
        $formatted = preg_replace_callback('/<a\b[^>]*>.*?<\/a>|<span\b[^>]*>.*?<\/span>|<[^>]+>|\bhttps?:\/\/[^\s<]+/is', function($matches) {
            if (str_starts_with($matches[0], '<')) {
                return $matches[0];
            }
            return '<a href="'.$matches[0].'" target="_blank" rel="noopener noreferrer" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium">'.$matches[0].'</a>';
        }, $formatted);

        return nl2br(trim($formatted));
    }

    public function formatCommentPreview($content, int $limit = 80): string
    {
        $text = (string) $content;
        $refFallback = null;
        $attachmentFallback = null;

        if (preg_match('/^\[REF:[^:]+:[A-Za-z0-9_-]+\|([^\]]+)\]\s*/', $text, $refMatch)) {
            $refFallback = 'Referensi: ' . trim($refMatch[1]);
            $text = preg_replace('/^\[REF:[^\]]+\]\s*/', '', $text);
        }

        $text = preg_replace_callback('/\[attachment:[^|]+\|([^|]+)\|([01])\]\s*/', function ($m) use (&$attachmentFallback) {
            $label = ($m[2] === '1' ? 'Gambar: ' : 'Lampiran: ') . trim($m[1]);
            if ($attachmentFallback === null) {
                $attachmentFallback = $label;
            }
            return '';
        }, $text);

        $text = preg_replace('/@\[([^\]]+)\]\(user:\d+\)/', '@$1', $text);
        $text = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\s\)]+)\)/i', '$1', $text);
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)));

        if ($text === '') {
            $text = $attachmentFallback ?? $refFallback ?? 'Komentar';
        }

        return \Illuminate\Support\Str::limit($text, $limit);
    }

    public function formatCommentForEdit($content): string
    {
        $text = (string) $content;
        $text = preg_replace('/^\[REF:[^\]]+\]\s*/', '', $text);
        $text = preg_replace('/^\[attachment:[^\]]+\]\s*/', '', $text);
        $text = preg_replace('/@\[([^\]]+)\]\(user:\d+\)/', '@$1', $text);

        return trim($text);
    }

    private function parseCommentMentions(string $content): string
    {
        $users = collect($this->workspaceUsers)
            ->filter(fn ($u) => !empty($u['name']) && !empty($u['id']))
            ->sortByDesc(fn ($u) => mb_strlen((string) $u['name']))
            ->values();

        $preserved = [];
        $content = preg_replace_callback('/@\[[^\]]+\]\(user:\d+\)/', function ($m) use (&$preserved) {
            $key = '__MENTION_TOKEN_' . count($preserved) . '__';
            $preserved[$key] = $m[0];
            return $key;
        }, $content);

        foreach ($users as $u) {
            $quotedName = preg_quote((string) $u['name'], '/');
            $tag = '@[' . $u['name'] . '](user:' . $u['id'] . ')';
            $content = preg_replace('/(?<=^|[\s(\[{"\'])@' . $quotedName . '(?=$|[\s.,!?:;\)\]}"\'])/iu', $tag, $content);
        }

        if (!empty($preserved)) {
            $content = strtr($content, $preserved);
        }

        return $content;
    }

    private function extractMentionedUserIds(string $parsedContent): array
    {
        if (preg_match_all('/@\[[^\]]+\]\(user:(\d+)\)/', $parsedContent, $matches)) {
            $workspaceIds = collect($this->workspaceUsers)->pluck('id')->map(fn ($id) => (int) $id)->all();
            return collect($matches[1])
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => in_array($id, $workspaceIds, true))
                ->unique()
                ->values()
                ->all();
        }

        return [];
    }

    private function canManageSubtaskItem(TaskSubtask $subtask): bool
    {
        if ($this->isWorkspaceAdminOrLeader()) {
            return true;
        }

        if (!$this->canEditSelectedTask()) {
            return false;
        }

        return $subtask->created_by !== null && (int) $subtask->created_by === (int) auth()->id();
    }

    private function hasForeignDescendant(TaskSubtask $subtask, int $userId): bool
    {
        $all = TaskSubtask::where('task_id', $subtask->task_id)->get(['id', 'parent_id', 'created_by']);
        $byParent = $all->groupBy('parent_id');
        $queue = [$subtask->id];

        while (!empty($queue)) {
            $curr = array_shift($queue);
            foreach ($byParent[$curr] ?? [] as $child) {
                if ($child->created_by === null || (int) $child->created_by !== $userId) {
                    return true;
                }
                $queue[] = $child->id;
            }
        }

        return false;
    }

    public function reorderSubtasks($itemId, $newParentId, $orderedIds): bool {
        if (!$this->canEditSelectedTask()) {
            \Flux::toast('Anda tidak memiliki izin untuk mengubah checklist.', variant: 'danger');
            return false;
        }

        $subtask = TaskSubtask::where('task_id', $this->selectedProject['id'])->find($itemId);
        if (!$subtask) return false;

        if (!$this->canManageSubtaskItem($subtask)) {
            $this->selectedProject['subtasks'] = $this->loadSubtasksArray($this->selectedProject['id']);
            \Flux::toast('Anda hanya dapat memindahkan item checklist buatan Anda sendiri.', variant: 'danger');
            return false;
        }

        $newParentId = empty($newParentId) ? null : $newParentId;
        
        // Basic safety: Prevent setting itself as parent
        if ((string)$newParentId === (string)$itemId) return false;

        // Prevent moving into its own descendants (Basic circular dependency check) & Validate Max Depth
        if ($newParentId) {
            $allSubtasks = TaskSubtask::where('task_id', $this->selectedProject['id'])->get()->keyBy('id')->toArray();
            $parentDepth = $this->getSubtaskDepthInMap($newParentId, $allSubtasks, $itemId);

            if ($parentDepth === null) {
                // Revert frontend changes if invalid move (circular or missing parent)
                $this->selectedProject['subtasks'] = $this->loadSubtasksArray($this->selectedProject['id']);
                return false;
            }
            
            // Hitung kedalaman maksimal dari item yang sedang dipindah
            $itemMaxDepth = $this->calculateSubtaskMaxDepth($itemId, $allSubtasks);
            
            // Jika kedalaman total melebihi 5, batalkan pergeseran!
            if ($parentDepth + $itemMaxDepth > 5) {
                // Revert state ke posisi semula
                $this->selectedProject['subtasks'] = $this->loadSubtasksArray($this->selectedProject['id']);
                // Kirim notifikasi error ke layar
                \Flux::toast('Maksimal 5 Level! Item yang digeser akan melebihi batas level terdalam.', variant: 'danger');
                return false;
            }
        }

        $subtask->update(['parent_id' => $newParentId]);

        foreach ($orderedIds as $index => $id) {
            TaskSubtask::where('task_id', $this->selectedProject['id'])
                ->where('id', $id)
                ->update(['position' => $index]);
        }

        $this->normalizeSubtaskStates($this->selectedProject['id']);
        $this->recordActivity($this->selectedProject['id'], 'Mengurutkan ulang sub-tugas');
        
        $this->selectedProject['subtasks'] = $this->loadSubtasksArray($this->selectedProject['id']);
        $this->broadcastTaskUpdated();

        return true;
    }

    private function canEditSelectedTask(): bool
    {
        $user = auth()->user();
        if (!$user || !$this->selectedProject) {
            return false;
        }

        $workspaceId = is_array($this->workspace) ? ($this->workspace['id'] ?? null) : $this->workspace?->id;
        if ($workspaceId && (int) ($this->selectedProject['workspace_id'] ?? 0) !== (int) $workspaceId) {
            return false;
        }

        $ownerId = is_array($this->workspace) ? ($this->workspace['owner_id'] ?? null) : $this->workspace?->owner_id;
        $isWorkspaceOwner = $ownerId !== null && (int) $ownerId === (int) $user->id;

        $users = is_array($this->workspace)
            ? ($this->workspace['users'] ?? null)
            : ($this->workspace && $this->workspace->relationLoaded('users') ? $this->workspace->users : null);

        $userRole = null;
        if ($users !== null) {
            $member = collect($users)->firstWhere('id', $user->id);
            $userRole = is_array($member) ? ($member['pivot']['role'] ?? null) : ($member?->pivot?->role ?? null);
        } elseif ($workspaceId) {
            $workspaceModel = \App\Models\Workspace::find($workspaceId);
            $userRole = $workspaceModel?->users()->where('user_id', $user->id)->first()?->pivot?->role;
        }

        $isSuperAdmin = $user->hasRole(['Manager', 'Super Admin']);
        if ($isWorkspaceOwner || in_array($userRole, ['admin', 'leader']) || $isSuperAdmin) {
            return true;
        }

        if ($userRole === 'pengawas') {
            return false;
        }

        $isAssignee = collect($this->selectedProject['assignees'] ?? [])->contains('id', $user->id);
        $colId = $this->selectedProject['workspace_column_id'] ?? null;
        $isTaskLocked = false;
        if ($colId) {
            $col = collect($this->columns)->firstWhere('id', $colId);
            $colType = $col['type'] ?? null;
            if ($colType === null) {
                $colType = \App\Models\WorkspaceColumn::where('id', $colId)->value('type') ?? 'normal';
            }
            if (in_array($colType, ['backlog', 'review', 'done', 'arsip'], true)) {
                $isTaskLocked = true;
            }
        }

        return $isAssignee && !$isTaskLocked;
    }

    private function getSubtaskDepthInMap($subtaskId, array $allSubtasks, $forbiddenId = null): ?int
    {
        $curr = $subtaskId;
        $visited = [];
        $depth = 0;

        for ($i = 0; $i < 100; $i++) {
            if (!$curr || !isset($allSubtasks[$curr])) {
                break;
            }
            if (($forbiddenId !== null && (string)$curr === (string)$forbiddenId) || isset($visited[$curr])) {
                return null;
            }
            $visited[$curr] = true;
            $depth++;
            $curr = $allSubtasks[$curr]['parent_id'] ?? null;
        }

        return $depth > 0 ? $depth : null;
    }

    private function applySubtaskTreeQuery($query)
    {
        return $query->with([
                'assignee:id,name,avatar',
                'children.assignee:id,name,avatar',
                'children.children.assignee:id,name,avatar',
                'children.children.children.assignee:id,name,avatar',
                'children.children.children.children.assignee:id,name,avatar',
            ])
            ->whereNull('parent_id')
            ->orderBy('position', 'asc')
            ->orderBy('created_at', 'asc');
    }

    private function calculateSubtaskMaxDepth($itemId, $allSubtasks) {
        $maxDepth = 1;
        foreach ($allSubtasks as $sub) {
            if ($sub['parent_id'] == $itemId) {
                $childDepth = 1 + $this->calculateSubtaskMaxDepth($sub['id'], $allSubtasks);
                if ($childDepth > $maxDepth) {
                    $maxDepth = $childDepth;
                }
            }
        }
        return $maxDepth;
    }

    private function normalizeSubtaskStates($taskId) {
        $allSubtasks = TaskSubtask::where('task_id', $taskId)->get()->keyBy('id')->toArray();
        
        $childMap = [];
        foreach ($allSubtasks as $id => $s) {
            $pid = $s['parent_id'];
            if ($pid) {
                $childMap[$pid][] = $id;
            }
        }
        
        $roots = array_filter($allSubtasks, fn($s) => is_null($s['parent_id']));
        
        $updates = [];
        foreach ($roots as $root) {
            $this->normalizeSubtaskMemory($root['id'], $allSubtasks, $childMap, $updates, []);
        }
        
        foreach ($updates as $id => $isCompleted) {
            TaskSubtask::where('id', $id)->update(['is_completed' => $isCompleted]);
        }
    }

    private function normalizeSubtaskMemory($id, &$allSubtasks, &$childMap, &$updates, $visited = []) {
        if (in_array($id, $visited)) return;
        $visited[] = $id;
        
        $children = $childMap[$id] ?? [];
        if (empty($children)) return; // leaf node
        
        // Bottom-up recursion
        foreach ($children as $cid) {
            $this->normalizeSubtaskMemory($cid, $allSubtasks, $childMap, $updates, $visited);
        }
        
        $allCompleted = true;
        foreach ($children as $cid) {
            $childCompleted = $updates[$cid] ?? $allSubtasks[$cid]['is_completed'];
            if (!$childCompleted) {
                $allCompleted = false;
                break;
            }
        }
        
        if ($allSubtasks[$id]['is_completed'] != $allCompleted) {
            $updates[$id] = $allCompleted;
        }
    }



    public function recordActivity($taskId, $description) {
        TaskActivity::create([
            'task_id' => $taskId,
            'user_id' => auth()->id(),
            'action' => 'update',
            'description' => $description
        ]);
    }
    
    public function copyChecklistFrom($sourceTaskId) {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;

        $workspaceId = is_array($this->workspace) ? ($this->workspace['id'] ?? null) : $this->workspace?->id;
        $sourceTask = Task::where('workspace_id', $workspaceId)->find($sourceTaskId);
        if (!$sourceTask) return;
        
        $sourceSubtasks = TaskSubtask::where('task_id', $sourceTask->id)
            ->whereNull('parent_id')
            ->orderBy('position', 'asc')
            ->orderBy('created_at', 'asc')
            ->get();
        if ($sourceSubtasks->isEmpty()) return;

        $nextPosition = (TaskSubtask::where('task_id', $this->selectedProject['id'])
            ->whereNull('parent_id')
            ->max('position') ?? -1) + 1;

        foreach ($sourceSubtasks as $rootSub) {
            $newRoot = TaskSubtask::create([
                'task_id' => $this->selectedProject['id'],
                'created_by' => auth()->id(),
                'parent_id' => null,
                'position' => $nextPosition++,
                'title' => $rootSub->title,
                'is_completed' => false,
                'requires_input' => $rootSub->requires_input,
                'input_value' => null
            ]);

            $children = TaskSubtask::where('parent_id', $rootSub->id)
                ->orderBy('position', 'asc')
                ->orderBy('created_at', 'asc')
                ->get();
            if ($children->isNotEmpty()) {
                $this->duplicateSubtasksRecursively($children, $newRoot->id, $this->selectedProject['id'], 2);
            }
        }
        
        $this->recordActivity($this->selectedProject['id'], 'Menyalin checklist dari task lain.');
        
        $this->loadTask($this->selectedProject['id']);
        $this->broadcastTaskUpdated();
        $this->dispatch('kanban-reinit');
    }

    public function saveChecklistAsTemplate(string $name): bool
    {
        if (!$this->isWorkspaceAdminOrLeader()) return false;

        $workspaceId = $this->getWorkspaceId();
        $taskId = $this->selectedProject['id'] ?? null;
        if (!$workspaceId || !$taskId) return false;

        $trimmed = trim($name);
        if ($trimmed === '') {
            \Flux::toast('Nama template wajib diisi.', variant: 'warning');
            return false;
        }

        $subtasks = $this->loadSubtasksArray($taskId);
        if (empty($subtasks)) {
            \Flux::toast('Checklist masih kosong, tidak ada item untuk disimpan.', variant: 'warning');
            return false;
        }

        $tree = $this->buildTemplateTree($subtasks);
        $count = $this->countTemplateItems($tree);

        ChecklistTemplate::create([
            'workspace_id' => $workspaceId,
            'created_by' => auth()->id(),
            'name' => mb_substr($trimmed, 0, 120),
            'items' => $tree,
            'item_count' => $count,
        ]);

        \Flux::toast("Template '{$trimmed}' berhasil disimpan ({$count} item).", variant: 'success');
        return true;
    }

    public function applyChecklistTemplate(int $templateId): void
    {
        if (!$this->isWorkspaceAdminOrLeader()) return;

        $workspaceId = $this->getWorkspaceId();
        $taskId = $this->selectedProject['id'] ?? null;
        if (!$workspaceId || !$taskId) return;

        $template = ChecklistTemplate::where('workspace_id', $workspaceId)->find($templateId);
        if (!$template || empty($template->items)) return;

        $nextPosition = (TaskSubtask::where('task_id', $taskId)
            ->whereNull('parent_id')
            ->max('position') ?? -1) + 1;

        $this->insertTemplateItemsRecursively($template->items, null, $taskId, 1, $nextPosition);

        $this->recordActivity($taskId, 'Menerapkan template checklist: ' . $template->name);
        $this->loadTask($taskId);
        $this->broadcastTaskUpdated();
        $this->dispatch('kanban-reinit');
        \Flux::toast("Template '{$template->name}' diterapkan.", variant: 'success');
    }

    public function deleteChecklistTemplate(int $templateId): void
    {
        if (!$this->isWorkspaceAdminOrLeader()) return;

        $workspaceId = $this->getWorkspaceId();
        if (!$workspaceId) return;

        $template = ChecklistTemplate::where('workspace_id', $workspaceId)->find($templateId);
        if (!$template) return;

        $name = $template->name;
        $template->delete();
        \Flux::toast("Template '{$name}' dihapus.", variant: 'success');
    }

    private function buildTemplateTree(array $subtasks, int $depth = 1): array
    {
        if ($depth > 5) return [];

        $tree = [];
        foreach ($subtasks as $sub) {
            $children = !empty($sub['children']) && is_array($sub['children'])
                ? $this->buildTemplateTree($sub['children'], $depth + 1)
                : [];

            $tree[] = [
                'title' => (string) ($sub['title'] ?? ''),
                'requires_input' => (bool) ($sub['requires_input'] ?? false),
                'children' => $children,
            ];
        }

        return $tree;
    }

    private function countTemplateItems(array $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            $total++;
            if (!empty($item['children']) && is_array($item['children'])) {
                $total += $this->countTemplateItems($item['children']);
            }
        }
        return $total;
    }

    private function insertTemplateItemsRecursively(array $items, ?int $parentId, int $taskId, int $depth = 1, int $startPos = 0): void
    {
        if ($depth > 5) return;

        $pos = $startPos;
        foreach ($items as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') continue;

            $created = TaskSubtask::create([
                'task_id' => $taskId,
                'created_by' => auth()->id(),
                'parent_id' => $parentId,
                'position' => $pos++,
                'title' => $title,
                'is_completed' => false,
                'requires_input' => (bool) ($item['requires_input'] ?? false),
                'input_value' => null,
            ]);

            if (!empty($item['children']) && is_array($item['children']) && $depth < 5) {
                $this->insertTemplateItemsRecursively($item['children'], $created->id, $taskId, $depth + 1, 0);
            }
        }
    }
    
    public function renameSubtask($subtaskId, $newTitle) {
        if (!$this->canEditSelectedTask()) return;
        
        $newTitle = trim($newTitle);
        if (empty($newTitle)) return;
        
        $subtask = TaskSubtask::where('task_id', $this->selectedProject['id'])->find($subtaskId);
        if (!$subtask || $subtask->title === $newTitle) return;
        if (!$this->canManageSubtaskItem($subtask)) {
            \Flux::toast('Anda hanya dapat mengubah item checklist buatan Anda sendiri.', variant: 'danger');
            return;
        }

        $subtask->update(['title' => $newTitle]);
        $this->recordActivity($this->selectedProject['id'], "Mengubah nama checklist menjadi '{$newTitle}'");
        
        // Lightweight reload: hanya perbarui array subtasks di selectedProject
        // tanpa memanggil normalizeSubtaskStates yang berat/rekursif
        $this->selectedProject['subtasks'] = $this->loadSubtasksArray($this->selectedProject['id']);
        $this->broadcastTaskUpdated();
    }
    
    private function loadSubtasksArray($taskId) {
        return $this->applySubtaskTreeQuery(
            TaskSubtask::where('task_id', $taskId)
        )->get()->toArray();
    }
    
    public function duplicateSubtask($subtaskId) {
        if (!$this->canEditSelectedTask()) return;
        
        $sourceSubtask = TaskSubtask::where('task_id', $this->selectedProject['id'])->find($subtaskId);
        if (!$sourceSubtask) return;
        if (!$this->canManageSubtaskItem($sourceSubtask)) {
            \Flux::toast('Anda hanya dapat menyalin item checklist buatan Anda sendiri.', variant: 'danger');
            return;
        }

        $allSubtasks = TaskSubtask::where('task_id', $this->selectedProject['id'])->get()->keyBy('id')->toArray();
        $sourceDepth = $this->getSubtaskDepthInMap($sourceSubtask->id, $allSubtasks) ?? 1;

        $nextPosition = (TaskSubtask::where('task_id', $this->selectedProject['id'])
            ->where('parent_id', $sourceSubtask->parent_id)
            ->max('position') ?? -1) + 1;
        
        $newSubtask = TaskSubtask::create([
            'task_id' => $this->selectedProject['id'],
            'created_by' => auth()->id(),
            'parent_id' => $sourceSubtask->parent_id,
            'position' => $nextPosition,
            'title' => $sourceSubtask->title . ' (Copy)',
            'is_completed' => false,
            'requires_input' => $sourceSubtask->requires_input,
            'input_value' => null
        ]);
            
        $children = TaskSubtask::where('parent_id', $sourceSubtask->id)
            ->orderBy('position', 'asc')
            ->orderBy('created_at', 'asc')
            ->get();
        if ($children->isNotEmpty() && $sourceDepth < 5) {
            $this->duplicateSubtasksRecursively($children, $newSubtask->id, $this->selectedProject['id'], $sourceDepth + 1);
        }
        
        $this->loadTask($this->selectedProject['id']);
        $this->recordActivity($this->selectedProject['id'], 'Menduplikasi checklist: ' . $sourceSubtask->title);
        $this->broadcastTaskUpdated();
    }
    
    private function duplicateSubtasksRecursively($subtasks, $newParentId, $targetTaskId, int $depth = 1) {
        if ($depth > 5) return;

        foreach ($subtasks as $sub) {
            $newSub = TaskSubtask::create([
                'task_id' => $targetTaskId,
                'created_by' => auth()->id(),
                'parent_id' => $newParentId,
                'position' => $sub->position ?? 0,
                'title' => $sub->title,
                'is_completed' => false, // reset status
                'requires_input' => $sub->requires_input,
                'input_value' => null // reset input
            ]);
            
            $children = TaskSubtask::where('parent_id', $sub->id)
                ->orderBy('position', 'asc')
                ->orderBy('created_at', 'asc')
                ->get();
            if ($children->isNotEmpty() && $depth < 5) {
                $this->duplicateSubtasksRecursively($children, $newSub->id, $targetTaskId, $depth + 1);
            }
        }
    }

    /**
     * Dispatch Livewire event (untuk update komponen lokal)
     * DAN broadcast ke Pusher dengan task_id (untuk sinkronisasi user lain di workspace yang sama).
     * Menyertakan task_id agar client penerima bisa filter: hanya reload modal jika task yang sama sedang dibuka.
     */
    private function broadcastTaskUpdated(string $action = 'task_updated'): void
    {
        if ($this->selectedProject) {
            $taskModel = Task::find($this->selectedProject['id']);
            if ($taskModel) {
                $taskModel->update(['last_significant_update_at' => now()]);
                // Otomatis baca juga untuk pembuat perubahan
                $taskModel->userReads()->syncWithoutDetaching([
                    auth()->id() => ['last_read_at' => now()]
                ]);
            }
        }

        $this->dispatch('task-updated');
        if ($this->workspace && $this->selectedProject) {
            $taskId = $this->selectedProject['id'] ?? null;
            $latestActivity = TaskActivity::where('task_id', $taskId)->latest()->first();
            $message = $latestActivity ? $latestActivity->description : 'Memperbarui tugas';

            $assigneeIds = [];
            if (isset($this->selectedProject['assignees']) && is_array($this->selectedProject['assignees'])) {
                $assigneeIds = collect($this->selectedProject['assignees'])->pluck('id')->toArray();
            }

            WorkspaceTaskUpdated::safeDispatch(
                is_array($this->workspace) ? $this->workspace['id'] : $this->workspace->id,
                $action,
                [
                    'task_id' => $taskId,
                    'user'    => auth()->user()->name,
                    'user_avatar' => auth()->user()->avatar ? \Illuminate\Support\Facades\Storage::url(auth()->user()->avatar) : null,
                    'message' => $message,
                    'assignee_ids' => $assigneeIds
                ]  // rich payload: task_id untuk smart filter di client + info toast
            );
        }
    }

    public function updateProjectField($field, $value) {
        if (!$this->canEditSelectedTask()) return;

        $allowedFields = ['title', 'description', 'priority', 'due_date', 'start_date', 'platform', 'budget', 'estimated_minutes', 'workspace_column_id'];
        if (!in_array($field, $allowedFields, true)) return;

        $leaderOnlyFields = ['title', 'description', 'priority', 'due_date', 'start_date', 'platform', 'budget', 'estimated_minutes'];
        if (in_array($field, $leaderOnlyFields, true) && !$this->isWorkspaceAdminOrLeader()) {
            \Flux::toast('Hanya Leader/Admin yang dapat mengubah pengaturan ini.', variant: 'danger');
            return;
        }

        $task = Task::where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if (!$task) return;

        if ($field === 'title' && empty(trim((string) $value))) {
            return;
        }

        if ($field === 'priority') {
            if ($value === 'medium') {
                $value = 'normal';
            }
            if (!in_array($value, ['critical', 'high', 'normal', 'low'], true)) {
                return;
            }
        }

        if ($field === 'estimated_minutes') {
            $value = ($value === '' || $value === null) ? null : max(0, min(100000, (int) $value));
        }

        if (in_array($field, ['due_date', 'start_date'], true) && !empty($value)) {
            try {
                $value = Carbon::parse($value)->format('Y-m-d');
            } catch (\Throwable) {
                return;
            }

            if ($field === 'start_date' && $task->due_date && Carbon::parse($value)->gt($task->due_date)) {
                \Flux::toast('Start date tidak boleh melebihi due date.', variant: 'warning');
                return;
            }
            if ($field === 'due_date' && $task->start_date && Carbon::parse($value)->lt($task->start_date)) {
                \Flux::toast('Due date tidak boleh lebih awal dari start date.', variant: 'warning');
                return;
            }
        }

        if ($field === 'description') {
            $value = HtmlSanitizer::clean($value);
        }

        $updatePayload = [$field => ($value === '' || $value === null) ? null : $value];
        $columnMoved = false;
        $movedTargetCol = null;

        if ($field === 'workspace_column_id') {
            $user = auth()->user();
            if (!$user) return;

            $isAdminOrLeader = $this->isWorkspaceAdminOrLeader();
            $isObserver = $this->getWorkspaceRole() === 'pengawas';
            $moveEval = TaskWorkflowGuard::evaluateMove(
                $task,
                (int) $value,
                $user,
                $isAdminOrLeader,
                $isObserver,
                false
            );

            if (!$moveEval['allowed']) {
                \Flux::toast($moveEval['reason'] ?? 'Anda tidak memiliki izin memindahkan task ini.', variant: 'danger');
                return;
            }

            $movedTargetCol = $moveEval['target_column'];
            $isMovingToDone = ($movedTargetCol['type'] ?? 'normal') === 'done';
            $updatePayload['completed_at'] = $isMovingToDone ? now() : null;
            $updatePayload['last_significant_update_at'] = now();
            $columnMoved = (int) $task->workspace_column_id !== (int) $movedTargetCol['id'];
        }

        $task->update($updatePayload);

        if ($columnMoved && $movedTargetCol) {
            TaskWorkflowGuard::stopActiveTimersIfEnteringLockedStage($task, $movedTargetCol, (int) auth()->id());
            $task->recalculateLinkedKeyResults();
            $wipLimit = isset($movedTargetCol['wip_limit']) && (int) $movedTargetCol['wip_limit'] > 0 ? (int) $movedTargetCol['wip_limit'] : null;
            if ($wipLimit !== null) {
                $currentCount = Task::where('workspace_id', $task->workspace_id)
                    ->where('workspace_column_id', (int) $movedTargetCol['id'])
                    ->count();
                if ($currentCount > $wipLimit) {
                    \Flux::toast("Peringatan WIP Limit: kolom '{$movedTargetCol['title']}' kini berisi {$currentCount}/{$wipLimit} task.", variant: 'warning');
                }
            }
        }
        
        if ($field === 'title') {
            $this->recordActivity($task->id, 'Mengubah judul task menjadi: ' . $value);
        } elseif ($field === 'workspace_column_id' && $movedTargetCol) {
            $this->recordActivity($task->id, 'Memindahkan tugas ke kolom ' . $movedTargetCol['title']);
        } else {
            $this->recordActivity($task->id, "Memperbarui {$field} tugas");
        }
        
        $this->loadTask($task->id);
        $this->dispatch('kanban-reinit');
        $this->broadcastTaskUpdated();
    }

    public function copyTask() {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $task = Task::with(['labels', 'assignees'])->where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if ($task) {
            $newTask = $task->replicate();
            $newTask->title = $newTask->title . ' (Copy)';
            $newTask->completed_at = null;
            $newTask->save();

            // Copy labels
            $newTask->labels()->sync($task->labels->pluck('id'));
            
            // Copy assignees
            $newTask->assignees()->sync($task->assignees->pluck('id'));

            $this->broadcastTaskUpdated();
            $this->showProjectModal = false;
            $this->urlTaskId = null;
        }
    }

    public function archiveTask(): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $task = Task::where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if (!$task) return;

        $archiveCol = WorkspaceColumn::where('workspace_id', $task->workspace_id)
            ->where('type', 'arsip')
            ->first();

        if (!$archiveCol) {
            $maxPos = WorkspaceColumn::where('workspace_id', $task->workspace_id)->max('position') ?? -1;
            $archiveCol = WorkspaceColumn::create([
                'workspace_id' => $task->workspace_id,
                'title' => 'Arsip',
                'color' => 'zinc',
                'position' => $maxPos + 1,
                'type' => 'arsip',
                'is_hidden' => true,
            ]);
        }

        $task->update([
            'workspace_column_id' => $archiveCol->id,
            'last_significant_update_at' => now(),
        ]);
        TaskWorkflowGuard::stopActiveTimersIfEnteringLockedStage($task, $archiveCol->toArray(), (int) auth()->id());
        $task->recalculateLinkedKeyResults();
        $this->recordActivity($task->id, 'Mengarsipkan tugas ke kolom ' . $archiveCol->title);
        $this->broadcastTaskUpdated('task_moved');
        $this->showProjectModal = false;
        $this->urlTaskId = null;
        \Flux::toast('Tugas berhasil diarsipkan.', variant: 'success');
    }

    public function softDeleteTask(): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $task = Task::where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if (!$task) return;

        $taskTitle = $task->title;
        $this->recordActivity($task->id, "Memindahkan tugas '{$taskTitle}' ke Trash");
        $task->delete();
        $task->recalculateLinkedKeyResults();

        $this->selectedProject = null;
        $this->showProjectModal = false;
        $this->urlTaskId = null;
        $this->dispatch('task-updated');
        $this->dispatch('kanban-reinit');
        \Flux::toast('Tugas dipindahkan ke Trash.', variant: 'success');
    }

    public function approveReviewTask(): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $task = Task::where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if (!$task) return;

        $doneCol = WorkspaceColumn::where('workspace_id', $task->workspace_id)
            ->where('type', 'done')
            ->whereDoesntHave('children')
            ->orderBy('position')
            ->first();

        if (!$doneCol) {
            \Flux::toast('Belum ada kolom bertipe Done di workspace ini.', variant: 'warning');
            return;
        }

        $task->update([
            'workspace_column_id' => $doneCol->id,
            'completed_at' => now(),
            'last_significant_update_at' => now(),
        ]);
        TaskWorkflowGuard::stopActiveTimersIfEnteringLockedStage($task, $doneCol->toArray(), (int) auth()->id());
        $task->recalculateLinkedKeyResults();
        $this->recordActivity($task->id, 'Menyetujui review & memindahkan tugas ke ' . $doneCol->title);
        $this->loadTask($task->id);
        $this->dispatch('kanban-reinit');
        $this->broadcastTaskUpdated('task_moved');
        \Flux::toast('Review disetujui! Tugas selesai.', variant: 'success');
    }

    public function requestRevisionTask(): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $task = Task::with(['assignees', 'workspace'])->where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if (!$task) return;

        $note = trim($this->revisionNote);
        if ($note === '') {
            \Flux::toast('Tuliskan catatan revisi terlebih dahulu.', variant: 'warning');
            return;
        }

        $workCol = WorkspaceColumn::where('workspace_id', $task->workspace_id)
            ->where('type', 'normal')
            ->whereDoesntHave('children')
            ->orderByDesc('position')
            ->first()
            ?? WorkspaceColumn::where('workspace_id', $task->workspace_id)
                ->where('id', '!=', $task->workspace_column_id)
                ->whereDoesntHave('children')
                ->orderBy('position')
                ->first();

        if ($workCol) {
            $task->update([
                'workspace_column_id' => $workCol->id,
                'completed_at' => null,
                'last_significant_update_at' => now(),
            ]);
            $task->recalculateLinkedKeyResults();
        }

        TaskComment::create([
            'task_id' => $task->id,
            'user_id' => auth()->id(),
            'content' => "[REVISI] {$note}",
        ]);

        $actor = auth()->user();
        foreach ($task->assignees as $assignee) {
            if ((int) $assignee->id !== (int) $actor->id) {
                WorkspaceNotificationService::send(
                    $assignee,
                    new TaskCommentedNotification($task, $actor, "[REVISI] {$note}", false)
                );
            }
        }

        $this->recordActivity($task->id, 'Meminta revisi & mengembalikan tugas: ' . \Illuminate\Support\Str::limit($note, 60));
        $this->revisionNote = '';
        $this->loadTask($task->id);
        $this->dispatch('kanban-reinit');
        $this->broadcastTaskUpdated('task_moved');
        \Flux::toast('Permintaan revisi dikirim.', variant: 'info');
    }

    public function saveRichDescription() {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $cleaned = HtmlSanitizer::clean($this->tempDescription);
        $this->updateProjectField('description', $cleaned);
        
        // Extract URLs from description
        $this->extractUrlsFromText((string) $cleaned, $this->selectedProject['id']);
        $this->loadTask($this->selectedProject['id']);
        
        $this->showRichEditorModal = false;
    }

    public function savePlainDescription(string $content): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $cleaned = HtmlSanitizer::clean(trim($content));
        $this->updateProjectField('description', $cleaned);
        $this->extractUrlsFromText((string) $cleaned, $this->selectedProject['id']);
        $this->loadTask($this->selectedProject['id']);
    }

    public function openRichEditor($currentDescription) {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $this->tempDescription = $currentDescription;
        $this->showRichEditorModal = true;
    }

    public function extractUrlsFromText($text, $taskId) {
        // Strip mention tags @[Name](user:123) before link extraction so they don't become fake TaskUrls
        $text = preg_replace('/@\[[^\]]+\]\(user:\d+\)/', '', (string) $text);
        // Extract <a href="..."> from HTML before stripping tags
        if (preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $text, $htmlLinks, PREG_SET_ORDER)) {
            foreach ($htmlLinks as $link) {
                $href = trim($link[1]);
                if (preg_match('/^https?:\/\//i', $href) && filter_var($href, FILTER_VALIDATE_URL)) {
                    $label = trim(strip_tags($link[2])) ?: null;
                    if (!TaskUrl::where('task_id', $taskId)->where('url', $href)->exists()) {
                        TaskUrl::create(['task_id' => $taskId, 'user_id' => auth()->id(), 'title' => $label, 'url' => $href]);
                    }
                }
            }
        }

        $text = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</li>'], "\n", $text));
        $lines = explode("\n", trim($text));
        
        // Pola URL yang lebih kuat (mendukung http://, https://, IP, localhost, dll)
        $urlPattern = '/(?<!@)\b(?:https?:\/\/[\w\.\-\:]+(?:\/[^\s\]<\)*]*)?|(?:www\.)?(?:[a-zA-Z0-9\-]+\.)+[a-zA-Z]{2,}(?:\/[^\s\]<\)*]*)?)/i';
        
        foreach ($lines as $line) {
            // Check for markdown links [label](https://...)
            if (preg_match_all('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/i', $line, $mdMatches, PREG_SET_ORDER)) {
                foreach ($mdMatches as $match) {
                    $title = trim($match[1]);
                    $tempUrl = rtrim($match[2], '.,!?)');
                    if (filter_var($tempUrl, FILTER_VALIDATE_URL) && !in_array(strtolower(pathinfo(parse_url($tempUrl, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION)), ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'png', 'jpg', 'jpeg', 'gif', 'zip', 'rar', 'csv'])) {
                        if (!TaskUrl::where('task_id', $taskId)->where('url', $tempUrl)->exists()) {
                            TaskUrl::create(['task_id' => $taskId, 'user_id' => auth()->id(), 'title' => $title, 'url' => $tempUrl]);
                        }
                    }
                    $line = str_replace($match[0], '', $line);
                }
            }
            
            // Check for bare URLs
            if (preg_match_all($urlPattern, $line, $matches, PREG_OFFSET_CAPTURE)) {
                $lastOffset = 0;
                foreach ($matches[0] as $match) {
                    $foundUrl = rtrim($match[0], '.,!?)');
                    $offset = $match[1];
                    
                    // Text before URL since the last URL
                    $textBefore = trim(substr($line, $lastOffset, $offset - $lastOffset));
                    $title = trim(preg_replace('/[:\-\>]+$/', '', $textBefore)) ?: null;
                    
                    $tempUrl = preg_match('/^https?:\/\//i', $foundUrl) ? $foundUrl : 'https://' . $foundUrl;
                    if (filter_var($tempUrl, FILTER_VALIDATE_URL) && !in_array(strtolower(pathinfo(parse_url($tempUrl, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION)), ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'png', 'jpg', 'jpeg', 'gif', 'zip', 'rar', 'csv'])) {
                        if (!TaskUrl::where('task_id', $taskId)->where('url', $tempUrl)->exists()) {
                            TaskUrl::create(['task_id' => $taskId, 'user_id' => auth()->id(), 'title' => $title, 'url' => $tempUrl]);
                        }
                    }
                    $lastOffset = $offset + strlen($match[0]);
                }
            }
        }
    }

    public function addComment() {
        if (!$this->selectedProject) return;
        if (empty(trim($this->newComment)) && !$this->commentAttachmentFile) return;
        
        $task = Task::with('workspaceColumn')->where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if ($task && $this->canAccessWorkspaceTask($task)) {
            // Parse mentions @username to @[username](user:id)
            $parsedContent = $this->parseCommentMentions($this->newComment);

            // Handle attachment
            if ($this->commentAttachmentFile) {
                $this->validate([
                    'commentAttachmentFile' => ['file', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,txt,zip', 'max:10240'],
                ]);
                $path = $this->commentAttachmentFile->store('attachments', 'public');
                $safeName = str_replace('|', '-', $this->commentAttachmentFile->getClientOriginalName());
                
                // Add to main Task Attachments
                TaskAttachment::create([
                    'task_id' => $task->id,
                    'user_id' => auth()->id(),
                    'file_name' => $safeName,
                    'file_path' => $path,
                    'file_type' => $this->commentAttachmentFile->getMimeType(),
                    'file_size' => $this->commentAttachmentFile->getSize()
                ]);

                // Prepend to comment content so file appears above text
                $mime = (string) $this->commentAttachmentFile->getMimeType();
                $isImage = str_starts_with($mime, 'image/') ? '1' : '0';
                $parsedContent = "[attachment:{$path}|{$safeName}|{$isImage}]\n\n" . $parsedContent;
            }
            if ($this->referenceItem) {
                $parsedContent = $this->referenceItem['markdown'] . "\n\n" . $parsedContent;
            }

            $parentId = null;
            if ($this->replyToCommentId) {
                $parentId = TaskComment::where('task_id', $task->id)->whereKey($this->replyToCommentId)->value('id');
            }

            $comment = TaskComment::create([
                'task_id' => $task->id,
                'user_id' => auth()->id(),
                'parent_id' => $parentId,
                'content' => trim($parsedContent)
            ]);

            // Notify task assignees, parent comment author, and mentioned workspace members
            $actor = auth()->user();
            $task->loadMissing(['assignees', 'workspace']);
            $parentAuthorId = $comment->parent_id ? TaskComment::whereKey($comment->parent_id)->value('user_id') : null;
            $recipients = $task->assignees->keyBy('id');
            if ($parentAuthorId && !$recipients->has($parentAuthorId)) {
                $parentUser = User::find($parentAuthorId);
                if ($parentUser) {
                    $recipients->put($parentUser->id, $parentUser);
                }
            }
            $mentionedUserIds = $this->extractMentionedUserIds($parsedContent);
            if (!empty($mentionedUserIds)) {
                User::whereIn('id', $mentionedUserIds)->get()->each(function ($mentionedUser) use ($recipients) {
                    if (!$recipients->has($mentionedUser->id)) {
                        $recipients->put($mentionedUser->id, $mentionedUser);
                    }
                });
            }
            foreach ($recipients as $recipient) {
                if ((int) $recipient->id === (int) $actor->id) {
                    continue;
                }
                $isReply = $parentAuthorId && (int) $recipient->id === (int) $parentAuthorId;
                WorkspaceNotificationService::send(
                    $recipient,
                    new TaskCommentedNotification($task, $actor, $this->newComment, $isReply)
                );
            }
            
            // Extract URLs from comment and add to TaskUrls
            $this->extractUrlsFromText($parsedContent, $task->id);
            
            $commentPreview = \Illuminate\Support\Str::limit(trim(strip_tags($this->newComment)), 60);
            if (!empty($commentPreview)) {
                $this->recordActivity($task->id, 'Menambahkan komentar: "' . $commentPreview . '"');
            } else {
                $this->recordActivity($task->id, 'Menambahkan lampiran pada komentar');
            }
            $this->newComment = '';
            $this->replyToCommentId = null;
            $this->referenceItem = null;
            $this->commentAttachmentFile = null;
            $this->loadTask($task->id);
            $this->broadcastTaskUpdated('comment_added');
        }
    }

    public function cancelReply() {
        $this->replyToCommentId = null;
    }

    public function setReference($type, $scrollId, $title) {
        $safeScrollId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $scrollId);
        $this->referenceItem = [
            'type' => $type,
            'title' => $title,
            'scrollId' => $safeScrollId,
            'markdown' => "[REF:{$type}:{$safeScrollId}|" . str_replace(['|', ']'], '', $title) . "]"
        ];
        $this->dispatch('focus-comment-textarea');
    }

    public function cancelReference() {
        $this->referenceItem = null;
    }

    public function editComment($commentId, $newContent) {
        $comment = TaskComment::where('task_id', $this->selectedProject['id'] ?? 0)->find($commentId);
        if (!$comment) return;

        // Only the author can edit
        if ((int) $comment->user_id !== (int) auth()->id()) return;

        $prefixes = [];
        $existing = (string) $comment->content;
        if (preg_match('/^(\[REF:[^\]]+\]\s*)/', $existing, $refMatch) && !str_starts_with(trim($newContent), '[REF:')) {
            $prefixes[] = trim($refMatch[1]);
            $existing = substr($existing, strlen($refMatch[1]));
        }
        if (preg_match('/^(\[attachment:[^\]]+\]\s*)/', $existing, $attMatch) && !str_contains($newContent, '[attachment:')) {
            $prefixes[] = trim($attMatch[1]);
        }

        $trimmedBody = trim((string) $newContent);
        if ($trimmedBody === '' && empty($prefixes)) return;

        $parsedBody = $trimmedBody !== '' ? $this->parseCommentMentions($trimmedBody) : '';
        $finalContent = trim(implode("\n\n", array_filter([...$prefixes, $parsedBody], fn ($part) => $part !== '')));

        $comment->update(['content' => $finalContent]);
        $this->recordActivity($comment->task_id, 'Mengedit komentar');
        
        // Extract URLs from edited comment
        $this->extractUrlsFromText($finalContent, $comment->task_id);
        
        $this->loadTask($comment->task_id);
        $this->broadcastTaskUpdated();
    }

    public function deleteComment($commentId) {
        $comment = TaskComment::where('task_id', $this->selectedProject['id'] ?? 0)->find($commentId);
        if (!$comment) return;

        // Only the author can delete
        if ((int) $comment->user_id !== (int) auth()->id()) return;

        $taskId = $comment->task_id;
        $comment->delete();
        $this->recordActivity($taskId, 'Menghapus komentar');
        $this->loadTask($taskId);
        $this->broadcastTaskUpdated();
    }

    public function uploadAttachment() {
        if (!$this->attachmentFile || !$this->canEditSelectedTask()) return;

        $this->validate([
            'attachmentFile' => ['file', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,txt,zip', 'max:10240'],
        ]);

        $task = Task::where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if ($task) {
            $path = $this->attachmentFile->store('attachments', 'public');
            
            TaskAttachment::create([
                'task_id' => $task->id,
                'user_id' => auth()->id(),
                'file_path' => $path,
                'file_name' => $this->attachmentFile->getClientOriginalName(),
                'file_type' => $this->attachmentFile->getMimeType(),
                'file_size' => $this->attachmentFile->getSize()
            ]);

            $this->recordActivity($task->id, "Mengunggah lampiran: " . $this->attachmentFile->getClientOriginalName());
            $this->attachmentFile = null;
            $this->loadTask($task->id);
            $this->broadcastTaskUpdated();
        }
    }
    
    public function addUrl() {
        if (!$this->canEditSelectedTask() || empty(trim($this->newUrlLink))) return;
        
        $task = Task::where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if ($task) {
            $inputUrl = trim($this->newUrlLink);
            $finalUrl = preg_match('/^https?:\/\//i', $inputUrl) ? $inputUrl : 'https://' . $inputUrl;
            if (!filter_var($finalUrl, FILTER_VALIDATE_URL)) {
                \Flux::toast('Format tautan tidak valid.', variant: 'danger');
                return;
            }
            
            TaskUrl::create([
                'task_id' => $task->id,
                'user_id' => auth()->id(),
                'title' => trim($this->newUrlTitle) ?: null,
                'url' => $finalUrl
            ]);
            
            $this->recordActivity($task->id, "Menambahkan tautan eksternal: " . ($this->newUrlTitle ?: $finalUrl));
            
            $this->newUrlLink = '';
            $this->newUrlTitle = '';
            $this->loadTask($task->id);
            $this->broadcastTaskUpdated();
        }
    }

    public function editUrlTitle($urlId, $newTitle) {
        if (!$this->selectedProject) return;
        
        $url = TaskUrl::where('task_id', $this->selectedProject['id'])->find($urlId);
        if ($url && ($this->isWorkspaceAdminOrLeader() || ($this->canEditSelectedTask() && (int) $url->user_id === (int) auth()->id()))) {
            $url->update(['title' => trim($newTitle) ?: null]);
            $this->recordActivity($this->selectedProject['id'], "Mengubah judul tautan eksternal menjadi: " . ($newTitle ?: $url->url));
            $this->loadTask($this->selectedProject['id']);
            $this->broadcastTaskUpdated();
        }
    }
    
    public function deleteUrl($urlId) {
        if (!$this->selectedProject) return;
        
        $url = TaskUrl::where('task_id', $this->selectedProject['id'])->find($urlId);
        if ($url && ($this->isWorkspaceAdminOrLeader() || ($this->canEditSelectedTask() && (int) $url->user_id === (int) auth()->id()))) {
            $url->delete();
            $this->recordActivity($this->selectedProject['id'], "Menghapus tautan eksternal.");
            $this->loadTask($this->selectedProject['id']);
            $this->broadcastTaskUpdated();
        }
    }

    public function toggleAssignee($userId) {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $task = Task::where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        $user = User::find($userId);
        if (!$task || !$user) return;

        $ws = Workspace::find($task->workspace_id);
        $isAllowedUser = $ws && ((int) $ws->owner_id === (int) $user->id || $ws->users()->where('user_id', $user->id)->exists() || $user->hasRole(['Manager', 'Super Admin']));
        if (!$isAllowedUser) return;

        $changes = $task->assignees()->toggle($userId);
        $isAttached = count($changes['attached']) > 0;
        $action = $isAttached ? 'Menugaskan' : 'Melepas penugasan';
        $this->recordActivity($task->id, "{$action} {$user->name}");
        if ($isAttached && (int) $user->id !== (int) auth()->id()) {
            $task->loadMissing('workspace');
            WorkspaceNotificationService::send(
                $user,
                new TaskAssignedNotification($task, auth()->user())
            );
        }
        $this->loadTask($task->id);
        $this->broadcastTaskUpdated();
    }

    public function toggleLabel($labelId) {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        if (!TaskLabel::forWorkspace($this->getWorkspaceId())->whereKey($labelId)->exists()) return;
        $task = Task::where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if ($task) {
            $task->labels()->toggle($labelId);
            $this->loadTask($task->id);
            $this->broadcastTaskUpdated();
        }
    }

    public function toggleSubtask($subtaskId) {
        if (!$this->canEditSelectedTask()) return;

        $subtask = TaskSubtask::where('task_id', $this->selectedProject['id'])->find($subtaskId);
        if ($subtask) {
            $newState = !$subtask->is_completed;
            $subtask->update(['is_completed' => $newState]);
            
            // 1. Cascade Down: Update all descendants
            $this->cascadeDownSubtaskState($subtask, $newState);
            
            // 2. Cascade Up: Update ancestors based on children's state
            if ($subtask->parent_id) {
                $this->cascadeUpSubtaskState($subtask->parent_id);
            }
            
            $status = $newState ? 'Menyelesaikan' : 'Membatalkan selesai';
            $this->recordActivity($subtask->task_id, "{$status} subtask: {$subtask->title}");
            $this->loadTask($subtask->task_id);
            $this->broadcastTaskUpdated();
        }
    }

    private function cascadeDownSubtaskState($subtask, $state) {
        $children = TaskSubtask::where('parent_id', $subtask->id)->get();
        foreach ($children as $child) {
            if ($child->is_completed !== $state) {
                $child->update(['is_completed' => $state]);
            }
            $this->cascadeDownSubtaskState($child, $state);
        }
    }

    private function cascadeUpSubtaskState($parentId) {
        $parent = TaskSubtask::find($parentId);
        if (!$parent) return;

        $totalChildren = TaskSubtask::where('parent_id', $parent->id)->count();
        $completedChildren = TaskSubtask::where('parent_id', $parent->id)->where('is_completed', true)->count();
        
        $shouldBeCompleted = ($totalChildren > 0 && $totalChildren === $completedChildren);
        
        if ($parent->is_completed !== $shouldBeCompleted) {
            $parent->update(['is_completed' => $shouldBeCompleted]);
            
            if ($parent->parent_id) {
                $this->cascadeUpSubtaskState($parent->parent_id);
            }
        }
    }

    public function addSubtask($parentId = null, $title = null) {
        $title = $title ?: $this->newSubtaskTitle;
        if (!$this->canEditSelectedTask() || empty(trim($title))) return;
        
        $task = Task::find($this->selectedProject['id']);
        if ($task) {
            $parentId = empty($parentId) ? null : $parentId;
            if ($parentId !== null) {
                $allSubtasks = TaskSubtask::where('task_id', $task->id)->get()->keyBy('id')->toArray();
                $parentDepth = $this->getSubtaskDepthInMap($parentId, $allSubtasks);
                if ($parentDepth === null) {
                    return;
                }
                if ($parentDepth >= 5) {
                    \Flux::toast('Maksimal 5 Level! Tidak dapat menambahkan sub-task di bawah level 5.', variant: 'danger');
                    return;
                }
            }

            $nextPosition = (TaskSubtask::where('task_id', $task->id)
                ->where('parent_id', $parentId)
                ->max('position') ?? -1) + 1;

            TaskSubtask::create([
                'task_id' => $task->id,
                'created_by' => auth()->id(),
                'title' => trim($title),
                'parent_id' => $parentId,
                'position' => $nextPosition,
                'is_completed' => false,
                'requires_input' => false
            ]);
            $this->recordActivity($task->id, "Menambahkan subtask: " . trim($title));
            if (!$parentId) $this->newSubtaskTitle = '';
            $this->loadTask($task->id);
            $this->broadcastTaskUpdated();
        }
    }

    public function deleteSubtask($subtaskId) {
        if (!$this->canEditSelectedTask()) return;

        $subtask = TaskSubtask::where('task_id', $this->selectedProject['id'])->find($subtaskId);
        if ($subtask) {
            if (!$this->canManageSubtaskItem($subtask)) {
                \Flux::toast('Anda hanya dapat menghapus item checklist buatan Anda sendiri.', variant: 'danger');
                return;
            }
            if (!$this->isWorkspaceAdminOrLeader() && $this->hasForeignDescendant($subtask, (int) auth()->id())) {
                \Flux::toast('Item ini memiliki sub-task dari pengguna lain dan tidak dapat dihapus.', variant: 'danger');
                return;
            }
            $taskId = $subtask->task_id;
            $this->recordActivity($taskId, "Menghapus subtask: {$subtask->title}");
            $subtask->delete();
            $this->loadTask($taskId);
            $this->broadcastTaskUpdated();
        }
    }

    public function deleteChecklist() {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $taskId = $this->selectedProject['id'];
        
        // Delete all subtasks for this task
        TaskSubtask::where('task_id', $taskId)->delete();
        
        $this->recordActivity($taskId, "Menghapus seluruh checklist");
        $this->loadTask($taskId);
        $this->broadcastTaskUpdated('checklist_deleted');
    }

    public function getSubtaskProgress() {
        if (!$this->selectedProject || empty($this->selectedProject['subtasks'])) return 0;
        
        $stats = $this->calculateProgress($this->selectedProject['subtasks']);
        if ($stats['total'] === 0) return 0;
        
        return round(($stats['completed'] / $stats['total']) * 100);
    }
    
    private function calculateProgress($subtasks) {
        $total = 0;
        $completed = 0;
        
        foreach ($subtasks as $subtask) {
            $total++;
            if ($subtask['is_completed']) {
                $completed++;
            }
            if (!empty($subtask['children'])) {
                $childStats = $this->calculateProgress($subtask['children']);
                $total += $childStats['total'];
                $completed += $childStats['completed'];
            }
        }
        
        return ['total' => $total, 'completed' => $completed];
    }

    public function saveSubtaskValue($subtaskId, $value) {
        if (!$this->canEditSelectedTask()) return;

        $subtask = TaskSubtask::where('task_id', $this->selectedProject['id'])->find($subtaskId);
        if ($subtask) {
            $subtask->update(['input_value' => $value]);
            $this->recordActivity($subtask->task_id, "Menyimpan nilai input untuk subtask: {$subtask->title}");
            $this->loadTask($subtask->task_id);
            $this->broadcastTaskUpdated();
        }
    }

    public function createLabel($name, $color) {
        if (!$this->isWorkspaceAdminOrLeader()) return;
        $name = trim($name);
        if (empty($name)) return;
        $safeColor = ImageUploadHelper::isValidHexColor($color) ? trim($color) : '#6366f1';
        $workspaceId = $this->getWorkspaceId();
        
        $label = TaskLabel::create([
            'workspace_id' => $workspaceId,
            'name' => $name,
            'color' => $safeColor,
        ]);
        
        if ($this->selectedProject) {
            $project = Task::where('workspace_id', $workspaceId)->find($this->selectedProject['id']);
            if ($project) {
                $project->labels()->attach($label->id);
                $this->loadTask($project->id);
                $this->broadcastTaskUpdated();
            }
        }
        
        $this->availableLabels = TaskLabel::forWorkspace($workspaceId)->get()->toArray();
        $this->availablePlatforms = $workspaceId ? TaskPlatform::forWorkspace($workspaceId)->get()->toArray() : [];
    }

    public function deleteLabel($id) {
        if (!$this->isWorkspaceAdminOrLeader()) return;
        $workspaceId = $this->getWorkspaceId();
        $label = TaskLabel::forWorkspace($workspaceId)->find($id);
        if ($label) {
            if ($label->workspace_id === null && !auth()->user()?->hasRole('Super Admin')) {
                \Flux::toast('Label global hanya dapat dihapus oleh Super Admin.', variant: 'warning');
                return;
            }
            $label->tasks()->detach();
            $label->delete();
            
            $this->availableLabels = TaskLabel::forWorkspace($workspaceId)->get()->toArray();
        $this->availablePlatforms = $workspaceId ? TaskPlatform::forWorkspace($workspaceId)->get()->toArray() : [];
            
            if ($this->selectedProject) {
                $task = Task::with('labels')->find($this->selectedProject['id']);
                if ($task) {
                    $this->selectedProject['labels'] = $task->labels->toArray();
                }
            }
        }
    }

    // --- Multi-Platform Management (Leader can toggle/add/edit; Manager/Super Admin can delete) ---

    public function togglePlatform(int $platformId): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $workspaceId = $this->getWorkspaceId();
        $platform = TaskPlatform::where('workspace_id', $workspaceId)->find($platformId);
        $task = Task::where('workspace_id', $workspaceId)->find($this->selectedProject['id']);
        if (!$platform || !$task) return;

        $current = Task::parsePlatforms($task->platform);
        $existsIndex = null;
        foreach ($current as $idx => $item) {
            if (mb_strtolower($item) === mb_strtolower($platform->name)) {
                $existsIndex = $idx;
                break;
            }
        }

        if ($existsIndex !== null) {
            unset($current[$existsIndex]);
        } else {
            $current[] = $platform->name;
        }

        $formatted = Task::formatPlatforms(array_values($current));
        $task->update(['platform' => $formatted]);
        $this->recordActivity($task->id, 'Memperbarui platform tugas: ' . ($formatted ?: 'General'));
        $this->loadTask($task->id);
        $this->broadcastTaskUpdated();
    }

    public function addPlatform(string $name): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $workspaceId = $this->getWorkspaceId();
        if (!$workspaceId) return;

        $trimmed = trim($name);
        if ($trimmed === '' || strcasecmp($trimmed, 'General') === 0) return;

        $platform = TaskPlatform::where('workspace_id', $workspaceId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($trimmed)])
            ->first();

        if (!$platform) {
            $platform = TaskPlatform::create([
                'workspace_id' => $workspaceId,
                'name' => mb_substr($trimmed, 0, 80),
            ]);
        }

        $task = Task::where('workspace_id', $workspaceId)->find($this->selectedProject['id']);
        if ($task) {
            $current = Task::parsePlatforms($task->platform);
            $alreadyOnTask = collect($current)->contains(fn ($p) => mb_strtolower($p) === mb_strtolower($platform->name));
            if (!$alreadyOnTask) {
                $current[] = $platform->name;
                $formatted = Task::formatPlatforms($current);
                $task->update(['platform' => $formatted]);
                $this->recordActivity($task->id, 'Menambahkan platform: ' . $platform->name);
            }
            $this->loadTask($task->id);
            $this->broadcastTaskUpdated();
        }

        $this->availablePlatforms = TaskPlatform::forWorkspace($workspaceId)->get()->toArray();
    }

    public function renamePlatform(int $platformId, string $newName): void
    {
        if (!$this->isWorkspaceAdminOrLeader()) return;
        $workspaceId = $this->getWorkspaceId();
        if (!$workspaceId) return;

        $platform = TaskPlatform::where('workspace_id', $workspaceId)->find($platformId);
        $trimmed = trim($newName);
        if (!$platform || $trimmed === '' || strcasecmp($trimmed, 'General') === 0) return;

        $oldName = $platform->name;
        if ($oldName === $trimmed) return;

        $duplicate = TaskPlatform::where('workspace_id', $workspaceId)
            ->where('id', '!=', $platform->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($trimmed)])
            ->exists();
        if ($duplicate) {
            \Flux::toast('Nama platform sudah ada.', variant: 'warning');
            return;
        }

        $cleanNew = mb_substr($trimmed, 0, 80);
        $platform->update(['name' => $cleanNew]);

        $tasks = Task::where('workspace_id', $workspaceId)->whereNotNull('platform')->get(['id', 'platform']);
        foreach ($tasks as $t) {
            $list = Task::parsePlatforms($t->platform);
            $changed = false;
            foreach ($list as $idx => $item) {
                if (mb_strtolower($item) === mb_strtolower($oldName)) {
                    $list[$idx] = $cleanNew;
                    $changed = true;
                }
            }
            if ($changed) {
                $t->update(['platform' => Task::formatPlatforms($list)]);
            }
        }

        $this->availablePlatforms = TaskPlatform::forWorkspace($workspaceId)->get()->toArray();
        if ($this->selectedProject) {
            $this->loadTask($this->selectedProject['id']);
            $this->broadcastTaskUpdated();
        }
        \Flux::toast('Platform berhasil diperbarui.', variant: 'success');
    }

    public function deletePlatform(int $platformId): void
    {
        abort_unless(auth()->user()?->hasRole(['Manager', 'Super Admin']), 403);
        $workspaceId = $this->getWorkspaceId();
        if (!$workspaceId) return;

        $platform = TaskPlatform::where('workspace_id', $workspaceId)->find($platformId);
        if (!$platform) return;

        $oldName = $platform->name;
        $tasks = Task::where('workspace_id', $workspaceId)->whereNotNull('platform')->get(['id', 'platform']);
        foreach ($tasks as $t) {
            $list = Task::parsePlatforms($t->platform);
            $filtered = array_values(array_filter($list, fn ($item) => mb_strtolower($item) !== mb_strtolower($oldName)));
            if (count($filtered) !== count($list)) {
                $t->update(['platform' => Task::formatPlatforms($filtered)]);
            }
        }

        $platform->delete();
        $this->availablePlatforms = TaskPlatform::forWorkspace($workspaceId)->get()->toArray();
        if ($this->selectedProject) {
            $this->loadTask($this->selectedProject['id']);
            $this->broadcastTaskUpdated();
        }
        \Flux::toast("Platform '{$oldName}' dihapus.", variant: 'success');
    }

    public function saveCustomEstimate($hours, $minutes): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $h = max(0, min(1600, (int) $hours));
        $m = max(0, min(10000, (int) $minutes));
        $total = ($h * 60) + $m;

        $this->updateProjectField('estimated_minutes', $total > 0 ? $total : null);
    }

    // --- Subtask Assignee & Due Date (Phase 2) ---

    public function assignSubtask($subtaskId, $userId): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $taskId = $this->selectedProject['id'] ?? null;
        if (!$taskId) return;

        $subtask = TaskSubtask::where('task_id', $taskId)->find($subtaskId);
        if (!$subtask) return;

        $assigneeId = empty($userId) ? null : (int) $userId;
        if ($assigneeId !== null) {
            $allowed = collect($this->workspaceUsers)->pluck('id')->map(fn ($id) => (int) $id)->contains($assigneeId);
            if (!$allowed) return;
        }

        $subtask->update(['assignee_id' => $assigneeId]);
        $this->recordActivity($taskId, "Mengatur penanggung jawab subtask: {$subtask->title}");
        $this->loadTask($taskId);
        $this->broadcastTaskUpdated();
    }

    public function updateSubtaskDueDate($subtaskId, $dueDate): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $taskId = $this->selectedProject['id'] ?? null;
        if (!$taskId) return;

        $subtask = TaskSubtask::where('task_id', $taskId)->find($subtaskId);
        if (!$subtask) return;

        $parsed = null;
        if (!empty($dueDate)) {
            try {
                $parsed = Carbon::parse($dueDate)->format('Y-m-d');
            } catch (\Throwable) {
                return;
            }
        }

        $subtask->update(['due_date' => $parsed]);
        $this->recordActivity($taskId, "Mengatur deadline subtask: {$subtask->title}");
        $this->loadTask($taskId);
        $this->broadcastTaskUpdated();
    }

    // --- Time Tracking (Append-Only / Immutable) ---

    private function canLogTimeOnSelectedTask(): bool
    {
        if (!$this->selectedProject) return false;
        return $this->isWorkspaceAdminOrLeader() || $this->canEditSelectedTask();
    }

    public function startTimer(): void
    {
        if (!$this->canLogTimeOnSelectedTask()) return;
        $taskId = $this->selectedProject['id'];
        $task = Task::with('workspaceColumn')->where('workspace_id', $this->getWorkspaceId())->find($taskId);
        if (!$task) return;

        $existing = TaskTimeLog::where('task_id', $taskId)
            ->where('user_id', auth()->id())
            ->whereNull('end_time')
            ->first();

        if ($existing) {
            \Flux::toast('Timer untuk tugas ini sudah berjalan.', variant: 'warning');
            return;
        }

        $stage = $task->workspaceColumn?->title ?: 'Umum';

        TaskTimeLog::create([
            'task_id' => $taskId,
            'user_id' => auth()->id(),
            'start_time' => now(),
            'end_time' => null,
            'duration_minutes' => null,
            'description' => $stage,
        ]);

        $this->recordActivity($taskId, "Memulai timer pengerjaan ({$stage})");
        $this->loadTask($taskId);
        $this->broadcastTaskUpdated();
    }

    public function stopTimer(): void
    {
        if (!$this->canLogTimeOnSelectedTask()) return;
        $taskId = $this->selectedProject['id'];
        $task = Task::with('workspaceColumn')->where('workspace_id', $this->getWorkspaceId())->find($taskId);

        $activeLog = TaskTimeLog::where('task_id', $taskId)
            ->where('user_id', auth()->id())
            ->whereNull('end_time')
            ->latest('start_time')
            ->first();

        if (!$activeLog) return;

        $endedAt = now();
        $minutes = max(1, (int) ceil($activeLog->start_time->diffInSeconds($endedAt) / 60));
        $stage = $activeLog->description && $activeLog->description !== 'Timer aktif'
            ? $activeLog->description
            : ($task?->workspaceColumn?->title ?: 'Umum');

        $activeLog->update([
            'end_time' => $endedAt,
            'duration_minutes' => $minutes,
            'description' => $stage,
        ]);

        $this->recordActivity($taskId, "Menghentikan timer ({$stage}: {$minutes} menit tercatat)");
        $this->loadTask($taskId);
        $this->broadcastTaskUpdated();
        \Flux::toast("Waktu tercatat pada '{$stage}': {$minutes} menit.", variant: 'success');
    }

    public function addManualTimeLog(): void
    {
        if (!$this->canLogTimeOnSelectedTask()) return;
        $taskId = $this->selectedProject['id'];
        $task = Task::with('workspaceColumn')->where('workspace_id', $this->getWorkspaceId())->find($taskId);
        if (!$task) return;

        if (empty(trim($this->manualTimeStart)) || empty(trim($this->manualTimeEnd))) {
            \Flux::toast('Isi jam mulai dan jam selesai terlebih dahulu.', variant: 'warning');
            return;
        }

        $date = trim($this->manualTimeDate) ?: now()->format('Y-m-d');
        try {
            $startAt = Carbon::createFromFormat('Y-m-d H:i', "{$date} {$this->manualTimeStart}");
            $endAt = Carbon::createFromFormat('Y-m-d H:i', "{$date} {$this->manualTimeEnd}");
        } catch (\Throwable) {
            \Flux::toast('Format tanggal atau jam tidak valid.', variant: 'warning');
            return;
        }

        if ($endAt->lte($startAt)) {
            \Flux::toast('Jam selesai harus lebih besar dari jam mulai.', variant: 'warning');
            return;
        }

        $totalMinutes = (int) $startAt->diffInMinutes($endAt);
        if ($totalMinutes < 1 || $totalMinutes > 1440) {
            \Flux::toast('Durasi waktu harus antara 1 menit hingga 24 jam.', variant: 'warning');
            return;
        }

        $stage = $task->workspaceColumn?->title ?: 'Umum';

        TaskTimeLog::create([
            'task_id' => $taskId,
            'user_id' => auth()->id(),
            'start_time' => $startAt,
            'end_time' => $endAt,
            'duration_minutes' => $totalMinutes,
            'description' => $stage,
        ]);

        $rangeLabel = $startAt->format('H:i') . '–' . $endAt->format('H:i');
        $this->recordActivity($taskId, "Mencatat time log manual ({$stage}: {$rangeLabel}, {$totalMinutes} menit)");
        $this->manualTimeStart = '';
        $this->manualTimeEnd = '';
        $this->loadTask($taskId);
        $this->broadcastTaskUpdated();
        \Flux::toast("Time log '{$stage}' ({$rangeLabel} · {$totalMinutes} menit) ditambahkan.", variant: 'success');
    }

    public function deleteTimeLog($logId): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $taskId = $this->selectedProject['id'];

        $log = TaskTimeLog::where('task_id', $taskId)->find($logId);
        if (!$log) return;

        $minutes = $log->duration_minutes ?? 0;
        $log->delete();
        $this->recordActivity($taskId, "Menghapus catatan time log ({$minutes} menit)");
        $this->loadTask($taskId);
        $this->broadcastTaskUpdated();
    }

    // --- Task Dependencies / Links ---

    private function wouldCreateBlocksCycle(int $blockerId, int $blockedId): bool
    {
        if ($blockerId === $blockedId) return true;

        $edges = TaskLink::where('relation_type', 'blocks')
            ->whereHas('fromProject', fn ($q) => $q->where('workspace_id', $this->getWorkspaceId()))
            ->get(['from_project_id', 'to_project_id'])
            ->groupBy('from_project_id');

        // Check if $blockedId already reaches $blockerId
        $visited = [];
        $queue = [$blockedId];
        while (!empty($queue)) {
            $curr = array_shift($queue);
            if ($curr === $blockerId) return true;
            if (isset($visited[$curr])) continue;
            $visited[$curr] = true;
            foreach ($edges[$curr] ?? [] as $edge) {
                $queue[] = (int) $edge->to_project_id;
            }
        }

        return false;
    }

    #[Computed]
    public function linkSearchResults(): array
    {
        $workspaceId = $this->getWorkspaceId();
        $currentId = (int) ($this->selectedProject['id'] ?? 0);
        if (!$workspaceId || !$currentId) {
            return [];
        }

        $alreadyLinkedIds = collect($this->selectedProject['linked_to'] ?? [])
            ->pluck('to_project_id')
            ->merge(collect($this->selectedProject['linked_from'] ?? [])->pluck('from_project_id'))
            ->push($currentId)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $query = Task::query()
            ->with('workspaceColumn:id,title,type,is_hidden')
            ->where('workspace_id', $workspaceId)
            ->whereNotIn('id', $alreadyLinkedIds)
            ->whereHas('workspaceColumn', function ($q) {
                $q->where('type', '!=', 'arsip');
                if (!$this->isWorkspaceAdminOrLeader()) {
                    $q->where('is_hidden', false);
                }
            });

        $term = trim($this->linkSearchQuery);
        if ($term !== '') {
            $escaped = addcslashes($term, '%_');
            $numericId = ltrim($term, '#');
            $query->where(function ($q) use ($escaped, $numericId) {
                $q->where('title', 'like', "%{$escaped}%")
                    ->orWhere('platform', 'like', "%{$escaped}%");
                if (ctype_digit($numericId)) {
                    $q->orWhere('id', (int) $numericId);
                }
            });
        }

        return $query->orderByDesc('updated_at')
            ->take(15)
            ->get(['id', 'title', 'platform', 'workspace_column_id', 'completed_at'])
            ->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'platform' => $t->platform,
                'column_title' => $t->workspaceColumn?->title ?? '-',
                'is_done' => $t->completed_at !== null || ($t->workspaceColumn?->type === 'done'),
            ])
            ->all();
    }

    public function addTaskLink($targetTaskId = null): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $currentId = (int) $this->selectedProject['id'];
        $targetId = (int) ($targetTaskId ?? $this->newLinkTargetTaskId);
        $workspaceId = $this->getWorkspaceId();

        if (!$targetId || $targetId === $currentId) {
            \Flux::toast('Pilih task tujuan yang valid.', variant: 'warning');
            return;
        }

        $targetTask = Task::where('workspace_id', $workspaceId)->find($targetId);
        if (!$targetTask) return;

        $relation = $this->newLinkRelation;
        if (!in_array($relation, ['blocks', 'blocked_by', 'relates_to'], true)) return;

        $fromId = $relation === 'blocked_by' ? $targetId : $currentId;
        $toId = $relation === 'blocked_by' ? $currentId : $targetId;
        $storedType = $relation === 'relates_to' ? 'relates_to' : 'blocks';

        if ($storedType === 'blocks' && $this->wouldCreateBlocksCycle($fromId, $toId)) {
            \Flux::toast('Relasi tidak dapat dibuat karena menyebabkan dependency melingkar (circular).', variant: 'danger');
            return;
        }

        $exists = TaskLink::where(function ($q) use ($fromId, $toId, $storedType) {
            $q->where('from_project_id', $fromId)
                ->where('to_project_id', $toId)
                ->where('relation_type', $storedType);
        })->when($storedType === 'relates_to', function ($q) use ($fromId, $toId) {
            $q->orWhere(function ($sub) use ($fromId, $toId) {
                $sub->where('from_project_id', $toId)
                    ->where('to_project_id', $fromId)
                    ->where('relation_type', 'relates_to');
            });
        })->exists();

        if ($exists) {
            \Flux::toast('Relasi antar task ini sudah ada.', variant: 'warning');
            return;
        }

        TaskLink::create([
            'from_project_id' => $fromId,
            'to_project_id' => $toId,
            'relation_type' => $storedType,
        ]);

        $this->recordActivity($currentId, "Menambahkan relasi ({$relation}) dengan '{$targetTask->title}'");
        $this->newLinkTargetTaskId = '';
        $this->linkSearchQuery = '';
        $this->loadTask($currentId);
        $this->broadcastTaskUpdated();
    }

    public function removeTaskLink($linkId): void
    {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $currentId = (int) $this->selectedProject['id'];

        $link = TaskLink::where(function ($q) use ($currentId) {
            $q->where('from_project_id', $currentId)->orWhere('to_project_id', $currentId);
        })->find($linkId);

        if (!$link) return;

        $link->delete();
        $this->recordActivity($currentId, 'Menghapus relasi antar task');
        $this->loadTask($currentId);
        $this->broadcastTaskUpdated();
    }

    public function linkKeyResult($keyResultId) {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $task = Task::where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if (!$task) return;
        $validKr = KeyResult::whereHas('objective', fn($q) => $q->where('workspace_id', $task->workspace_id))->whereKey($keyResultId)->exists();
        if (!$validKr) return;
        // Attach if not already linked
        if (!$task->keyResults()->where('key_result_id', $keyResultId)->exists()) {
            $task->keyResults()->attach($keyResultId, ['contribution' => 1]);
            $this->recordActivity($task->id, 'Menghubungkan tugas ke Key Result OKR');
            $this->loadTask($task->id);
            $this->broadcastTaskUpdated('task_updated');
        }
    }

    public function unlinkKeyResult($keyResultId) {
        if (!$this->isWorkspaceAdminOrLeader() || !$this->selectedProject) return;
        $task = Task::where('workspace_id', $this->getWorkspaceId())->find($this->selectedProject['id']);
        if (!$task) return;
        $task->keyResults()->detach($keyResultId);
        $this->recordActivity($task->id, 'Melepas hubungan Task dari Key Result OKR');
        $this->loadTask($task->id);
        $this->broadcastTaskUpdated('task_updated');
    }

    /**
     * Dipanggil oleh listener Alpine.js (Echo) saat ada event WorkspaceTaskUpdated.
     * Hanya reload task jika modal sedang terbuka DAN task yang ditampilkan sesuai.
     * Ini memastikan User B yang sedang membuka modal task yang sama langsung melihat update.
     */
    #[\Livewire\Attributes\On('workspace-task-changed')]
    public function realtimeRefresh($taskId = null): void {
        if (!$this->showProjectModal || !$this->selectedProject) return;

        // Jika ada task_id spesifik di payload dan berbeda → skip (update task lain)
        if ($taskId && $this->selectedProject['id'] != $taskId) return;

        $this->loadTask($this->selectedProject['id']);
    }
}; ?>

<div x-data="{ showEditor: false }"
     x-init="if ($wire.showProjectModal) { $nextTick(() => { const dlg = document.querySelector('dialog[data-modal=\'task-detail\']'); if (dlg && !dlg.open) $flux.modal('task-detail').show(); }); }"
     @task-loaded.window="showEditor = false"
     @close-rich-editor.window="showEditor = false">
    <flux:modal wire:model="showProjectModal" name="task-detail" :closable="false" :dismissible="false" :escapable="false" class="w-full max-w-5xl !p-0 !overflow-hidden max-sm:!m-0 max-sm:!w-[100vw] max-sm:!max-w-[100vw] max-sm:!h-[100dvh] max-sm:!max-h-[100dvh] max-sm:!rounded-none kanban-modal">
        
        <div x-data="{ isLoading: false }" @task-loading.window="isLoading = true" @task-loaded.window="isLoading = false" class="w-full">
        {{-- SKELETON UI --}}
        <div x-show="isLoading" x-cloak class="w-full bg-white dark:bg-zinc-900">
            <div class="flex flex-col h-[85vh] max-sm:h-[100dvh] overflow-hidden animate-pulse">
                {{-- Header skeleton --}}
                <div class="flex items-center justify-between px-4 sm:px-6 py-3.5 border-b border-zinc-200 dark:border-zinc-800 bg-zinc-50/70 dark:bg-zinc-900 shrink-0">
                    <div class="flex items-center gap-3 flex-1 min-w-0">
                        <div class="w-8 h-8 rounded-lg bg-zinc-200 dark:bg-zinc-700 shrink-0"></div>
                        <div class="h-6 bg-zinc-200 dark:bg-zinc-700 rounded-lg w-2/3 sm:w-1/2"></div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <div class="h-8 w-20 rounded-lg bg-zinc-200 dark:bg-zinc-700 hidden sm:block"></div>
                        <div class="h-8 w-24 rounded-lg bg-zinc-200 dark:bg-zinc-700"></div>
                        <div class="h-8 w-8 rounded-lg bg-zinc-200 dark:bg-zinc-700/70"></div>
                    </div>
                </div>

                {{-- Body skeleton --}}
                <div class="flex-1 overflow-hidden p-4 sm:p-6 flex flex-col lg:flex-row gap-6">
                    {{-- Main column --}}
                    <div class="flex-1 space-y-6">
                        {{-- Meta pills row --}}
                        <div class="flex flex-wrap gap-2">
                            <div class="h-7 bg-zinc-200 dark:bg-zinc-700 rounded-lg w-24"></div>
                            <div class="h-7 bg-zinc-200 dark:bg-zinc-700 rounded-lg w-28"></div>
                            <div class="h-7 bg-zinc-200/80 dark:bg-zinc-700/70 rounded-lg w-20"></div>
                            <div class="h-7 bg-zinc-200/80 dark:bg-zinc-700/70 rounded-lg w-32"></div>
                        </div>

                        {{-- Description card --}}
                        <div class="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-800/80 border border-zinc-200/80 dark:border-zinc-700/70 space-y-3">
                            <div class="h-5 bg-zinc-200 dark:bg-zinc-700 rounded-md w-28"></div>
                            <div class="h-4 bg-zinc-200/80 dark:bg-zinc-700/70 rounded-md w-full"></div>
                            <div class="h-4 bg-zinc-200/80 dark:bg-zinc-700/70 rounded-md w-5/6"></div>
                            <div class="h-4 bg-zinc-200/70 dark:bg-zinc-700/50 rounded-md w-2/3"></div>
                        </div>

                        {{-- Checklist section --}}
                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <div class="h-5 bg-zinc-200 dark:bg-zinc-700 rounded-md w-32"></div>
                                <div class="h-4 bg-zinc-200/80 dark:bg-zinc-700/70 rounded-md w-12"></div>
                            </div>
                            <div class="h-2 bg-zinc-200 dark:bg-zinc-700 rounded-full w-full"></div>
                            <div class="space-y-2.5 pt-2">
                                <div class="h-11 bg-zinc-100 dark:bg-zinc-800/90 border border-zinc-200/70 dark:border-zinc-700/60 rounded-xl w-full"></div>
                                <div class="h-11 bg-zinc-100 dark:bg-zinc-800/90 border border-zinc-200/70 dark:border-zinc-700/60 rounded-xl w-full"></div>
                                <div class="h-11 bg-zinc-100 dark:bg-zinc-800/90 border border-zinc-200/70 dark:border-zinc-700/60 rounded-xl w-5/6"></div>
                            </div>
                        </div>
                    </div>

                    {{-- Right metadata column (desktop) --}}
                    <div class="hidden lg:block w-72 shrink-0 space-y-4 border-l border-zinc-200 dark:border-zinc-800 pl-6">
                        <div class="h-4 bg-zinc-200 dark:bg-zinc-700 rounded w-24"></div>
                        @for($s = 0; $s < 5; $s++)
                            <div class="p-3 rounded-xl bg-zinc-50 dark:bg-zinc-800/80 border border-zinc-200/70 dark:border-zinc-700/60 space-y-2">
                                <div class="h-3 bg-zinc-200 dark:bg-zinc-700/80 rounded w-16"></div>
                                <div class="h-6 bg-zinc-200/90 dark:bg-zinc-700 rounded-lg w-full"></div>
                            </div>
                        @endfor
                    </div>
                </div>
            </div>
        </div>

        {{-- ACTUAL CONTENT --}}
        <div x-show="!isLoading" class="w-full">
            @if($selectedProject)
            <div x-data="{ isFullscreen: false, isScrolled: false }" 
                 x-init="$watch('isFullscreen', val => document.body.classList.toggle('kanban-fullscreen', val)); if(isFullscreen) document.body.classList.add('kanban-fullscreen');"
                 class="flex flex-col overflow-hidden transition-all duration-500 ease-out" 
                 x-bind:class="isFullscreen ? 'h-[100dvh] max-h-[100dvh]' : 'max-h-[85vh] max-sm:h-[100dvh] max-sm:max-h-[100dvh]'">
                
<style>
    body.kanban-fullscreen dialog:has(.kanban-modal),
    body.kanban-fullscreen dialog.kanban-modal,
    body.kanban-fullscreen .kanban-modal {
        max-width: 100% !important;
        width: 100% !important;
        max-height: 100% !important;
        height: 100% !important;
        border-radius: 0 !important;
    }
    
    @media (max-width: 640px) {
        dialog:has(.kanban-modal),
        dialog.kanban-modal,
        .kanban-modal {
            max-width: 100% !important;
            width: 100% !important;
            max-height: 100% !important;
            height: 100% !important;
            margin: 0 !important;
            border-radius: 0 !important;
        }
    }
</style>

                @php
                    $isAdminOrLeader = $this->isWorkspaceAdminOrLeader();

                    $isTaskLocked = false;
                    if ($selectedProject) {
                        $colId = $selectedProject['workspace_column_id'] ?? null;
                        if ($colId && isset($columns)) {
                            $col = collect($columns)->firstWhere('id', $colId);
                            if ($col && in_array($col['type'] ?? 'normal', ['backlog', 'review', 'done', 'arsip'], true)) {
                                $isTaskLocked = true;
                            }
                        }
                    }

                    $canEditTask = $this->canEditSelectedTask();

                    $timeLogsList = collect($selectedProject['time_logs'] ?? []);
                    $completedTimeMinutes = (int) $timeLogsList->whereNotNull('end_time')->sum('duration_minutes');
                    $myActiveTimer = $timeLogsList->first(fn ($l) => (int) ($l['user_id'] ?? 0) === (int) auth()->id() && empty($l['end_time']));
                    $activeStartMs = $myActiveTimer && !empty($myActiveTimer['start_time'])
                        ? \Carbon\Carbon::parse($myActiveTimer['start_time'])->getTimestampMs()
                        : null;
                    $serverNowMs = now()->getTimestampMs();
                    $loggedHours = intdiv($completedTimeMinutes, 60);
                    $loggedRemainder = $completedTimeMinutes % 60;
                    $canLogTimeHere = $this->canLogTimeOnSelectedTask();

                    $subtaskTotalCount = count($selectedProject['subtasks'] ?? []);
                    $attachmentsTotalCount = count($selectedProject['attachments'] ?? []);
                    $urlsTotalCount = count($selectedProject['urls'] ?? []);
                    $commentsTotalCount = count($selectedProject['comments'] ?? []);
                @endphp

                {{-- 1. Sticky Compact Modal Header (Title, Quick Timer, Column Move & Actions) --}}
                <div class="group relative px-3 sm:px-6 py-2 sm:py-3 border-b transition-all duration-200 shrink-0 bg-white dark:bg-zinc-900 z-10"
                     :class="isScrolled ? 'border-zinc-200 dark:border-zinc-700 shadow-[0_4px_12px_-6px_rgba(0,0,0,0.08)]' : 'border-zinc-100 dark:border-zinc-800/60'">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1.5 sm:gap-3">
                            <div class="flex items-start sm:items-center justify-between gap-2 sm:flex-1 sm:min-w-0">
                                <div class="flex items-start sm:items-center gap-2 sm:gap-2.5 flex-1 min-w-0">
                                    {{-- Fullscreen Toggle Button (Always visible on HP, Tablet & Desktop) --}}
                                    <button type="button"
                                            @click="isFullscreen = !isFullscreen"
                                            :class="isFullscreen ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-300 border-indigo-200 dark:border-indigo-700' : 'bg-zinc-100/80 dark:bg-zinc-800/80 text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-100 border-zinc-200/80 dark:border-zinc-700/80'"
                                            class="inline-flex items-center justify-center p-1.5 border hover:bg-zinc-200/70 dark:hover:bg-zinc-700 rounded-lg transition-all duration-200 shrink-0 cursor-pointer shadow-2xs mt-0.5 sm:mt-0"
                                            :title="isFullscreen ? 'Keluar Fullscreen' : 'Mode Fullscreen'"
                                            :aria-label="isFullscreen ? 'Keluar Fullscreen' : 'Mode Fullscreen'">
                                        <flux:icon.arrows-pointing-out x-show="!isFullscreen" class="w-4 h-4"/>
                                        <flux:icon.arrows-pointing-in x-show="isFullscreen" class="w-4 h-4" x-cloak/>
                                    </button>

                                    <div class="hidden sm:block p-1.5 bg-indigo-50 dark:bg-indigo-500/10 rounded-lg border border-indigo-100 dark:border-indigo-500/20 shrink-0">
                                        <flux:icon.computer-desktop class="w-5 h-5 text-indigo-600 dark:text-indigo-400" />
                                    </div>
                                    <div class="flex-1 min-w-0" 
                                        wire:key="task-title-{{ $selectedProject['id'] ?? 'new' }}"
                                        data-title="{{ $selectedProject['title'] ?? '' }}"
                                        x-data="{ 
                                            editingTitle: false, 
                                            localTitle: '',
                                            isSaving: false,
                                            startEdit() {
                                                this.localTitle = this.$root.dataset.title;
                                                this.editingTitle = true;
                                                this.$nextTick(() => this.$refs.titleInput.focus());
                                            },
                                            save() {
                                                if (this.isSaving) return;
                                                if (this.localTitle !== this.$root.dataset.title && this.localTitle.trim() !== '') {
                                                    this.isSaving = true;
                                                    this.$wire.updateProjectField('title', this.localTitle).then(() => {
                                                        this.isSaving = false;
                                                        this.editingTitle = false;
                                                    });
                                                } else {
                                                    this.editingTitle = false;
                                                }
                                            }
                                        }">
                                        <div x-show="!editingTitle" @if($isAdminOrLeader) @click="startEdit()" class="cursor-pointer group/title rounded-lg -ml-1.5 px-1.5 py-0.5 hover:bg-zinc-100 dark:hover:bg-zinc-800/80 transition-colors flex items-center gap-2 min-w-0" @else class="group/title rounded-lg -ml-1.5 px-1.5 py-0.5 flex items-center gap-2 min-w-0" @endif>
                                            <h2 class="text-base sm:text-xl font-bold text-zinc-900 dark:text-white tracking-tight leading-snug line-clamp-2 sm:line-clamp-none sm:truncate">
                                                <span x-show="isSaving" x-text="localTitle" x-cloak></span>
                                                <span x-show="!isSaving">{{ $selectedProject['title'] }}</span>
                                            </h2>
                                            <div x-show="isSaving" class="text-zinc-400 shrink-0" x-cloak>
                                                <flux:icon.arrow-path class="w-4 h-4 animate-spin" />
                                            </div>
                                        </div>
                                        @if($isAdminOrLeader)
                                        <div x-show="editingTitle" class="-ml-1.5" @click.away="save()" x-cloak>
                                            <input type="text" x-ref="titleInput" x-model="localTitle" @keydown.enter="save()" @keydown.escape="editingTitle = false" class="w-full text-base sm:text-xl font-bold text-zinc-900 dark:text-white tracking-tight leading-snug bg-white dark:bg-zinc-800 border-2 border-indigo-400 dark:border-indigo-500 rounded-lg px-2 py-0.5 shadow-sm focus:outline-none focus:ring-4 focus:ring-indigo-500/20 transition-all" />
                                        </div>
                                        @endif
                                    </div>
                                </div>

                                {{-- Mobile top-right controls (More + Close) --}}
                                <div class="flex sm:hidden items-center gap-0.5 shrink-0">
                                    @if($isAdminOrLeader)
                                    <flux:dropdown position="bottom end">
                                        <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" title="More Actions" class="text-zinc-500" />
                                        <flux:menu class="w-44">
                                            <flux:menu.item wire:click="copyTask" icon="document-duplicate">Copy</flux:menu.item>
                                            <flux:menu.item wire:click="archiveTask" wire:confirm="Arsipkan tugas ini?" icon="archive-box">Archive</flux:menu.item>
                                            <flux:menu.separator />
                                            <flux:menu.item wire:click="softDeleteTask" wire:confirm="Pindahkan tugas ini ke Trash?" icon="trash" class="text-red-600 dark:text-red-400">Hapus (Trash)</flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                    @endif
                                    <flux:modal.close>
                                        <flux:button variant="ghost" size="sm" icon="x-mark" aria-label="{{ __('Close modal') }}" class="text-zinc-400 hover:text-zinc-800 dark:text-zinc-500 dark:hover:text-white" />
                                    </flux:modal.close>
                                </div>
                            </div>

                            {{-- Quick Timer + Compact Column Pill + Header Actions --}}
                            <div class="flex items-center justify-between sm:justify-end gap-1.5 shrink-0">
                                <div class="flex items-center gap-1.5 min-w-0">
                                @if($canLogTimeHere)
                                    @if($myActiveTimer)
                                        <button type="button"
                                                wire:key="header-timer-{{ $selectedProject['id'] }}-run-{{ $myActiveTimer['id'] }}"
                                                wire:click="stopTimer"
                                                wire:loading.attr="disabled"
                                                wire:target="startTimer,stopTimer"
                                                x-data="liveTaskTimer({{ $activeStartMs }}, {{ $serverNowMs }}, {{ $completedTimeMinutes }})"
                                                title="Hentikan Timer Aktif (Mulai {{ \Carbon\Carbon::parse($myActiveTimer['start_time'])->format('H:i') }})"
                                                class="inline-flex items-center gap-1.5 h-7 sm:h-auto px-2 sm:px-2.5 py-0.5 sm:py-1 text-[11px] sm:text-xs font-bold rounded-md bg-rose-500 hover:bg-rose-600 text-white shadow-sm transition-colors cursor-pointer disabled:opacity-60">
                                            <span class="w-2 h-2 rounded-full bg-white animate-pulse shrink-0"></span>
                                            <span>Stop</span>
                                            <span class="font-mono tabular-nums bg-rose-600/70 px-1 py-0.2 rounded text-[11px]" x-text="shortClock()">00:00</span>
                                        </button>
                                    @else
                                        <button type="button"
                                                wire:key="header-timer-{{ $selectedProject['id'] }}-idle"
                                                wire:click="startTimer"
                                                wire:loading.attr="disabled"
                                                wire:target="startTimer,stopTimer"
                                                title="Mulai Timer di kolom saat ini"
                                                class="inline-flex items-center gap-1 h-7 sm:h-auto px-2 sm:px-2.5 py-0.5 sm:py-1 text-[11px] sm:text-xs font-semibold rounded-md bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:hover:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-700/50 transition-colors cursor-pointer disabled:opacity-60">
                                            <flux:icon.play class="w-3 h-3" />
                                            <span>Timer</span>
                                            @if($completedTimeMinutes > 0)
                                                <span class="ml-0.5 text-[10px] opacity-80 tabular-nums">({{ $loggedHours }}j {{ $loggedRemainder }}m)</span>
                                            @endif
                                        </button>
                                    @endif
                                @endif

                                @if($canEditTask)
                                    @php
                                        $modalLeafColumns = TaskWorkflowGuard::extractLeafColumnsFromArray($columns, $isAdminOrLeader);
                                        $modalMoveOptions = TaskWorkflowGuard::menuMoveOptions(
                                            $selectedProject,
                                            (int) auth()->id(),
                                            $isAdminOrLeader,
                                            $this->getWorkspaceRole() === 'pengawas',
                                            $modalLeafColumns,
                                            true
                                        );
                                    @endphp
                                    <flux:dropdown position="bottom end">
                                        <button type="button" title="In list" class="inline-flex items-center gap-1 sm:gap-1.5 h-7 sm:h-auto px-2 sm:px-2.5 py-0.5 sm:py-1 text-[11px] sm:text-xs font-medium bg-zinc-100 hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700 rounded-md text-zinc-700 dark:text-zinc-200 border border-zinc-200/80 dark:border-zinc-700 transition-colors cursor-pointer">
                                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                                            <span class="max-w-[110px] sm:max-w-[140px] truncate">{{ collect($this->columns)->firstWhere('id', $selectedProject['workspace_column_id'])['title'] ?? 'Unknown' }}</span>
                                            <flux:icon.chevron-down class="w-3 h-3 text-zinc-400 shrink-0" />
                                        </button>
                                        <flux:menu class="max-h-64 overflow-y-auto w-64">
                                            <flux:menu.heading>Move to Column</flux:menu.heading>
                                            @foreach($modalMoveOptions as $columnOpt)
                                                @if($columnOpt['is_current'] || $columnOpt['disabled'])
                                                <flux:menu.item :disabled="true">
                                                    <div class="flex items-center justify-between gap-2 w-full">
                                                        <span class="truncate">{{ $columnOpt['display_title'] ?? $columnOpt['title'] }}</span>
                                                        @if($columnOpt['is_current'])
                                                            <flux:icon.check class="w-4 h-4 ml-auto text-indigo-500 shrink-0" />
                                                        @elseif(!empty($columnOpt['disabled_reason']))
                                                            <span class="text-[10px] font-semibold text-amber-600 dark:text-amber-400 shrink-0">{{ $columnOpt['disabled_reason'] }}</span>
                                                        @endif
                                                    </div>
                                                </flux:menu.item>
                                                @elseif(!empty($columnOpt['warning_confirm']))
                                                <flux:menu.item wire:click="updateProjectField('workspace_column_id', {{ $columnOpt['id'] }})" wire:confirm="{{ $columnOpt['warning_confirm'] }}">
                                                    {{ $columnOpt['display_title'] ?? $columnOpt['title'] }}
                                                </flux:menu.item>
                                                @else
                                                <flux:menu.item wire:click="updateProjectField('workspace_column_id', {{ $columnOpt['id'] }})">
                                                    {{ $columnOpt['display_title'] ?? $columnOpt['title'] }}
                                                </flux:menu.item>
                                                @endif
                                            @endforeach
                                        </flux:menu>
                                    </flux:dropdown>
                                @else
                                    <span title="In list" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium bg-zinc-100 dark:bg-zinc-800 rounded-md text-zinc-700 dark:text-zinc-200 border border-zinc-200/80 dark:border-zinc-700">
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                                        <span class="max-w-[140px] truncate">{{ collect($this->columns)->firstWhere('id', $selectedProject['workspace_column_id'])['title'] ?? 'Unknown' }}</span>
                                    </span>
                                @endif
                                </div>

                                <div class="flex items-center gap-0.5 sm:gap-1 shrink-0">
                                    <div class="hidden sm:block h-4 w-px bg-zinc-200 dark:bg-zinc-700 mx-0.5"></div>

                                    <flux:button variant="ghost" size="sm" icon="clock" x-on:click="$flux.modal('project-log').show()" title="View Logs" class="text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200" />
                                    @php
                                        $shareTaskId = (int) $selectedProject['id'];
                                        $shareWorkspaceId = $this->getWorkspaceId() ?? (int) ($selectedProject['workspace_id'] ?? 0);
                                        $shareTaskUrl = route('workspaces.show', ['workspace' => $shareWorkspaceId, 'task' => $shareTaskId]);
                                        $shareTaskTitle = (string) ($selectedProject['title'] ?? '');
                                    @endphp
                                    <div wire:key="task-share-{{ $shareTaskId }}"
                                         x-data="{
                                             taskId: {{ $shareTaskId }},
                                             taskTitle: {{ Js::from($shareTaskTitle) }},
                                             taskUrl: {{ Js::from($shareTaskUrl) }},
                                             copyText(text, successMsg) {
                                                 if (navigator.clipboard && window.isSecureContext) {
                                                     navigator.clipboard.writeText(text).then(() => {
                                                         if (typeof Flux !== 'undefined' && Flux.toast) Flux.toast(successMsg, { variant: 'success' });
                                                     }).catch(() => this.fallbackCopy(text, successMsg));
                                                 } else {
                                                     this.fallbackCopy(text, successMsg);
                                                 }
                                             },
                                             fallbackCopy(text, successMsg) {
                                                 const ta = document.createElement('textarea');
                                                 ta.value = text;
                                                 ta.setAttribute('readonly', '');
                                                 ta.style.position = 'fixed';
                                                 ta.style.opacity = '0';
                                                 document.body.appendChild(ta);
                                                 ta.select();
                                                 try {
                                                     document.execCommand('copy');
                                                     if (typeof Flux !== 'undefined' && Flux.toast) Flux.toast(successMsg, { variant: 'success' });
                                                 } catch (e) {
                                                     if (typeof Flux !== 'undefined' && Flux.toast) Flux.toast('Gagal menyalin ke clipboard.', { variant: 'danger' });
                                                 }
                                                 document.body.removeChild(ta);
                                             },
                                             nativeShare() {
                                                 if (typeof navigator.share === 'function') {
                                                     navigator.share({
                                                         title: this.taskTitle,
                                                         text: '#' + this.taskId + ' — ' + this.taskTitle,
                                                         url: this.taskUrl,
                                                     }).catch(() => {});
                                                 }
                                             }
                                         }">
                                        <flux:dropdown position="bottom end">
                                            <flux:button variant="ghost" size="sm" icon="share" title="Bagikan Tugas" aria-label="Bagikan Tugas" class="text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200" />
                                            <flux:menu class="w-60">
                                                <flux:menu.heading>Bagikan Tugas #{{ $shareTaskId }}</flux:menu.heading>
                                                <flux:menu.item icon="link" @click="copyText(taskUrl, 'Tautan tugas disalin!')">
                                                    Salin Tautan Tugas
                                                </flux:menu.item>
                                                <flux:menu.item icon="document-duplicate" @click="copyText('[#' + taskId + '] ' + taskTitle + '\n' + taskUrl, 'Judul & tautan tugas disalin!')">
                                                    Salin Judul &amp; Tautan
                                                </flux:menu.item>
                                                <flux:menu.item icon="hashtag" @click="copyText('#' + taskId, 'ID tugas #' + taskId + ' disalin!')">
                                                    Salin ID Tugas (#{{ $shareTaskId }})
                                                </flux:menu.item>
                                                <flux:menu.separator x-show="typeof navigator.share === 'function'" x-cloak />
                                                <flux:menu.item icon="arrow-up-tray" x-show="typeof navigator.share === 'function'" x-cloak @click="nativeShare()">
                                                    Bagikan via Perangkat...
                                                </flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    </div>
                                    @if($isAdminOrLeader)
                                    <flux:dropdown position="bottom end" class="hidden sm:inline-block">
                                        <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" title="More Actions" class="text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200" />
                                        <flux:menu class="w-44">
                                            <flux:menu.item wire:click="copyTask" icon="document-duplicate">Copy</flux:menu.item>
                                            <flux:menu.item wire:click="archiveTask" wire:confirm="Arsipkan tugas ini?" icon="archive-box">Archive</flux:menu.item>
                                            <flux:menu.separator />
                                            <flux:menu.item wire:click="softDeleteTask" wire:confirm="Pindahkan tugas ini ke Trash?" icon="trash" class="text-red-600 dark:text-red-400">Hapus (Trash)</flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                    @endif
                                    <flux:modal.close class="hidden sm:inline-block">
                                        <flux:button variant="ghost" size="sm" icon="x-mark" aria-label="{{ __('Close modal') }}" class="text-zinc-400 hover:text-zinc-800 dark:text-zinc-500 dark:hover:text-white" />
                                    </flux:modal.close>
                                </div>
                            </div>
                        </div>
                </div>

                @php
                    $currentColObj = collect($columns)->firstWhere('id', $selectedProject['workspace_column_id'] ?? null);
                    $isInReviewColumn = ($currentColObj['type'] ?? 'normal') === 'review';
                    $incompleteBlockers = collect($selectedProject['linked_from'] ?? [])
                        ->filter(function ($lnk) {
                            if (($lnk['relation_type'] ?? '') !== 'blocks') return false;
                            $blocker = $lnk['from_project'] ?? null;
                            if (!$blocker) return false;
                            return empty($blocker['completed_at']) && (($blocker['workspace_column']['type'] ?? 'normal') !== 'done');
                        })
                        ->values();
                @endphp

                @if($isTaskLocked && !$isAdminOrLeader)
                <div class="bg-amber-50 dark:bg-amber-900/20 border-l-4 border-amber-500 rounded-r-lg p-2 sm:p-3 mx-3 sm:mx-6 mt-2 sm:mt-3 flex items-center gap-2 sm:gap-3 text-amber-700 dark:text-amber-400 text-[11px] sm:text-sm font-medium shadow-sm shrink-0">
                    <flux:icon.lock-closed class="w-4 h-4 sm:w-5 sm:h-5 shrink-0 text-amber-500" />
                    <div>Task ini sedang dalam tahap evaluasi atau selesai. Hak edit untuk sementara dikunci.</div>
                </div>
                @elseif(!$isAdminOrLeader && !$canEditTask)
                <div class="bg-zinc-50 dark:bg-zinc-800/60 border-l-4 border-zinc-400 dark:border-zinc-600 rounded-r-lg p-2 sm:p-3 mx-3 sm:mx-6 mt-2 sm:mt-3 flex items-center gap-2 sm:gap-3 text-zinc-600 dark:text-zinc-300 text-[11px] sm:text-sm font-medium shrink-0">
                    <flux:icon.eye class="w-4 h-4 shrink-0 text-zinc-400" />
                    <div>Mode Lihat Saja — Anda tidak ditugaskan pada tugas ini, sehingga hanya dapat melihat detail dan berdiskusi.</div>
                </div>
                @endif

                @if($incompleteBlockers->isNotEmpty())
                <div class="bg-rose-50 dark:bg-rose-950/30 border-l-4 border-rose-500 rounded-r-lg p-2 sm:p-3 mx-3 sm:mx-6 mt-2 sm:mt-3 flex items-start gap-2 sm:gap-3 text-rose-700 dark:text-rose-300 text-[11px] sm:text-sm font-medium shadow-sm shrink-0">
                    <flux:icon.exclamation-triangle class="w-4 h-4 sm:w-5 sm:h-5 shrink-0 text-rose-500 mt-0.5" />
                    <div>
                        <span class="font-bold">Menunggu Dependency:</span>
                        Tugas ini diblokir oleh
                        @foreach($incompleteBlockers as $bLink)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-rose-100 dark:bg-rose-900/40 font-semibold mx-0.5">{{ $bLink['from_project']['title'] ?? 'Task' }}</span>{{ !$loop->last ? ',' : '' }}
                        @endforeach
                        yang belum berstatus Done.
                    </div>
                </div>
                @endif

                @if($isInReviewColumn && $isAdminOrLeader)
                <div x-data="{ showRevForm: false }" class="bg-indigo-50/80 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-800/60 rounded-xl p-2 sm:p-3 mx-3 sm:mx-6 mt-2 sm:mt-3 shrink-0 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-[11px] sm:text-sm font-semibold text-indigo-800 dark:text-indigo-200">
                            <flux:icon.shield-check class="w-4 h-4 text-indigo-500 shrink-0" />
                            <span>Tugas berada di kolom Review — butuh persetujuan Leader/Admin.</span>
                        </div>
                        <div class="flex items-center gap-1.5 sm:gap-2">
                            <flux:button size="xs" variant="ghost" class="text-amber-700 dark:text-amber-300 hover:bg-amber-100/70 dark:hover:bg-amber-900/30" @click="showRevForm = !showRevForm">
                                Minta Revisi
                            </flux:button>
                            <flux:button size="xs" variant="primary" icon="check" wire:click="approveReviewTask">
                                Approve → Done
                            </flux:button>
                        </div>
                    </div>
                    <div x-show="showRevForm" x-cloak class="flex items-center gap-2 pt-1">
                        <input type="text" wire:model="revisionNote" placeholder="Catatan revisi untuk tim..." class="flex-1 h-8 text-xs rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-zinc-900 px-3 outline-none focus:ring-2 focus:ring-indigo-500/20 dark:text-white" @keydown.enter="$wire.requestRevisionTask()" />
                        <flux:button size="xs" variant="danger" wire:click="requestRevisionTask">Kirim Revisi</flux:button>
                    </div>
                </div>
                @endif

                {{-- Main Scrollable Content (Normal single-column vs 2-grid Fullscreen on Tablet & PC) --}}
                <div @scroll="if (!isFullscreen) isScrolled = $el.scrollTop > 8"
                     :class="isFullscreen ? 'flex-1 min-h-0 overflow-y-auto sm:overflow-hidden px-3 sm:px-0 pb-4 sm:pb-0 sm:flex sm:flex-col custom-scrollbar' : 'flex-1 min-h-0 overflow-y-auto px-3 sm:px-6 pb-4 sm:pb-6 custom-scrollbar'">

                    <div :class="isFullscreen ? 'space-y-3 sm:space-y-0 sm:grid sm:grid-cols-12 sm:grid-rows-[minmax(0,1fr)] sm:flex-1 sm:min-h-0 sm:h-full' : 'space-y-3 sm:space-y-8'">

                    {{-- RIGHT SIDEBAR WHEN FULLSCREEN (Metadata, KR, Dependencies) --}}
                    <div :class="isFullscreen ? 'space-y-3 sm:space-y-5 sm:order-2 sm:col-span-5 md:col-span-5 lg:col-span-4 xl:col-span-3 sm:overflow-y-auto sm:h-full sm:border-l sm:border-zinc-200 dark:sm:border-zinc-800 sm:bg-zinc-50/70 dark:sm:bg-zinc-900/40 sm:px-4 lg:px-5 sm:py-5 custom-scrollbar' : 'space-y-3 sm:space-y-6'">

                    {{-- 2. Metadata (Leader Editable Controls vs Member ClickUp Compact View) --}}
                    @php
                        $currentPriority = $selectedProject['priority'] ?? 'normal';
                        $pConfig = match($currentPriority) {
                            'critical' => ['label' => 'Critical', 'color' => '#ef4444'],
                            'high'     => ['label' => 'High', 'color' => '#f97316'],
                            'normal'   => ['label' => 'Normal', 'color' => '#64748b'],
                            'low'      => ['label' => 'Low', 'color' => '#94a3b8'],
                            default    => ['label' => 'Normal', 'color' => '#64748b'],
                        };
                        $selectedPlatforms = \App\Models\Task::parsePlatforms($selectedProject['platform'] ?? null);
                        $estMin = (int) ($selectedProject['estimated_minutes'] ?? 0);
                        $estLabel = $estMin > 0 ? (intdiv($estMin, 60) > 0 ? intdiv($estMin, 60) . 'j' . ($estMin % 60 > 0 ? ' ' . ($estMin % 60) . 'm' : '') : $estMin . 'm') : 'Set estimasi';
                        $canDeletePlatforms = auth()->user()?->hasRole(['Manager', 'Super Admin']) ?? false;
                    @endphp

                    @if($isAdminOrLeader)
                    <div :class="isFullscreen ? 'ml-0 pt-0 grid grid-cols-2 sm:gap-x-3 sm:gap-y-3.5 gap-x-2.5 gap-y-2' : 'ml-0 sm:ml-14 pt-2 sm:pt-4 grid grid-cols-2 sm:flex sm:flex-wrap gap-x-2.5 gap-y-2 sm:gap-8'">
                        {{-- Members --}}
                        <div class="space-y-1 sm:space-y-2.5" :class="isFullscreen ? 'sm:col-span-2' : ''">
                            <h3 class="text-[9px] sm:text-[10px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-widest">Assignees</h3>
                            <div class="flex items-center gap-1 sm:gap-1.5 flex-wrap">
                                @forelse($selectedProject['assignees'] ?? [] as $assignee)
                                    <div class="w-7 h-7 sm:w-9 sm:h-9 rounded-full bg-gradient-to-br from-indigo-100 to-purple-100 dark:from-indigo-500/20 dark:to-purple-500/20 border-2 border-white dark:border-zinc-900 shadow-sm flex items-center justify-center text-xs sm:text-sm font-bold text-indigo-700 dark:text-indigo-300 hover:-translate-y-1 hover:shadow-md transition-all duration-300" title="{{ $assignee['name'] }}">
                                        {{ substr($assignee['name'], 0, 1) }}
                                    </div>
                                @empty
                                    <span class="text-xs sm:text-sm text-zinc-400 italic">Unassigned</span>
                                @endforelse
                                <flux:dropdown>
                                    <button class="w-7 h-7 sm:w-9 sm:h-9 rounded-full bg-zinc-100/80 hover:bg-zinc-200 dark:bg-zinc-800/80 dark:hover:bg-zinc-700 border-2 border-dashed border-zinc-300 dark:border-zinc-600 flex items-center justify-center text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300 hover:scale-105 hover:shadow-sm transition-all duration-300">
                                        <flux:icon.plus class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                                    </button>
                                    <flux:menu class="max-h-64 overflow-y-auto w-64">
                                        <flux:menu.heading>Assign Members</flux:menu.heading>
                                        @if(isset($workspace['users']))
                                            @foreach($workspace['users'] as $user)
                                                <flux:menu.checkbox wire:click="toggleAssignee({{ $user['id'] }})" :checked="collect($selectedProject['assignees'] ?? [])->pluck('id')->contains($user['id'])">
                                                    {{ $user['name'] }}
                                                </flux:menu.checkbox>
                                            @endforeach
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            </div>
                        </div>

                        {{-- Labels --}}
                        <div class="space-y-1 sm:space-y-2.5" :class="isFullscreen ? 'sm:col-span-2' : ''">
                            <h3 class="text-[9px] sm:text-[10px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-widest">Labels</h3>
                            <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
                                @forelse($selectedProject['labels'] ?? [] as $label)
                                    @php
                                        $labelHex = \App\Models\TaskLabel::resolveHexColor($label['color'] ?? null);
                                    @endphp
                                    <span class="px-2 sm:px-3 py-0.5 sm:py-1.5 text-[11px] sm:text-xs font-bold rounded-md sm:rounded-lg text-white shadow-sm hover:-translate-y-0.5 hover:shadow transition-all duration-300" style="background-color: {{ $labelHex }}">
                                        {{ $label['name'] }}
                                    </span>
                                @empty
                                    <span class="px-2 sm:px-3 py-0.5 sm:py-1.5 text-[11px] sm:text-xs font-medium rounded-md sm:rounded-lg bg-zinc-100 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 border border-zinc-200 dark:border-zinc-700 shadow-sm">
                                        None
                                    </span>
                                @endforelse
                                <flux:dropdown>
                                    <button class="h-6 sm:h-8 px-2 sm:px-2.5 rounded-md sm:rounded-lg bg-zinc-100/80 hover:bg-zinc-200 dark:bg-zinc-800/80 dark:hover:bg-zinc-700 border-2 border-dashed border-zinc-300 dark:border-zinc-600 flex items-center justify-center text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300 hover:scale-105 hover:shadow-sm transition-all duration-300">
                                        <flux:icon.plus class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                                    </button>
                                    <flux:menu class="max-h-80 overflow-y-auto w-64">
                                        <flux:menu.heading>Assign Labels</flux:menu.heading>
                                        @foreach($availableLabels as $label)
                                            @php
                                                $optLabelHex = \App\Models\TaskLabel::resolveHexColor($label['color'] ?? null);
                                            @endphp
                                            <flux:menu.checkbox wire:click="toggleLabel({{ $label['id'] }})" :checked="collect($selectedProject['labels'] ?? [])->pluck('id')->contains($label['id'])">
                                                <div class="flex items-center justify-between w-full group/label">
                                                    <div class="flex items-center gap-2">
                                                        <div class="w-3 h-3 rounded-full shadow-sm" style="background-color: {{ $optLabelHex }}"></div>
                                                        <span>{{ $label['name'] }}</span>
                                                    </div>
                                                    <button wire:click.stop="deleteLabel({{ $label['id'] }})" wire:confirm="Hapus label ini secara permanen?" class="opacity-0 group-hover/label:opacity-100 text-red-400 hover:text-red-600 transition-all px-1" title="Hapus Label">
                                                        <flux:icon.trash class="w-3.5 h-3.5" />
                                                    </button>
                                                </div>
                                            </flux:menu.checkbox>
                                        @endforeach
                                        <flux:menu.separator />
                                        <flux:menu.item @click="$flux.modal('create-label-modal').show()">
                                            <div class="flex items-center gap-2 text-indigo-600 dark:text-indigo-400 font-medium w-full">
                                                <flux:icon.plus class="w-4 h-4" />
                                                Buat Label Baru
                                            </div>
                                        </flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </div>
                        </div>

                        {{-- Platform (Multi-select, Add, Edit, & Manager/Super Admin Delete) --}}
                        <div class="space-y-1 sm:space-y-2.5" :class="isFullscreen ? 'col-span-2' : 'col-span-2 sm:col-span-1'" x-data="{ openPlatformMenu: false, newPlatformName: '', editingPlatformId: null, editPlatformName: '' }">
                            <h3 class="text-[9px] sm:text-[10px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-widest">Platform</h3>
                            <div class="relative">
                                <button type="button"
                                        @click="openPlatformMenu = !openPlatformMenu; editingPlatformId = null"
                                        class="flex items-center gap-1.5 sm:gap-2 bg-zinc-100/80 dark:bg-zinc-800/80 border border-zinc-200 dark:border-zinc-700 px-2 sm:px-3 py-1 sm:py-1.5 rounded-lg hover:bg-zinc-200/80 dark:hover:bg-zinc-700 hover:shadow-sm transition-all duration-300 shadow-sm cursor-pointer group">
                                    <flux:icon.device-phone-mobile class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-zinc-400 shrink-0" />
                                    @if(!empty($selectedPlatforms))
                                        <div class="flex flex-wrap items-center gap-1">
                                            @foreach($selectedPlatforms as $sPlat)
                                                <span class="px-1.5 py-0.5 rounded bg-white dark:bg-zinc-900 border border-zinc-200/80 dark:border-zinc-700 text-[11px] sm:text-xs font-semibold text-zinc-700 dark:text-zinc-200 whitespace-nowrap">{{ $sPlat }}</span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-xs sm:text-sm font-semibold text-zinc-700 dark:text-zinc-200">General</span>
                                    @endif
                                    <flux:icon.chevron-down class="w-3 h-3 text-zinc-400 group-hover:text-zinc-600 dark:group-hover:text-zinc-300 transition-colors ml-0.5 sm:ml-1 shrink-0" />
                                </button>
                                <div x-show="openPlatformMenu" @click.away="openPlatformMenu = false; editingPlatformId = null" x-cloak :class="isFullscreen ? 'left-0 sm:left-0 sm:right-0 sm:w-full min-w-[230px]' : 'left-0 w-[min(18rem,calc(100vw-2rem))] sm:w-72'" class="absolute top-full mt-2 z-50 p-2.5 rounded-xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 shadow-xl space-y-2">
                                    <div class="px-1.5 py-0.5 flex items-center justify-between">
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-zinc-400">Pilih Multi Platform</span>
                                        <span class="text-[10px] text-zinc-400">{{ count($selectedPlatforms) }} dipilih</span>
                                    </div>
                                    <div class="max-h-52 overflow-y-auto space-y-1 custom-scrollbar pr-0.5">
                                        @forelse($availablePlatforms as $platOpt)
                                            @php
                                                $isPlatSelected = collect($selectedPlatforms)->contains(fn ($p) => mb_strtolower($p) === mb_strtolower($platOpt['name']));
                                            @endphp
                                            <div wire:key="platform-opt-{{ $platOpt['id'] }}" class="group/plat flex items-center gap-1 rounded-lg px-1.5 py-1 hover:bg-zinc-100/80 dark:hover:bg-zinc-800/80 transition-colors {{ $isPlatSelected ? 'bg-indigo-50/70 dark:bg-indigo-950/30' : '' }}">
                                                <template x-if="editingPlatformId !== {{ $platOpt['id'] }}">
                                                    <div class="flex items-center justify-between gap-1.5 w-full min-w-0">
                                                        <button type="button"
                                                                wire:click="togglePlatform({{ $platOpt['id'] }})"
                                                                class="flex items-center gap-2 flex-1 min-w-0 text-left text-xs font-medium cursor-pointer py-0.5 {{ $isPlatSelected ? 'text-indigo-700 dark:text-indigo-300 font-semibold' : 'text-zinc-700 dark:text-zinc-200' }}">
                                                            <span class="w-4 h-4 rounded border flex items-center justify-center shrink-0 {{ $isPlatSelected ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-zinc-300 dark:border-zinc-600 bg-white dark:bg-zinc-900' }}">
                                                                @if($isPlatSelected)
                                                                    <flux:icon.check class="w-3 h-3" />
                                                                @endif
                                                            </span>
                                                            <span class="truncate">{{ $platOpt['name'] }}</span>
                                                        </button>
                                                        <div class="flex items-center gap-0.5 shrink-0 opacity-100 lg:opacity-0 group-hover/plat:opacity-100 transition-opacity">
                                                            <button type="button"
                                                                    @click.stop="editingPlatformId = {{ $platOpt['id'] }}; editPlatformName = {{ Js::from($platOpt['name']) }}; $nextTick(() => $refs['editPlatInput_' + {{ $platOpt['id'] }}]?.focus())"
                                                                    title="Edit Platform"
                                                                    class="p-1 rounded text-zinc-400 hover:text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-900/30">
                                                                <flux:icon.pencil class="w-3 h-3" />
                                                            </button>
                                                            @if($canDeletePlatforms)
                                                                <button type="button"
                                                                        wire:click.stop="deletePlatform({{ $platOpt['id'] }})"
                                                                        wire:confirm="Hapus platform '{{ $platOpt['name'] }}' dari workspace ini?"
                                                                        title="Hapus Platform"
                                                                        class="p-1 rounded text-zinc-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30">
                                                                    <flux:icon.trash class="w-3 h-3" />
                                                                </button>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </template>
                                                <template x-if="editingPlatformId === {{ $platOpt['id'] }}">
                                                    <div class="flex items-center gap-1 w-full" @click.stop>
                                                        <input type="text"
                                                               x-ref="editPlatInput_{{ $platOpt['id'] }}"
                                                               x-model="editPlatformName"
                                                               @keydown.enter.prevent="if(editPlatformName.trim()) { $wire.renamePlatform({{ $platOpt['id'] }}, editPlatformName).then(() => { editingPlatformId = null; }); }"
                                                               @keydown.escape="editingPlatformId = null"
                                                               class="flex-1 h-7 text-xs rounded-md border border-indigo-400 bg-white dark:bg-zinc-900 px-2 text-zinc-800 dark:text-zinc-100 outline-none" />
                                                        <button type="button"
                                                                @click="if(editPlatformName.trim()) { $wire.renamePlatform({{ $platOpt['id'] }}, editPlatformName).then(() => { editingPlatformId = null; }); }"
                                                                class="p-1 text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-900/30 rounded"
                                                                title="Simpan">
                                                            <flux:icon.check class="w-3.5 h-3.5" />
                                                        </button>
                                                        <button type="button"
                                                                @click="editingPlatformId = null"
                                                                class="p-1 text-zinc-400 hover:text-zinc-600 rounded"
                                                                title="Batal">
                                                            <flux:icon.x-mark class="w-3.5 h-3.5" />
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>
                                        @empty
                                            <div class="py-3 text-center text-xs text-zinc-400 italic">Belum ada platform.</div>
                                        @endforelse
                                    </div>
                                    <div class="pt-2 border-t border-zinc-100 dark:border-zinc-800 flex items-center gap-1.5">
                                        <input type="text" x-model="newPlatformName" placeholder="Tambah platform baru..." class="flex-1 h-7 text-xs rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 px-2 text-zinc-800 dark:text-zinc-200 outline-none focus:border-indigo-400" @keydown.enter.prevent="if(newPlatformName.trim()) { $wire.addPlatform(newPlatformName).then(() => { newPlatformName = ''; }); }" />
                                        <flux:button size="xs" variant="primary" @click="if(newPlatformName.trim()) { $wire.addPlatform(newPlatformName).then(() => { newPlatformName = ''; }); }">Tambah</flux:button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Priority --}}
                        <div class="space-y-1 sm:space-y-2.5">
                            <h3 class="text-[9px] sm:text-[10px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-widest">Priority</h3>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <flux:dropdown>
                                    <button class="flex items-center gap-1.5 sm:gap-2 bg-zinc-100/80 dark:bg-zinc-800/80 border border-zinc-200 dark:border-zinc-700 px-2 sm:px-3 py-1 sm:py-1.5 rounded-lg hover:bg-zinc-200/80 dark:hover:bg-zinc-700 hover:shadow-sm transition-all duration-300 cursor-pointer group shadow-sm">
                                        <div class="w-2.5 h-2.5 sm:w-3 sm:h-3 rounded-full shadow-inner border border-white/20" style="background-color: {{ $pConfig['color'] }}"></div>
                                        <span class="text-xs sm:text-sm font-semibold text-zinc-700 dark:text-zinc-200">{{ $pConfig['label'] }}</span>
                                        <flux:icon.chevron-down class="w-3 h-3 text-zinc-400 group-hover:text-zinc-600 dark:group-hover:text-zinc-300 transition-colors ml-0.5 sm:ml-1" />
                                    </button>
                                    <flux:menu>
                                        <flux:menu.heading>Ubah Prioritas</flux:menu.heading>
                                        <flux:menu.item wire:click="updateProjectField('priority', 'critical')">
                                            <div class="flex items-center gap-2"><div class="w-2.5 h-2.5 rounded-full bg-red-500"></div> Critical</div>
                                        </flux:menu.item>
                                        <flux:menu.item wire:click="updateProjectField('priority', 'high')">
                                            <div class="flex items-center gap-2"><div class="w-2.5 h-2.5 rounded-full bg-orange-500"></div> High</div>
                                        </flux:menu.item>
                                        <flux:menu.item wire:click="updateProjectField('priority', 'normal')">
                                            <div class="flex items-center gap-2"><div class="w-2.5 h-2.5 rounded-full bg-slate-500"></div> Normal</div>
                                        </flux:menu.item>
                                        <flux:menu.item wire:click="updateProjectField('priority', 'low')">
                                            <div class="flex items-center gap-2"><div class="w-2.5 h-2.5 rounded-full bg-slate-400"></div> Low</div>
                                        </flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </div>
                        </div>

                        {{-- Start Date --}}
                        <div class="space-y-1 sm:space-y-2.5">
                            <h3 class="text-[9px] sm:text-[10px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-widest">Start Date</h3>
                            <div class="relative overflow-hidden flex items-center gap-1.5 sm:gap-2 bg-zinc-100/80 dark:bg-zinc-800/80 border border-zinc-200 dark:border-zinc-700 px-2 sm:px-3 py-1 sm:py-1.5 rounded-lg transition-all duration-300 shadow-sm hover:bg-zinc-200/80 dark:hover:bg-zinc-700 hover:shadow-sm cursor-pointer group">
                                <flux:icon.calendar class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-zinc-400 shrink-0" />
                                <span class="text-xs sm:text-sm font-semibold text-zinc-700 dark:text-zinc-200 whitespace-nowrap truncate">
                                    {{ $selectedProject['start_date'] ? \Carbon\Carbon::parse($selectedProject['start_date'])->format('d M Y') : 'Set start' }}
                                </span>
                                <flux:icon.chevron-down class="w-3 h-3 text-zinc-400 group-hover:text-zinc-600 dark:group-hover:text-zinc-300 transition-colors ml-auto sm:ml-1 shrink-0" />
                                <input type="date" onclick="this.showPicker()" value="{{ $selectedProject['start_date'] ? \Carbon\Carbon::parse($selectedProject['start_date'])->format('Y-m-d') : '' }}" @change="$wire.updateProjectField('start_date', $event.target.value)" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" />
                            </div>
                        </div>

                        {{-- Due Date --}}
                        <div class="space-y-1 sm:space-y-2.5" :class="isFullscreen ? 'sm:col-span-2' : ''">
                            <h3 class="text-[9px] sm:text-[10px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-widest">Due Date</h3>
                            <div class="relative overflow-hidden flex items-center gap-1.5 sm:gap-2 bg-zinc-100/80 dark:bg-zinc-800/80 border border-zinc-200 dark:border-zinc-700 px-2 sm:px-3 py-1 sm:py-1.5 rounded-lg transition-all duration-300 shadow-sm hover:bg-zinc-200/80 dark:hover:bg-zinc-700 hover:shadow-sm cursor-pointer group">
                                <flux:icon.calendar-days class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-zinc-400 shrink-0" />
                                <span class="text-xs sm:text-sm font-semibold text-zinc-700 dark:text-zinc-200 whitespace-nowrap truncate">
                                    {{ $selectedProject['due_date'] ? \Carbon\Carbon::parse($selectedProject['due_date'])->format('d M Y') : 'Set date' }}
                                </span>
                                @if($selectedProject['due_date'])
                                    @if(!empty($selectedProject['completed_at']))
                                        <span class="text-[9px] sm:text-[10px] font-bold text-emerald-700 bg-emerald-100 dark:bg-emerald-500/20 dark:text-emerald-400 px-1.5 sm:px-2 py-0.5 rounded-md uppercase tracking-wider shrink-0">Done</span>
                                    @elseif(\Carbon\Carbon::parse($selectedProject['due_date'])->endOfDay()->isPast())
                                        <span class="text-[9px] sm:text-[10px] font-bold text-red-700 bg-red-100 dark:bg-red-500/20 dark:text-red-400 px-1.5 sm:px-2 py-0.5 rounded-md uppercase tracking-wider shrink-0">Overdue</span>
                                    @else
                                        <span class="text-[9px] sm:text-[10px] font-bold text-emerald-700 bg-emerald-100 dark:bg-emerald-500/20 dark:text-emerald-400 px-1.5 sm:px-2 py-0.5 rounded-md uppercase tracking-wider shrink-0">Due</span>
                                    @endif
                                @endif
                                <flux:icon.chevron-down class="w-3 h-3 text-zinc-400 group-hover:text-zinc-600 dark:group-hover:text-zinc-300 transition-colors ml-auto sm:ml-1 shrink-0" />
                                <input type="date" onclick="this.showPicker()" value="{{ $selectedProject['due_date'] ? \Carbon\Carbon::parse($selectedProject['due_date'])->format('Y-m-d') : '' }}" @change="$wire.updateProjectField('due_date', $event.target.value)" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" />
                            </div>
                        </div>

                        {{-- Budget --}}
                        <div class="space-y-1 sm:space-y-2.5" :class="isFullscreen ? 'sm:col-span-2' : ''" x-data="{ editingBudget: false, localBudget: {{ Js::from($selectedProject['budget'] ?? '') }} }">
                            <h3 class="text-[9px] sm:text-[10px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-widest">Budget</h3>
                            <div x-show="!editingBudget" @click="editingBudget = true; $nextTick(() => $refs.budgetInput.focus())" class="flex items-center gap-1.5 sm:gap-2 bg-zinc-100/80 dark:bg-zinc-800/80 border border-zinc-200 dark:border-zinc-700 px-2 sm:px-3 py-1 sm:py-1.5 rounded-lg hover:bg-zinc-200/80 dark:hover:bg-zinc-700 cursor-pointer shadow-sm">
                                <flux:icon.banknotes class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-zinc-400 shrink-0" />
                                <span class="text-xs sm:text-sm font-semibold text-zinc-700 dark:text-zinc-200 whitespace-nowrap truncate">{{ $selectedProject['budget'] ?: 'Set budget' }}</span>
                            </div>
                            <div x-show="editingBudget" x-cloak @click.away="editingBudget = false">
                                <input x-ref="budgetInput" type="text" x-model="localBudget" placeholder="cth. Rp 1.500.000" @keydown.enter="$wire.updateProjectField('budget', localBudget).then(() => editingBudget = false)" @keydown.escape="editingBudget = false" class="w-full sm:w-36 h-8 sm:h-9 text-xs sm:text-sm rounded-lg border-2 border-indigo-400 bg-white dark:bg-zinc-900 px-2.5 outline-none dark:text-white" />
                            </div>
                        </div>

                        {{-- Estimasi Waktu (Custom manual input & edit + quick presets) --}}
                        <div class="space-y-1 sm:space-y-2.5"
                             :class="isFullscreen ? 'sm:col-span-2' : ''"
                             wire:key="task-estimate-{{ $selectedProject['id'] ?? 'new' }}-{{ $estMin }}"
                             x-data="{
                                openEstMenu: false,
                                estHours: {{ intdiv($estMin, 60) }},
                                estMinutes: {{ $estMin % 60 }},
                                syncFromServer() {
                                    this.estHours = {{ intdiv($estMin, 60) }};
                                    this.estMinutes = {{ $estMin % 60 }};
                                }
                             }">
                            <h3 class="text-[9px] sm:text-[10px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-widest">Estimasi</h3>
                            <div class="relative">
                                <button type="button"
                                        @click="openEstMenu = !openEstMenu; if(openEstMenu) { syncFromServer(); $nextTick(() => $refs.estHoursInput?.focus()); }"
                                        class="flex items-center gap-1.5 sm:gap-2 bg-zinc-100/80 dark:bg-zinc-800/80 border border-zinc-200 dark:border-zinc-700 px-2 sm:px-3 py-1 sm:py-1.5 rounded-lg hover:bg-zinc-200/80 dark:hover:bg-zinc-700 transition-all shadow-sm cursor-pointer group">
                                    <flux:icon.clock class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-zinc-400 shrink-0" />
                                    <span class="text-xs sm:text-sm font-semibold text-zinc-700 dark:text-zinc-200 whitespace-nowrap tabular-nums">{{ trim($estLabel) }}</span>
                                    <flux:icon.chevron-down class="w-3 h-3 text-zinc-400 group-hover:text-zinc-600 dark:group-hover:text-zinc-300 transition-colors ml-0.5 shrink-0" />
                                </button>

                                <div x-show="openEstMenu" @click.away="openEstMenu = false" x-cloak :class="isFullscreen ? 'left-0 sm:left-0 sm:right-0 sm:w-full min-w-[220px]' : 'right-0 sm:left-auto w-[min(16.5rem,calc(100vw-2rem))] sm:w-64'" class="absolute top-full mt-2 z-50 p-3 rounded-xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 shadow-xl space-y-3">
                                    <div>
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-zinc-400 mb-2">Input / Edit Estimasi</div>
                                        <div class="grid grid-cols-2 gap-2">
                                            <div>
                                                <label class="block text-[10px] font-semibold text-zinc-500 mb-1">Jam</label>
                                                <input x-ref="estHoursInput" type="number" min="0" max="1600" x-model="estHours" @keydown.enter.prevent="$wire.saveCustomEstimate(estHours, estMinutes).then(() => openEstMenu = false)" class="w-full h-8 text-xs font-semibold text-center rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-100 outline-none focus:border-indigo-400" />
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-semibold text-zinc-500 mb-1">Menit</label>
                                                <input type="number" min="0" max="10000" x-model="estMinutes" @keydown.enter.prevent="$wire.saveCustomEstimate(estHours, estMinutes).then(() => openEstMenu = false)" class="w-full h-8 text-xs font-semibold text-center rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-100 outline-none focus:border-indigo-400" />
                                            </div>
                                        </div>
                                        <div class="flex items-center justify-end gap-1.5 mt-2">
                                            <flux:button size="xs" variant="primary" class="w-full" @click="$wire.saveCustomEstimate(estHours, estMinutes).then(() => openEstMenu = false)">Simpan Estimasi</flux:button>
                                        </div>
                                    </div>

                                    <div class="pt-2 border-t border-zinc-100 dark:border-zinc-800">
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-zinc-400 mb-1.5">Preset Cepat</div>
                                        <div class="grid grid-cols-3 gap-1">
                                            @foreach([30 => '30m', 60 => '1j', 120 => '2j', 240 => '4j', 480 => '8j', 960 => '16j'] as $mins => $lbl)
                                                <button type="button"
                                                        wire:click="updateProjectField('estimated_minutes', {{ $mins }})"
                                                        @click="openEstMenu = false"
                                                        class="px-2 py-1 rounded-md text-xs font-semibold transition-colors cursor-pointer {{ $estMin === $mins ? 'bg-indigo-600 text-white' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700' }}">
                                                    {{ $lbl }}
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>

                                    @if($estMin > 0)
                                    <div class="pt-2 border-t border-zinc-100 dark:border-zinc-800">
                                        <button type="button"
                                                wire:click="updateProjectField('estimated_minutes', null)"
                                                @click="openEstMenu = false"
                                                class="w-full text-center py-1 rounded-md text-xs font-semibold text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/30 transition-colors cursor-pointer">
                                            Hapus Estimasi
                                        </button>
                                    </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                    @else
                    {{-- Member / Observer Read-Only: ClickUp Compact Summary Strip --}}
                    @php
                        $memberAssignees = $selectedProject['assignees'] ?? [];
                        $hasStartDate = !empty($selectedProject['start_date']);
                        $hasDueDate = !empty($selectedProject['due_date']);
                        $dueStatusText = null;
                        $dueStatusClasses = '';
                        if ($hasDueDate) {
                            if (!empty($selectedProject['completed_at'])) {
                                $dueStatusText = 'DONE';
                                $dueStatusClasses = 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-400';
                            } elseif (\Carbon\Carbon::parse($selectedProject['due_date'])->endOfDay()->isPast()) {
                                $dueStatusText = 'OVERDUE';
                                $dueStatusClasses = 'bg-red-100 text-red-700 dark:bg-red-500/20 dark:text-red-400';
                            } else {
                                $dueStatusText = 'DUE';
                                $dueStatusClasses = 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-400';
                            }
                        }
                    @endphp
                    <div :class="isFullscreen ? 'ml-0 pt-0' : 'ml-0 sm:ml-14 pt-1.5 sm:pt-4'">
                        <div x-show="isFullscreen" x-cloak class="hidden sm:block text-[10px] font-bold uppercase tracking-widest text-zinc-400 dark:text-zinc-500 mb-2">Detail Tugas</div>
                        <div class="rounded-xl border border-zinc-200/80 dark:border-zinc-800 bg-zinc-50/70 dark:bg-zinc-800/30 p-2 sm:p-3.5 space-y-1.5 sm:space-y-2.5" :class="isFullscreen ? 'sm:bg-white dark:sm:bg-zinc-900' : ''">
                            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                                {{-- Assignees Chip --}}
                                <div class="inline-flex items-center gap-1.5 sm:gap-2 h-6 sm:h-7 px-2 sm:px-2.5 rounded-full text-[11px] sm:text-xs font-semibold bg-white dark:bg-zinc-900 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-700 dark:text-zinc-200 whitespace-nowrap shadow-2xs"
                                     title="{{ !empty($memberAssignees) ? collect($memberAssignees)->pluck('name')->implode(', ') : 'Unassigned' }}">
                                    @if(!empty($memberAssignees))
                                        <div class="flex -space-x-1.5 shrink-0">
                                            @foreach(collect($memberAssignees)->take(3) as $assignee)
                                                <span class="w-3.5 h-3.5 sm:w-4 sm:h-4 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 ring-1 ring-white dark:ring-zinc-900 text-[8px] sm:text-[9px] font-bold inline-flex items-center justify-center">
                                                    {{ mb_substr($assignee['name'], 0, 1) }}
                                                </span>
                                            @endforeach
                                        </div>
                                        <span class="max-w-[130px] sm:max-w-[180px] truncate">{{ collect($memberAssignees)->pluck('name')->implode(', ') }}</span>
                                    @else
                                        <flux:icon.user class="w-3 h-3 sm:w-3.5 sm:h-3.5 text-zinc-400" />
                                        <span class="text-zinc-400 italic font-normal">Unassigned</span>
                                    @endif
                                </div>

                                {{-- Priority Chip --}}
                                <span class="inline-flex items-center gap-1 h-6 sm:h-7 px-2 sm:px-2.5 rounded-full text-[11px] sm:text-xs font-semibold whitespace-nowrap"
                                      style="background-color: {{ $pConfig['color'] }}18; color: {{ $pConfig['color'] }}; box-shadow: inset 0 0 0 1px {{ $pConfig['color'] }}35;">
                                    <span>↑ {{ $pConfig['label'] }}</span>
                                </span>

                                {{-- Platform Chips --}}
                                @foreach($selectedPlatforms as $platItem)
                                    <span class="inline-flex items-center gap-1 sm:gap-1.5 h-6 sm:h-7 px-2 sm:px-2.5 rounded-full text-[11px] sm:text-xs font-semibold bg-white dark:bg-zinc-900 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-700 dark:text-zinc-200 whitespace-nowrap shadow-2xs">
                                        <flux:icon.device-phone-mobile class="w-3 h-3 sm:w-3.5 sm:h-3.5 text-zinc-400" />
                                        <span>{{ $platItem }}</span>
                                    </span>
                                @endforeach

                                {{-- Schedule Chip (Start Date – Due Date) --}}
                                @if($hasStartDate || $hasDueDate)
                                    <div class="inline-flex items-center gap-1 sm:gap-1.5 h-6 sm:h-7 px-2 sm:px-2.5 rounded-full text-[11px] sm:text-xs font-semibold bg-white dark:bg-zinc-900 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-700 dark:text-zinc-200 whitespace-nowrap shadow-2xs">
                                        <flux:icon.calendar-days class="w-3 h-3 sm:w-3.5 sm:h-3.5 text-zinc-400 shrink-0" />
                                        <span>
                                            @if($hasStartDate && $hasDueDate)
                                                {{ \Carbon\Carbon::parse($selectedProject['start_date'])->format('d M') }} – {{ \Carbon\Carbon::parse($selectedProject['due_date'])->format('d M Y') }}
                                            @elseif($hasStartDate)
                                                Mulai {{ \Carbon\Carbon::parse($selectedProject['start_date'])->format('d M Y') }}
                                            @else
                                                {{ \Carbon\Carbon::parse($selectedProject['due_date'])->format('d M Y') }}
                                            @endif
                                        </span>
                                        @if($dueStatusText)
                                            <span class="px-1 sm:px-1.5 py-0.2 sm:py-0.5 rounded text-[9px] sm:text-[10px] font-bold uppercase tracking-wider {{ $dueStatusClasses }}">
                                                {{ $dueStatusText }}
                                            </span>
                                        @endif
                                    </div>
                                @endif

                                {{-- Estimate Chip --}}
                                @if($estMin > 0)
                                    <span class="inline-flex items-center gap-1 sm:gap-1.5 h-6 sm:h-7 px-2 sm:px-2.5 rounded-full text-[11px] sm:text-xs font-semibold bg-white dark:bg-zinc-900 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-700 dark:text-zinc-200 whitespace-nowrap tabular-nums shadow-2xs">
                                        <flux:icon.clock class="w-3 h-3 sm:w-3.5 sm:h-3.5 text-zinc-400" />
                                        <span>{{ trim($estLabel) }}</span>
                                    </span>
                                @endif

                                {{-- Budget Chip --}}
                                @if(!empty($selectedProject['budget']))
                                    <span class="inline-flex items-center gap-1 sm:gap-1.5 h-6 sm:h-7 px-2 sm:px-2.5 rounded-full text-[11px] sm:text-xs font-semibold bg-white dark:bg-zinc-900 border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-700 dark:text-zinc-200 whitespace-nowrap shadow-2xs">
                                        <flux:icon.banknotes class="w-3 h-3 sm:w-3.5 sm:h-3.5 text-zinc-400" />
                                        <span>{{ $selectedProject['budget'] }}</span>
                                    </span>
                                @endif
                            </div>

                            @if(!empty($selectedProject['labels']))
                            <div class="flex flex-wrap items-center gap-1 sm:gap-1.5 pt-1.5 sm:pt-2 border-t border-zinc-200/70 dark:border-zinc-700/60">
                                @foreach($selectedProject['labels'] as $label)
                                    @php
                                        $labelHex = \App\Models\TaskLabel::resolveHexColor($label['color'] ?? null);
                                    @endphp
                                    <span class="px-1.5 sm:px-2 py-0.5 rounded-md text-[11px] sm:text-xs font-semibold whitespace-nowrap"
                                          style="background-color: {{ $labelHex }}20; color: {{ $labelHex }}; border: 1px solid {{ $labelHex }}40;">
                                        {{ $label['name'] }}
                                    </span>
                                @endforeach
                            </div>
                            @endif
                        </div>
                    </div>
                    @endif

                    {{-- Key Results (OKR) --}}
                    @php
                        $linkedKrs = $selectedProject['key_results'] ?? [];
                        $allKrs = KeyResult::whereHas('objective', fn($q) => $q->where('workspace_id', $workspace['id']))->with('objective')->get();
                    @endphp
                    @if(count($linkedKrs) > 0 || ($isAdminOrLeader && $allKrs->isNotEmpty()))
                    <div :class="isFullscreen ? 'ml-0' : 'ml-0 sm:ml-14'">
                        <h3 class="text-[9px] sm:text-[10px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-widest mb-1.5 sm:mb-3">🎯 Key Results (OKR)</h3>
                        <div class="flex flex-wrap gap-1.5 sm:gap-2">
                            {{-- Already linked --}}
                            @foreach($linkedKrs as $kr)
                            <div class="flex items-center gap-1.5 px-2 sm:px-3 py-1 sm:py-1.5 bg-indigo-50 dark:bg-indigo-900/30 border border-indigo-200 dark:border-indigo-700 rounded-lg text-[11px] sm:text-xs font-medium text-indigo-700 dark:text-indigo-300 group">
                                <flux:icon.flag class="w-3 h-3 shrink-0" />
                                <span class="break-words font-medium" title="{{ $kr['title'] }}">{{ $kr['title'] }}</span>
                                @if($isAdminOrLeader)
                                <button wire:click="unlinkKeyResult({{ $kr['id'] }})"
                                        class="opacity-100 lg:opacity-0 group-hover:opacity-100 ml-1 text-indigo-400 hover:text-red-500 transition-all"
                                        title="Lepas hubungan">
                                    <flux:icon.x-mark class="w-3 h-3" />
                                </button>
                                @endif
                            </div>
                            @endforeach

                            {{-- Dropdown to add more --}}
                            @if($isAdminOrLeader && $allKrs->isNotEmpty())
                            <flux:dropdown>
                                <button class="h-7 sm:h-8 px-2 sm:px-2.5 rounded-lg bg-zinc-100/80 hover:bg-indigo-50 dark:bg-zinc-800/80 dark:hover:bg-indigo-900/20 border-2 border-dashed border-zinc-300 dark:border-zinc-600 hover:border-indigo-400 dark:hover:border-indigo-600 flex items-center gap-1.5 text-[11px] sm:text-xs text-zinc-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition-all">
                                    <flux:icon.plus class="w-3.5 h-3.5" />
                                    Kaitkan KR
                                </button>
                                <flux:menu class="max-h-64 overflow-y-auto w-72">
                                    <flux:menu.heading>Pilih Key Result</flux:menu.heading>
                                    @foreach($allKrs as $kr)
                                    @php
                                        $alreadyLinked = collect($linkedKrs)->pluck('id')->contains($kr->id);
                                    @endphp
                                    <flux:menu.item wire:click="{{ $alreadyLinked ? '' : 'linkKeyResult(' . $kr->id . ')' }}"
                                                   class="{{ $alreadyLinked ? 'opacity-50 cursor-default' : '' }}">
                                        <div class="flex items-start gap-2 w-full">
                                            <flux:icon.flag class="w-3.5 h-3.5 text-indigo-500 mt-0.5 shrink-0" />
                                            <div>
                                                <div class="text-sm font-medium leading-tight">{{ $kr->title }}</div>
                                                <div class="text-[10px] text-zinc-400 mt-0.5">{{ $kr->objective->title ?? '' }}</div>
                                            </div>
                                            @if($alreadyLinked)
                                            <flux:icon.check class="w-3.5 h-3.5 text-green-500 ml-auto shrink-0" />
                                            @endif
                                        </div>
                                    </flux:menu.item>
                                    @endforeach
                                </flux:menu>
                            </flux:dropdown>
                            @endif
                        </div>
                    </div>
                    @endif

                    {{-- Dependencies (Compact Relations Strip) --}}
                    @php
                        $outgoingLinks = collect($selectedProject['linked_to'] ?? []);
                        $incomingLinks = collect($selectedProject['linked_from'] ?? []);
                        $hasAnyLinks = $outgoingLinks->isNotEmpty() || $incomingLinks->isNotEmpty();
                    @endphp
                    @if($hasAnyLinks || $isAdminOrLeader)
                    <div :class="isFullscreen ? 'ml-0' : 'ml-0 sm:ml-14'">
                        <h3 class="text-[10px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-widest mb-2.5">🔗 Dependencies</h3>
                        <div class="flex flex-wrap items-center gap-2">
                            @foreach($incomingLinks as $lnk)
                                @php
                                    $other = $lnk['from_project'] ?? null;
                                    $isBlocks = ($lnk['relation_type'] ?? '') === 'blocks';
                                    $isOtherDone = $other && (!empty($other['completed_at']) || (($other['workspace_column']['type'] ?? 'normal') === 'done'));
                                @endphp
                                @if($other)
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs group {{ $isBlocks && !$isOtherDone ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300' : 'bg-zinc-50 dark:bg-zinc-800/60 border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-300' }}">
                                    <span class="font-bold uppercase text-[10px]">{{ $isBlocks ? 'Diblokir:' : 'Terkait:' }}</span>
                                    <span class="font-medium {{ $isOtherDone ? 'line-through opacity-60' : '' }}">{{ $other['title'] }}</span>
                                    @if($isOtherDone)
                                        <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">✓</span>
                                    @endif
                                    @if($isAdminOrLeader)
                                        <button type="button" wire:click="removeTaskLink({{ $lnk['id'] }})" class="opacity-100 lg:opacity-0 group-hover:opacity-100 text-zinc-400 hover:text-red-500 transition-opacity" title="Hapus relasi">
                                            <flux:icon.x-mark class="w-3 h-3" />
                                        </button>
                                    @endif
                                </div>
                                @endif
                            @endforeach

                            @foreach($outgoingLinks as $lnk)
                                @php
                                    $other = $lnk['to_project'] ?? null;
                                    $isBlocks = ($lnk['relation_type'] ?? '') === 'blocks';
                                @endphp
                                @if($other)
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs group bg-amber-50/70 dark:bg-amber-950/20 border-amber-200 dark:border-amber-800/50 text-amber-800 dark:text-amber-300">
                                    <span class="font-bold uppercase text-[10px]">{{ $isBlocks ? 'Memblokir:' : 'Terkait:' }}</span>
                                    <span class="font-medium">{{ $other['title'] }}</span>
                                    @if($isAdminOrLeader)
                                        <button type="button" wire:click="removeTaskLink({{ $lnk['id'] }})" class="opacity-100 lg:opacity-0 group-hover:opacity-100 text-zinc-400 hover:text-red-500 transition-opacity" title="Hapus relasi">
                                            <flux:icon.x-mark class="w-3 h-3" />
                                        </button>
                                    @endif
                                </div>
                                @endif
                            @endforeach

                            @if($isAdminOrLeader)
                                <button type="button"
                                        @click="$flux.modal('add-dependency-modal').show(); $nextTick(() => document.getElementById('dep-link-search-input')?.focus())"
                                        class="h-7 px-2.5 rounded-lg bg-zinc-100/80 hover:bg-indigo-50 dark:bg-zinc-800/80 dark:hover:bg-indigo-900/20 border-2 border-dashed border-zinc-300 dark:border-zinc-600 hover:border-indigo-400 flex items-center gap-1 text-xs text-zinc-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition-all cursor-pointer">
                                    <flux:icon.plus class="w-3.5 h-3.5" />
                                    <span>Tambah Relasi</span>
                                </button>
                            @endif
                        </div>
                    </div>
                    @endif
                    </div>

                    {{-- LEFT MAIN WORK COLUMN WHEN FULLSCREEN (Description, Sticky Tabs, Checklist, Lampiran, Time, Komentar) --}}
                    <div @scroll="if (isFullscreen) isScrolled = $el.scrollTop > 8"
                         :class="isFullscreen ? 'space-y-3 sm:space-y-4 sm:order-1 sm:col-span-7 md:col-span-7 lg:col-span-8 xl:col-span-9 sm:overflow-y-auto sm:h-full sm:min-h-0 sm:px-6 sm:pt-0 sm:pb-5 custom-scrollbar' : 'space-y-3 sm:space-y-5'">

                    {{-- 3. Description --}}
                    @php
                        $currentDesc = (string) ($selectedProject['description'] ?? '');
                        $isPlainDesc = $currentDesc === '' || strip_tags($currentDesc) === $currentDesc;
                    @endphp
                    <div class="flex items-start gap-4"
                         :class="isFullscreen ? 'sm:pt-4' : ''"
                         wire:key="task-desc-{{ $selectedProject['id'] ?? 'new' }}-{{ md5($currentDesc) }}"
                         x-data="{
                             editingPlain: false,
                             plainText: @js($isPlainDesc ? $currentDesc : ''),
                             isSavingPlain: false,
                             isRichHtml: @js(!$isPlainDesc),
                             descExpanded: false,
                             descOverflow: false,
                             checkDescHeight() {
                                 const el = this.$refs.descBody;
                                 if (el) this.descOverflow = el.scrollHeight > 110;
                             },
                             init() {
                                 this.$nextTick(() => this.checkDescHeight());
                             },
                             openPlain() {
                                 this.editingPlain = true;
                                 this.$nextTick(() => {
                                     const el = this.$refs.plainDescInput;
                                     if (el) {
                                         el.focus();
                                         el.style.height = 'auto';
                                         el.style.height = Math.max(110, el.scrollHeight) + 'px';
                                     }
                                 });
                             },
                             openRich(useCurrentPlain = false) {
                                 const content = useCurrentPlain ? this.plainText : @js($currentDesc);
                                 this.editingPlain = false;
                                 $wire.set('tempDescription', content, false);
                                 showEditor = true;
                             },
                             savePlain() {
                                 if (this.isSavingPlain) return;
                                 this.isSavingPlain = true;
                                 $wire.savePlainDescription(this.plainText).then(() => {
                                     this.isSavingPlain = false;
                                     this.editingPlain = false;
                                 }).catch(() => {
                                     this.isSavingPlain = false;
                                 });
                             }
                         }">
                        <div class="hidden sm:block mt-1 p-2 bg-zinc-100 dark:bg-zinc-800/80 rounded-xl border border-zinc-200 dark:border-zinc-700 text-zinc-500 dark:text-zinc-400 shadow-sm">
                            <flux:icon.bars-3-bottom-left class="w-5 h-5" />
                        </div>
                        <div class="flex-1 space-y-1.5 sm:space-y-3 min-w-0">
                            <div class="flex justify-between items-center gap-2">
                                <div class="flex items-center gap-1.5 sm:gap-2">
                                    <flux:icon.bars-3-bottom-left class="w-3.5 h-3.5 text-zinc-400 sm:hidden shrink-0" />
                                    <h3 class="text-sm sm:text-lg font-bold text-zinc-900 dark:text-zinc-100 tracking-tight">{{ $isAdminOrLeader ? 'Description' : 'Brief Tugas' }}</h3>
                                    @if(!$isAdminOrLeader)
                                        <span class="px-1.5 sm:px-2 py-0.5 text-[9px] sm:text-[10px] font-semibold uppercase tracking-wider rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400">Read-only</span>
                                    @endif
                                </div>
                                @if($isAdminOrLeader)
                                <div class="flex items-center gap-1" @click.stop>
                                    <button x-show="!editingPlain"
                                            type="button"
                                            :disabled="isRichHtml"
                                            @click.stop.prevent="if (!isRichHtml) openPlain()"
                                            :title="isRichHtml ? 'Quick text nonaktif karena deskripsi dibuat dengan Rich Editor' : 'Edit Teks Biasa'"
                                            :class="isRichHtml ? 'opacity-45 cursor-not-allowed text-zinc-400 dark:text-zinc-500' : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer'"
                                            class="inline-flex items-center gap-1 sm:gap-1.5 px-2 sm:px-2.5 py-1 text-[11px] sm:text-xs font-medium rounded-lg transition-colors">
                                        <flux:icon.pencil-square class="w-3.5 h-3.5" />
                                        <span>Edit</span>
                                    </button>
                                    <button type="button"
                                            @click.stop.prevent="openRich(editingPlain)"
                                            title="Buka Rich Text Editor (TinyMCE)"
                                            class="inline-flex items-center gap-1 sm:gap-1.5 px-2 sm:px-2.5 py-1 text-[11px] sm:text-xs font-medium rounded-lg text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300 bg-indigo-50/70 hover:bg-indigo-100/80 dark:bg-indigo-500/10 dark:hover:bg-indigo-500/20 border border-indigo-200/60 dark:border-indigo-500/20 transition-colors cursor-pointer">
                                        <flux:icon.sparkles class="w-3.5 h-3.5" />
                                        <span class="hidden sm:inline">Rich Editor</span>
                                        <span class="sm:hidden">Rich</span>
                                    </button>
                                </div>
                                @endif
                            </div>

                            {{-- Display Mode --}}
                            <div x-show="!editingPlain"
                                 class="{{ $isAdminOrLeader ? 'bg-zinc-50/50 dark:bg-zinc-900/50 p-2.5 sm:p-5 rounded-xl border border-zinc-200/80 dark:border-zinc-700/80 min-h-[56px] sm:min-h-[100px] shadow-sm' . ($isPlainDesc ? ' hover:bg-white dark:hover:bg-zinc-800/80 hover:border-indigo-300 dark:hover:border-indigo-500/50 hover:shadow-md cursor-pointer' : '') : 'bg-zinc-50/70 dark:bg-zinc-800/30 px-3 py-2 sm:px-4 sm:py-3.5 rounded-xl border border-zinc-200/60 dark:border-zinc-800' }} transition-all duration-300 group relative"
                                 @if($isAdminOrLeader) @click.stop="if (!isRichHtml) openPlain()" @endif>
                                <div class="{{ $isAdminOrLeader ? 'sm:min-h-[80px]' : '' }}">
                                    <div x-ref="descBody"
                                         @load.capture="checkDescHeight()"
                                         class="rich-text-content text-[13px] sm:text-base text-zinc-700 dark:text-zinc-200 leading-relaxed group-hover:text-zinc-900 dark:group-hover:text-white transition-colors max-w-none"
                                         :class="(!descExpanded && descOverflow) ? 'max-sm:max-h-24 max-sm:overflow-hidden' : ''">
                                        @if($selectedProject['description'])
                                            @if(strip_tags($selectedProject['description']) === $selectedProject['description'])
                                                {!! nl2br(e($selectedProject['description'])) !!}
                                            @else
                                                {!! \App\Support\HtmlSanitizer::clean($selectedProject['description']) !!}
                                            @endif
                                        @else
                                            <span class="text-zinc-400 italic">{{ $isAdminOrLeader ? 'Tambahkan deskripsi sederhana, atau klik Rich Editor untuk format lengkap...' : 'Belum ada deskripsi.' }}</span>
                                        @endif
                                    </div>
                                    <button type="button"
                                            x-show="descOverflow"
                                            x-cloak
                                            @click.stop="descExpanded = !descExpanded"
                                            class="sm:hidden mt-1.5 inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 cursor-pointer">
                                        <span x-text="descExpanded ? 'Ringkas tampilan' : 'Lihat selengkapnya'"></span>
                                    </button>
                                </div>
                            </div>

                            {{-- Inline Plain Text Editor Mode --}}
                            @if($isAdminOrLeader)
                            <div x-show="editingPlain" x-cloak class="space-y-2.5 bg-white dark:bg-zinc-900 p-3.5 rounded-xl border-2 border-indigo-400 dark:border-indigo-500 shadow-sm">
                                <textarea x-ref="plainDescInput"
                                          x-model="plainText"
                                          @input="$el.style.height = 'auto'; $el.style.height = Math.max(110, $el.scrollHeight) + 'px'"
                                          @keydown.meta.enter.prevent="savePlain()"
                                          @keydown.ctrl.enter.prevent="savePlain()"
                                          @keydown.escape="editingPlain = false"
                                          rows="4"
                                          placeholder="Tulis deskripsi sederhana... (Cmd/Ctrl + Enter untuk simpan)"
                                          class="w-full min-h-[110px] text-sm sm:text-base text-zinc-800 dark:text-zinc-100 bg-transparent border-0 focus:outline-none focus:ring-0 resize-none leading-relaxed"></textarea>
                                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                                    <button type="button"
                                            @click="openRich(true)"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium rounded-lg text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-500/10 transition-colors cursor-pointer"
                                            title="Lanjutkan edit di Rich Text Editor (TinyMCE)">
                                        <flux:icon.sparkles class="w-3.5 h-3.5" />
                                        <span>Buka di Rich Editor (TinyMCE)</span>
                                    </button>
                                    <div class="flex items-center gap-2 ml-auto">
                                        <flux:button type="button" variant="ghost" size="sm" @click="editingPlain = false" x-bind:disabled="isSavingPlain">Batal</flux:button>
                                        <flux:button type="button" variant="primary" size="sm" @click="savePlain()" x-bind:disabled="isSavingPlain">
                                            <span x-show="!isSavingPlain">Simpan</span>
                                            <span x-show="isSavingPlain" x-cloak>Menyimpan...</span>
                                        </flux:button>
                                    </div>
                                </div>
                            </div>
                            @endif
                        </div>
                    </div>

                    {{-- 4. Checklist (Single-path scroll + Sticky Progress Bar only) --}}
                    <div class="space-y-3 sm:space-y-4 pt-3 sm:pt-4 border-t border-zinc-100 dark:border-zinc-800" x-data="{ localHideCompleted: false }">
                        <div class="flex items-start gap-4" id="checklist-section">
                            <div class="hidden sm:block mt-0.5 p-2 bg-zinc-100 dark:bg-zinc-800/80 rounded-xl border border-zinc-200 dark:border-zinc-700 text-zinc-500 dark:text-zinc-400 shadow-sm shrink-0">
                                <flux:icon.check-circle class="w-5 h-5" />
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <flux:icon.check-circle class="w-4 h-4 text-zinc-400 sm:hidden shrink-0" />
                                        <h3 class="text-sm sm:text-lg font-bold text-zinc-900 dark:text-zinc-100 tracking-tight">Checklist</h3>
                                        @if($subtaskTotalCount > 0)
                                            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 tabular-nums">
                                                {{ $subtaskTotalCount }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="flex gap-1.5 sm:gap-2 shrink-0">
                                        @php
                                            $checklistTemplates = collect();
                                            if ($selectedProject && $isAdminOrLeader) {
                                                $checklistTemplates = \App\Models\ChecklistTemplate::where('workspace_id', $workspace['id'])
                                                    ->orderBy('name')
                                                    ->get(['id', 'name', 'item_count', 'created_by']);
                                            }
                                        @endphp
                                        @if($isAdminOrLeader)
                                        <flux:dropdown position="bottom end">
                                            <flux:button variant="subtle" size="sm" icon="rectangle-stack" class="bg-zinc-100 hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700 text-zinc-600 dark:text-zinc-300 border-none rounded-lg transition-all shadow-sm">
                                                Template
                                            </flux:button>
                                            <flux:menu class="max-h-72 overflow-y-auto w-72">
                                                <flux:menu.heading>Template Checklist</flux:menu.heading>
                                                @forelse($checklistTemplates as $tpl)
                                                    <div class="flex items-center gap-1 pr-1">
                                                        <flux:menu.item wire:click="applyChecklistTemplate({{ $tpl->id }})" icon="document-duplicate" class="flex-1 min-w-0">
                                                            <div class="flex items-center justify-between gap-2 w-full">
                                                                <span class="truncate">{{ $tpl->name }}</span>
                                                                <span class="text-[10px] text-zinc-400 shrink-0 tabular-nums">{{ $tpl->item_count }} item</span>
                                                            </div>
                                                        </flux:menu.item>
                                                        @if($isAdminOrLeader)
                                                            <button type="button"
                                                                    wire:click.stop="deleteChecklistTemplate({{ $tpl->id }})"
                                                                    wire:confirm="Hapus template '{{ $tpl->name }}'?"
                                                                    title="Hapus template"
                                                                    class="p-1.5 rounded-md text-zinc-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors shrink-0">
                                                                <flux:icon.trash class="w-3.5 h-3.5" />
                                                            </button>
                                                        @endif
                                                    </div>
                                                @empty
                                                    <div class="px-3 py-2 text-xs text-zinc-400 italic">Belum ada template tersimpan.</div>
                                                @endforelse

                                                @if($isAdminOrLeader && !empty($selectedProject['subtasks']))
                                                    <flux:menu.separator />
                                                    <flux:menu.item icon="bookmark-square" x-on:click="$flux.modal('save-checklist-template-modal').show()" class="text-indigo-600 dark:text-indigo-400 font-medium">
                                                        Simpan checklist ini sebagai template
                                                    </flux:menu.item>
                                                @endif
                                            </flux:menu>
                                        </flux:dropdown>
                                        @endif
                                        
                                        <flux:button type="button" @click="localHideCompleted = !localHideCompleted" variant="subtle" size="sm" class="bg-zinc-100 hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700 text-zinc-600 dark:text-zinc-300 border-none rounded-lg transition-all shadow-sm px-2.5 sm:w-32 justify-center text-xs">
                                            <span x-text="localHideCompleted ? 'Show completed' : 'Hide completed'" class="hidden sm:inline"></span>
                                            <span x-text="localHideCompleted ? 'Show' : 'Hide'" class="sm:hidden"></span>
                                        </flux:button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        @php
                            $progress = $this->getSubtaskProgress();
                        @endphp

                        {{-- Sticky Progress Bar Only (sticks at top-0 until end of checklist / entering next section) --}}
                        <div class="sticky top-0 z-20 -mx-3 sm:-mx-6 px-3 sm:px-6 py-2 bg-white/95 dark:bg-zinc-900/95 backdrop-blur-sm border-b border-zinc-200/70 dark:border-zinc-800 shadow-[0_2px_8px_-4px_rgba(0,0,0,0.06)]">
                            <div class="sm:pl-[52px] flex items-center gap-3 sm:gap-4 relative">
                                <div class="text-xs sm:text-[13px] font-bold {{ $progress == 100 ? 'text-emerald-500 dark:text-emerald-400' : 'text-zinc-500 dark:text-zinc-400' }} w-9 sm:w-10 text-right tabular-nums transition-colors duration-500">{{ $progress }}%</div>
                                <div class="flex-1 bg-zinc-100 dark:bg-zinc-800/80 rounded-full h-2 shadow-inner overflow-hidden border border-zinc-200/50 dark:border-zinc-700/50 relative">
                                    <div class="absolute inset-y-0 left-0 {{ $progress == 100 ? 'bg-gradient-to-r from-emerald-400 to-emerald-500 shadow-[0_0_10px_rgba(16,185,129,0.3)]' : 'bg-gradient-to-r from-indigo-500 to-indigo-400 shadow-[0_0_10px_rgba(99,102,241,0.3)]' }} rounded-full transition-all duration-700 ease-[cubic-bezier(0.34,1.56,0.64,1)]" style="width: {{ $progress }}%"></div>
                                </div>
                            </div>
                        </div>

                        <div class="pl-0 sm:pl-[52px]">
                            <div class="space-y-3"
                                 id="subtask-root-container"
                                 data-parent-id=""
                                 x-data="{
                                    init() {
                                        window.initSubtaskSortable?.(this.$el, $wire, {{ $canEditTask ? 'true' : 'false' }});
                                    }
                                 }"
                            >
                                @include('livewire.workspace.partials.subtask-item', ['subtasks' => $selectedProject['subtasks'] ?? [], 'level' => 1, 'isOwner' => $canEditTask, 'isAdminOrLeader' => $isAdminOrLeader, 'workspaceUsers' => $workspaceUsers])
                                
                                @if($canEditTask)
                                <div class="pt-2 pl-2" x-data="{ isAdding: false, title: '', isSaving: false }" @trigger-add-subtask.window="isAdding = true; $nextTick(() => { document.getElementById('checklist-section').scrollIntoView({behavior: 'smooth', block: 'center'}); $refs.rootSubtaskInput.focus(); })">
                                    <div x-show="!isAdding">
                                        <flux:button variant="subtle" size="sm" class="bg-zinc-100/50 hover:bg-zinc-100 dark:bg-zinc-800/30 dark:hover:bg-zinc-800 text-zinc-600 dark:text-zinc-300 border border-transparent hover:border-zinc-200 dark:hover:border-zinc-700 rounded-xl transition-all font-semibold shadow-sm px-4" @click="isAdding = true; $nextTick(() => $refs.rootSubtaskInput.focus())">Add a task</flux:button>
                                    </div>
                                    <div x-show="isAdding" class="flex gap-2 items-center" x-transition>
                                        <input x-ref="rootSubtaskInput" x-model="title" x-bind:disabled="isSaving" placeholder="Task title..." class="w-full max-w-sm h-9 text-sm rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 outline-none focus:ring-2 focus:ring-indigo-500/20 dark:text-white transition-all shadow-sm disabled:opacity-50" @keydown.enter="if(!title.trim() || isSaving) return; isSaving = true; $wire.addSubtask(null, title).then(() => { isAdding = false; title = ''; }).finally(() => { isSaving = false; })" />
                                        <flux:button size="sm" variant="primary" class="!h-9 !px-4 shadow-sm transition-transform active:scale-95 !rounded-xl" @click="if(!title.trim() || isSaving) return; isSaving = true; $wire.addSubtask(null, title).then(() => { isAdding = false; title = ''; }).finally(() => { isSaving = false; })" x-bind:disabled="!title.trim() || isSaving">
                                            <span x-text="isSaving ? 'Saving...' : 'Add'"></span>
                                        </flux:button>
                                        <flux:button size="sm" variant="ghost" class="!h-9 !px-4 !rounded-xl" @click="isAdding = false" x-bind:disabled="isSaving">Cancel</flux:button>
                                    </div>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- 5. Attachments & URLs --}}
                    <div class="space-y-5 sm:space-y-6 pt-3 sm:pt-4 border-t border-zinc-100 dark:border-zinc-800">
                    {{-- 5. Attachments --}}
                    <div class="flex items-start gap-4">
                        <div class="hidden sm:block mt-1 p-2 bg-zinc-100 dark:bg-zinc-800/80 rounded-xl border border-zinc-200 dark:border-zinc-700 text-zinc-500 dark:text-zinc-400 shadow-sm">
                            <flux:icon.paper-clip class="w-5 h-5" />
                        </div>
                        <div class="flex-1 min-w-0 space-y-3 sm:space-y-4">
                            <div class="flex items-center gap-2">
                                <flux:icon.paper-clip class="w-4 h-4 text-zinc-400 sm:hidden shrink-0" />
                                <h3 class="text-sm sm:text-lg font-bold text-zinc-900 dark:text-zinc-100 tracking-tight">Attachments</h3>
                            </div>
                            @if(empty($selectedProject['attachments']) && empty($selectedProject['urls']) && !$canEditTask)
                                <div class="text-center py-5 sm:py-8 px-4 rounded-2xl border border-dashed border-zinc-200 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-900/30">
                                    <flux:icon.paper-clip class="w-7 h-7 sm:w-8 sm:h-8 mx-auto text-zinc-300 dark:text-zinc-600 mb-1.5 sm:mb-2" />
                                    <p class="text-zinc-500 dark:text-zinc-400 text-xs sm:text-sm font-medium">Belum ada lampiran atau tautan pada tugas ini.</p>
                                </div>
                            @endif
                            @if(!empty($selectedProject['attachments']))
                            <div class="grid grid-cols-2 md:grid-cols-3 gap-2.5 sm:gap-4">
                                @foreach($selectedProject['attachments'] as $attachment)
                                    <div id="attachment-{{ $loop->index }}" class="group flex flex-col bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 hover:border-indigo-300 dark:hover:border-indigo-500/50 rounded-xl overflow-hidden shadow-sm hover:shadow-md transition-all duration-300">
                                        <div class="h-16 sm:h-24 bg-zinc-50 dark:bg-zinc-800 flex items-center justify-center relative overflow-hidden group/img">
                                            <div class="absolute inset-0 bg-gradient-to-b from-transparent to-black/20 opacity-0 group-hover/img:opacity-100 transition-opacity z-10 pointer-events-none"></div>
                                            <div class="absolute top-2 right-2 opacity-100 lg:opacity-0 group-hover/img:opacity-100 transition-opacity z-20">
                                                <flux:button variant="filled" size="xs" wire:click="setReference('lampiran', 'attachment-{{ $loop->index }}', {{ Js::from($attachment['file_name']) }})" class="bg-black/50 hover:bg-black/70 text-white !h-6 !px-2 text-[10px] !rounded-md backdrop-blur-sm border border-white/20">Quote</flux:button>
                                            </div>
                                            <a href="{{ asset('storage/' . $attachment['file_path']) }}" target="_blank" class="w-full h-full flex items-center justify-center">
                                                @if(str_contains($attachment['file_type'], 'image'))
                                                    <img src="{{ asset('storage/' . $attachment['file_path']) }}" alt="{{ $attachment['file_name'] }}" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500" />
                                                @elseif(str_contains($attachment['file_type'], 'pdf'))
                                                    <flux:icon.document-text class="w-7 h-7 sm:w-8 sm:h-8 text-zinc-400 group-hover:scale-110 group-hover:text-red-500 transition-all duration-300" />
                                                @else
                                                    <flux:icon.document class="w-7 h-7 sm:w-8 sm:h-8 text-zinc-400 group-hover:scale-110 group-hover:text-zinc-600 transition-all duration-300" />
                                                @endif
                                            </a>
                                        </div>
                                        <a href="{{ asset('storage/' . $attachment['file_path']) }}" target="_blank" class="p-2 sm:p-3 border-t border-zinc-100 dark:border-zinc-800 bg-white dark:bg-zinc-900/50 block">
                                            <p class="text-xs sm:text-sm font-semibold text-zinc-800 dark:text-zinc-200 truncate w-full group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition-colors">{{ $attachment['file_name'] }}</p>
                                            <p class="text-[10px] text-zinc-500 mt-0.5 uppercase tracking-wider font-medium">
                                                Added {{ \Carbon\Carbon::parse($attachment['created_at'])->shortAbsoluteDiffForHumans() }}
                                            </p>
                                        </a>
                                    </div>
                                @endforeach
                            </div>
                            @endif
                            @if($canEditTask)
                            <div class="pt-2 relative flex items-center gap-2">
                                <input type="file" wire:model="attachmentFile" id="attachmentFile-{{ $selectedProject['id'] }}" class="hidden" />
                                <label for="attachmentFile-{{ $selectedProject['id'] }}" class="inline-flex items-center justify-center gap-2 whitespace-nowrap text-sm bg-zinc-100 hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700 text-zinc-600 dark:text-zinc-300 border-none rounded-lg transition-all font-medium shadow-sm h-8 px-3 cursor-pointer">
                                    <flux:icon.paper-clip class="w-4 h-4" />
                                    Add an attachment
                                </label>
                                
                                <div x-data="{ addingLink: false }" class="relative">
                                    <flux:button size="sm" variant="subtle" @click="addingLink = !addingLink" class="bg-zinc-100 hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700 text-zinc-600 dark:text-zinc-300 border-none shadow-sm font-medium h-8 px-3 rounded-lg flex items-center gap-2">
                                        <flux:icon.link class="w-4 h-4" />
                                        Add a link
                                    </flux:button>
                                    
                                    <div x-show="addingLink" class="absolute left-0 z-50 mt-2 p-3 bg-white dark:bg-zinc-800 rounded-xl shadow-lg border border-zinc-200 dark:border-zinc-700 flex flex-col gap-2 w-72" @click.away="addingLink = false" x-cloak>
                                        <input type="url" wire:model="newUrlLink" placeholder="https://..." class="w-full h-8 text-sm rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 outline-none focus:ring-2 focus:ring-indigo-500/20 dark:text-white shadow-sm" />
                                        <input type="text" wire:model="newUrlTitle" placeholder="Judul (Opsional)" class="w-full h-8 text-sm rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 outline-none focus:ring-2 focus:ring-indigo-500/20 dark:text-white shadow-sm" @keydown.enter="$wire.addUrl().then(() => addingLink = false)" />
                                        <flux:button size="sm" variant="primary" @click="$wire.addUrl().then(() => addingLink = false)" class="mt-1 shadow-sm transition-transform active:scale-95">Simpan Tautan</flux:button>
                                    </div>
                                </div>
                                
                                <div wire:loading wire:target="attachmentFile" class="ml-2 text-xs text-zinc-500">
                                    Uploading...
                                </div>
                            </div>
                            @endif
                        </div>
                    </div>
                    
                    {{-- Watch attachmentFile property --}}
                    <div x-init="$watch('$wire.attachmentFile', value => { if(value) $wire.uploadAttachment() })"></div>

                    {{-- 6. URLs --}}
                    @if(!empty($selectedProject['urls']))
                    <div class="flex items-start gap-4">
                        <div class="hidden sm:block mt-1 p-2 bg-zinc-100 dark:bg-zinc-800/80 rounded-xl border border-zinc-200 dark:border-zinc-700 text-zinc-500 dark:text-zinc-400 shadow-sm">
                            <flux:icon.link class="w-5 h-5" />
                        </div>
                        <div class="flex-1 min-w-0 space-y-4">
                            <div class="flex items-center gap-2">
                                <flux:icon.link class="w-4 h-4 text-zinc-400 sm:hidden shrink-0" />
                                <h3 class="text-base sm:text-lg font-bold text-zinc-900 dark:text-zinc-100 tracking-tight">Tautan Eksternal</h3>
                            </div>
                            <div class="space-y-2">
                                @foreach($selectedProject['urls'] as $url)
                                    <div id="url-{{ $url['id'] }}" x-data="{ editingUrl: false, editTitle: {{ json_encode($url['title'] ?: $url['url']) }} }" class="group flex items-center justify-between p-3 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 hover:border-indigo-300 dark:hover:border-indigo-500/50 rounded-xl shadow-sm transition-all duration-300 gap-2">
                                        <div class="flex-1 flex items-center gap-3 min-w-0 overflow-hidden">
                                            <div class="p-2 bg-indigo-50 dark:bg-indigo-500/10 text-indigo-500 dark:text-indigo-400 rounded-lg shrink-0">
                                                <img src="https://www.google.com/s2/favicons?domain={{ parse_url($url['url'], PHP_URL_HOST) }}&sz=64" class="w-5 h-5 rounded-sm" alt="Favicon">
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <div x-show="!editingUrl">
                                                    <a href="{{ $url['url'] }}" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-zinc-800 dark:text-zinc-200 hover:text-indigo-600 dark:hover:text-indigo-400 truncate block">
                                                        {{ $url['title'] ?: $url['url'] }}
                                                    </a>
                                                    <span class="text-[11px] text-zinc-400 dark:text-zinc-500 truncate block">Ditambahkan pada {{ \Carbon\Carbon::parse($url['created_at'])->format('d M, H:i') }}</span>
                                                </div>
                                                <div x-show="editingUrl" style="display: none;" class="flex items-center gap-2">
                                                    <input type="text" x-model="editTitle" @keydown.enter="$wire.editUrlTitle({{ $url['id'] }}, editTitle).then(() => editingUrl = false)" @keydown.escape="editingUrl = false" class="flex-1 text-sm rounded-md border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-2 py-1 outline-none focus:ring-1 focus:ring-indigo-500 dark:text-white" autofocus>
                                                    <button @click="$wire.editUrlTitle({{ $url['id'] }}, editTitle).then(() => editingUrl = false)" class="text-indigo-500 hover:text-indigo-600" title="Simpan"><flux:icon.check class="w-4 h-4" /></button>
                                                    <button @click="editingUrl = false" class="text-zinc-400 hover:text-zinc-500" title="Batal"><flux:icon.x-mark class="w-4 h-4" /></button>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-1 opacity-100 lg:opacity-0 group-hover:opacity-100 shrink-0" x-show="!editingUrl">
                                            <flux:button variant="ghost" size="xs" wire:click="setReference('tautan', 'url-{{ $url['id'] }}', {{ Js::from($url['title'] ?: $url['url']) }})" class="text-zinc-500 hover:text-indigo-600 dark:hover:text-indigo-400 h-7 px-2 rounded-lg">Quote</flux:button>
                                            @if($isAdminOrLeader || ($canEditTask && (int) $url['user_id'] === (int) auth()->id()))
                                                <flux:button variant="ghost" size="xs" @click="editingUrl = true" class="text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300 h-7 px-2 rounded-lg">Edit</flux:button>
                                                <flux:button variant="ghost" size="xs" wire:click="deleteUrl({{ $url['id'] }})" class="text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20 h-7 px-2 rounded-lg">Hapus</flux:button>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    @endif
                    </div>

                    {{-- 6. Time Tracking (Append-Only + Live Alpine Stopwatch) --}}
                    <div wire:key="time-section-timer-{{ $selectedProject['id'] }}-{{ $myActiveTimer ? 'run-' . $myActiveTimer['id'] : 'idle' }}-{{ $completedTimeMinutes }}"
                         x-data="liveTaskTimer({{ $activeStartMs ?? 'null' }}, {{ $serverNowMs }}, {{ $completedTimeMinutes }})"
                         class="pt-3 sm:pt-4 border-t border-zinc-100 dark:border-zinc-800">
                    <div class="flex items-start gap-4">
                        <div class="hidden sm:block mt-1 p-2 bg-zinc-100 dark:bg-zinc-800/80 rounded-xl border border-zinc-200 dark:border-zinc-700 text-zinc-500 dark:text-zinc-400 shadow-sm">
                            <flux:icon.clock class="w-5 h-5" />
                        </div>
                        <div class="flex-1 min-w-0 space-y-2.5 sm:space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <flux:icon.clock class="w-4 h-4 text-zinc-400 sm:hidden shrink-0" />
                                    <h3 class="text-sm sm:text-lg font-bold text-zinc-900 dark:text-zinc-100 tracking-tight">Time Tracking</h3>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] sm:text-xs font-semibold bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-700/50 tabular-nums"
                                          x-text="'Total: ' + totalSummary()">
                                        Total: {{ $loggedHours }}j {{ $loggedRemainder }}m
                                    </span>
                                </div>

                                @if($canLogTimeHere)
                                    <div class="flex items-center gap-2">
                                        @if($myActiveTimer)
                                            <flux:button size="xs" variant="danger" icon="stop" wire:click="stopTimer" wire:loading.attr="disabled" wire:target="startTimer,stopTimer">
                                                Stop (<span class="font-mono tabular-nums" x-text="shortClock()">00:00</span>)
                                            </flux:button>
                                        @else
                                            <flux:button size="xs" variant="primary" icon="play" wire:click="startTimer" wire:loading.attr="disabled" wire:target="startTimer,stopTimer">
                                                Mulai Timer
                                            </flux:button>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            @if($myActiveTimer)
                            <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-rose-50/90 dark:bg-rose-950/40 border border-rose-200/80 dark:border-rose-800/60">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-2.5 h-2.5 rounded-full bg-rose-500 animate-pulse shrink-0"></span>
                                    <div class="min-w-0">
                                        <div class="text-[11px] sm:text-xs font-bold text-rose-700 dark:text-rose-300 truncate">
                                            Timer Aktif · {{ $myActiveTimer['description'] ?: 'Umum' }}
                                        </div>
                                        <div class="text-[10px] text-rose-600/80 dark:text-rose-400/80">
                                            Mulai pukul {{ \Carbon\Carbon::parse($myActiveTimer['start_time'])->format('H:i') }}
                                        </div>
                                    </div>
                                </div>
                                <div class="font-mono text-base sm:text-lg font-extrabold text-rose-600 dark:text-rose-300 tabular-nums shrink-0" x-text="fullClock()">00:00:00</div>
                            </div>
                            @endif

                            @if($canLogTimeHere)
                            @php
                                $currentStageTitle = collect($this->columns)->firstWhere('id', $selectedProject['workspace_column_id'] ?? null)['title'] ?? 'Umum';
                            @endphp
                            <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-1.5 sm:gap-2 p-2 sm:p-2.5 rounded-xl bg-zinc-50 dark:bg-zinc-800/40 border border-zinc-200/80 dark:border-zinc-700/70">
                                <input type="date" wire:model="manualTimeDate" title="Tanggal kerja" class="col-span-2 sm:col-span-1 h-8 text-xs rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-2 text-zinc-800 dark:text-zinc-200" />
                                <div class="col-span-2 sm:col-span-1 flex items-center gap-1.5">
                                    <span class="text-[11px] text-zinc-500 dark:text-zinc-400">Dari</span>
                                    <input type="time" wire:model="manualTimeStart" title="Jam mulai" class="flex-1 sm:flex-none h-8 text-xs rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-2 text-zinc-800 dark:text-zinc-200" />
                                    <span class="text-[11px] text-zinc-500 dark:text-zinc-400">s/d</span>
                                    <input type="time" wire:model="manualTimeEnd" title="Jam selesai" class="flex-1 sm:flex-none h-8 text-xs rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-2 text-zinc-800 dark:text-zinc-200" @keydown.enter="$wire.addManualTimeLog()" />
                                </div>
                                <flux:button size="xs" variant="subtle" icon="plus" wire:click="addManualTimeLog" class="justify-center">Catat Waktu</flux:button>
                                <span class="col-span-1 sm:ml-auto text-[10px] sm:text-[11px] text-zinc-500 dark:text-zinc-400 text-right truncate">
                                    Tahapan: <strong class="text-indigo-600 dark:text-indigo-400">{{ $currentStageTitle }}</strong>
                                </span>
                            </div>
                            @endif

                            @if($timeLogsList->isNotEmpty())
                            <div class="space-y-1.5 max-h-60 sm:max-h-64 overflow-y-auto custom-scrollbar">
                                @foreach($timeLogsList as $tLog)
                                    <div class="flex items-center justify-between gap-2 px-2.5 sm:px-3 py-1.5 sm:py-2 rounded-lg border border-zinc-200/80 dark:border-zinc-800 bg-white dark:bg-zinc-900/60 text-xs">
                                        <div class="flex items-center gap-1.5 sm:gap-2 min-w-0 flex-wrap">
                                            <span class="font-semibold text-zinc-800 dark:text-zinc-200 shrink-0">{{ $tLog['user']['name'] ?? 'User' }}</span>
                                            @if(!empty($tLog['description']))
                                                <span class="px-1.5 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 font-medium text-[10px] shrink-0">{{ $tLog['description'] }}</span>
                                            @endif
                                            @if(empty($tLog['end_time']))
                                                @php
                                                    $rowStartMs = !empty($tLog['start_time']) ? \Carbon\Carbon::parse($tLog['start_time'])->getTimestampMs() : $serverNowMs;
                                                @endphp
                                                <span wire:key="log-running-{{ $tLog['id'] }}"
                                                      x-data="liveTaskTimer({{ $rowStartMs }}, {{ $serverNowMs }}, 0)"
                                                      class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-rose-100 dark:bg-rose-900/40 text-rose-700 dark:text-rose-300 font-bold text-[10px] tabular-nums">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                                    <span>Berjalan</span>
                                                    <span class="font-mono" x-text="shortClock()">00:00</span>
                                                    <span class="opacity-75">({{ \Carbon\Carbon::parse($tLog['start_time'])->format('H:i') }})</span>
                                                </span>
                                            @else
                                                @if(!empty($tLog['start_time']))
                                                    <span class="text-[11px] text-zinc-500 dark:text-zinc-400 tabular-nums shrink-0">
                                                        {{ \Carbon\Carbon::parse($tLog['start_time'])->format('d M, H:i') }}–{{ \Carbon\Carbon::parse($tLog['end_time'])->format('H:i') }}
                                                    </span>
                                                @endif
                                                <span class="px-1.5 py-0.5 rounded bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 font-bold tabular-nums shrink-0">{{ (int) ($tLog['duration_minutes'] ?? 0) }} menit</span>
                                            @endif
                                        </div>
                                        <div class="flex items-center gap-2 shrink-0">
                                            <span class="text-[10px] text-zinc-400">{{ \Carbon\Carbon::parse($tLog['created_at'])->diffForHumans() }}</span>
                                            @if($isAdminOrLeader)
                                                <button type="button" wire:click="deleteTimeLog({{ $tLog['id'] }})" wire:confirm="Hapus catatan time log ini?" class="text-zinc-400 hover:text-red-500 transition-colors" title="Hapus Time Log">
                                                    <flux:icon.trash class="w-3.5 h-3.5" />
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            @else
                            <div class="text-center py-5 sm:py-8 px-4 rounded-2xl border border-dashed border-zinc-200 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-900/30">
                                <flux:icon.clock class="w-7 h-7 sm:w-8 sm:h-8 mx-auto text-zinc-300 dark:text-zinc-600 mb-1.5 sm:mb-2" />
                                <p class="text-zinc-500 dark:text-zinc-400 text-xs sm:text-sm font-medium">Belum ada catatan waktu. Gunakan tombol Timer di atas atau catat jam kerja manual di sini.</p>
                            </div>
                            @endif
                        </div>
                    </div>
                    </div>

                    {{-- 7. Activity & Comments --}}
                    <div class="pt-3 sm:pt-4 border-t border-zinc-100 dark:border-zinc-800">
                    @include('livewire.workspace.partials.project-activity')
                    </div>
                    </div>
                    </div>
                </div>
            </div>
            @endif
        </div>
        <div x-data="{ openModal() { $dispatch('task-loaded'); } }">
        </div>
        </div>
    </flux:modal>

    @if($this->isWorkspaceAdminOrLeader())
    <x-rich-editor-modal 
        title="EDITOR DESKRIPSI"
        subtitle="Mode Lengkap"
        wireModel="tempDescription"
        onSave="await $wire.saveRichDescription(); $dispatch('task-updated'); showEditor = false;"
        onCancel="showEditor = false"
        showVariable="showEditor"
    />

    {{-- Add Task Dependency Modal (Anti-clipping di mode normal & fullscreen) --}}
    <flux:modal name="add-dependency-modal" class="w-full max-w-md">
        <div class="space-y-4">
            <div class="border-b border-zinc-200 dark:border-zinc-700 pb-3 flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-base sm:text-lg font-bold text-zinc-900 dark:text-white">Tambah Relasi Tugas</h3>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Hubungkan ketergantungan atau tugas terkait di workspace ini.</p>
                </div>
            </div>

            <div class="space-y-3">
                <div>
                    <label class="text-xs font-semibold text-zinc-600 dark:text-zinc-300 mb-1 block">Jenis Relasi</label>
                    <select wire:model="newLinkRelation" class="w-full h-9 text-xs sm:text-sm font-semibold rounded-lg border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 px-3 text-zinc-800 dark:text-zinc-100 outline-none focus:border-indigo-400">
                        <option value="blocked_by">Diblokir oleh (menunggu task ini)</option>
                        <option value="blocks">Memblokir (menahan task ini)</option>
                        <option value="relates_to">Terkait dengan</option>
                    </select>
                </div>

                <div>
                    <label class="text-xs font-semibold text-zinc-600 dark:text-zinc-300 mb-1 block">Pilih Tugas</label>
                    <div class="relative">
                        <flux:icon.magnifying-glass class="w-4 h-4 text-zinc-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input id="dep-link-search-input"
                               type="text"
                               wire:model.live.debounce.250ms="linkSearchQuery"
                               placeholder="Cari judul tugas, platform, atau #ID..."
                               class="w-full h-9 pl-9 pr-3 text-xs sm:text-sm rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-950 text-zinc-800 dark:text-zinc-100 outline-none focus:border-indigo-400" />
                    </div>
                </div>

                <div class="max-h-64 overflow-y-auto custom-scrollbar divide-y divide-zinc-100 dark:divide-zinc-800 border border-zinc-200/80 dark:border-zinc-700/80 rounded-xl bg-white dark:bg-zinc-900">
                    @forelse($this->linkSearchResults as $optTask)
                        <button type="button"
                                wire:click="addTaskLink({{ $optTask['id'] }})"
                                @click="$flux.modal('add-dependency-modal').close()"
                                class="w-full text-left px-3 py-2.5 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition-colors flex items-center justify-between gap-2.5 cursor-pointer">
                            <div class="min-w-0 flex-1">
                                <div class="text-xs sm:text-sm font-semibold text-zinc-800 dark:text-zinc-200 truncate {{ $optTask['is_done'] ? 'line-through opacity-60' : '' }}">
                                    <span class="text-[11px] font-mono text-zinc-400 mr-1">#{{ $optTask['id'] }}</span>{{ $optTask['title'] }}
                                </div>
                                @if(!empty($optTask['platform']) && $optTask['platform'] !== 'General')
                                    <div class="text-[11px] text-zinc-400 truncate mt-0.5">{{ $optTask['platform'] }}</div>
                                @endif
                            </div>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold shrink-0 {{ $optTask['is_done'] ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' }}">
                                {{ $optTask['column_title'] }}
                            </span>
                        </button>
                    @empty
                        <div class="p-6 text-center text-xs text-zinc-400">
                            {{ trim($linkSearchQuery) !== '' ? 'Tidak ada tugas yang cocok.' : 'Belum ada tugas lain tersedia.' }}
                        </div>
                    @endforelse
                </div>
            </div>

            <div class="flex justify-end pt-1">
                <flux:button @click="$flux.modal('add-dependency-modal').close()" variant="ghost" size="sm">Tutup</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Create Label Modal --}}
    <flux:modal name="create-label-modal" class="w-full max-w-sm" x-data="{ newLabelName: '', newLabelColor: '#6366f1' }">
        <div class="space-y-4">
            <div class="border-b border-zinc-200 dark:border-zinc-700 pb-3">
                <h3 class="text-lg font-bold text-zinc-900 dark:text-white">Buat Label Baru</h3>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1 block">Nama Label</label>
                    <flux:input x-model="newLabelName" placeholder="Contoh: Bug, Feature..." class="w-full" />
                </div>
                <div>
                    <label class="text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1 block">Warna</label>
                    <input type="color" x-model="newLabelColor" class="w-full h-10 rounded-lg cursor-pointer border border-zinc-200 dark:border-zinc-700" />
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <flux:button @click="$flux.modal('create-label-modal').close()" variant="ghost">Batal</flux:button>
                <flux:button variant="primary" @click="$wire.createLabel(newLabelName, newLabelColor).then(() => { $flux.modal('create-label-modal').close(); newLabelName = ''; })" x-bind:disabled="!newLabelName">
                    Simpan Label
                </flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Save Checklist Template Modal --}}
    <flux:modal name="save-checklist-template-modal" class="w-full max-w-sm" x-data="{ templateName: '', isSaving: false }">
        <div class="space-y-4">
            <div class="border-b border-zinc-200 dark:border-zinc-700 pb-3">
                <h3 class="text-lg font-bold text-zinc-900 dark:text-white">Simpan sebagai Template</h3>
                <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Simpan struktur checklist saat ini agar bisa dipakai ulang di task lain.</p>
            </div>
            <div>
                <label class="text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-1 block">Nama Template</label>
                <flux:input x-model="templateName" @keydown.enter="if(!templateName.trim() || isSaving) return; isSaving = true; $wire.saveChecklistAsTemplate(templateName).then(ok => { if(ok) { $flux.modal('save-checklist-template-modal').close(); templateName = ''; } }).finally(() => { isSaving = false; })" placeholder="Contoh: SOP Video Unboxing..." class="w-full" />
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <flux:button @click="$flux.modal('save-checklist-template-modal').close()" variant="ghost" x-bind:disabled="isSaving">Batal</flux:button>
                <flux:button variant="primary" @click="if(!templateName.trim() || isSaving) return; isSaving = true; $wire.saveChecklistAsTemplate(templateName).then(ok => { if(ok) { $flux.modal('save-checklist-template-modal').close(); templateName = ''; } }).finally(() => { isSaving = false; })" x-bind:disabled="!templateName.trim() || isSaving">
                    <span x-text="isSaving ? 'Menyimpan...' : 'Simpan Template'"></span>
                </flux:button>
            </div>
        </div>
    </flux:modal>
    @endif

    @include('livewire.workspace.partials.project-log-modal')

    <style>
    /* SortableJS UX Enhancements */
    .subtask-ghost {
        opacity: 0.5;
        background-color: #f8fafc !important; /* zinc-50 */
        border: 2px dashed #818cf8 !important; /* indigo-400 */
        border-radius: 0.5rem;
    }
    .dark .subtask-ghost {
        background-color: rgba(24, 24, 27, 0.5) !important; /* zinc-900 */
        border-color: #6366f1 !important; /* indigo-500 */
    }
    .subtask-drag {
        opacity: 1 !important;
        background-color: #ffffff !important;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04) !important;
        transform: rotate(2deg) scale(1.02);
        border-radius: 0.5rem;
        cursor: grabbing !important;
        z-index: 9999 !important;
    }
    .dark .subtask-drag {
        background-color: #27272a !important; /* zinc-800 */
    }
    .subtask-chosen {
        background-color: #f1f5f9; /* slate-100 */
        cursor: grabbing !important;
    }
    .dark .subtask-chosen {
        background-color: rgba(63, 63, 70, 0.4); /* zinc-700 */
    }
    </style>
</div>
