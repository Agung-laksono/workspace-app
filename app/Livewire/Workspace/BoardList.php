<?php

namespace App\Livewire\Workspace;

use App\Models\Workspace;
use App\Support\HtmlSanitizer;
use App\Support\ImageUploadHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
#[Layout('layouts::app')]
class BoardList extends Component
{
    public bool $showCreateModal = false;
    public bool $showGuideModal = false;

    public function placeholder()
    {
        return view('components.page-skeleton', ['variant' => 'grid']);
    }
    public $newWorkspaceName = '';
    public $newWorkspaceDescription = '';
    public string $newWorkspaceTemplate = 'standard';
    public $cover_image = null;

    public bool $showEditModal = false;
    public $editingWorkspaceId = null;
    public $editName = '';
    public $editDescription = '';
    public $editCoverImage = null;
    public $existingCoverImage = null;

    public function createWorkspace(): void
    {
        $user = Auth::user();
        abort_unless($user && ($user->hasRole(['Manager', 'Super Admin']) || $user->can('workspace.create')), 403);

        $this->validate([
            'newWorkspaceName' => 'required|string|max:255',
            'newWorkspaceDescription' => 'nullable|string',
            'newWorkspaceTemplate' => 'required|in:standard,content,sprint,empty',
        ]);

        $coverImagePath = $this->saveCoverImage($this->cover_image);

        DB::transaction(function () use ($user, $coverImagePath) {
            $workspace = Workspace::create([
                'name' => $this->newWorkspaceName,
                'description' => HtmlSanitizer::clean($this->newWorkspaceDescription),
                'owner_id' => $user->id,
                'cover_image' => $coverImagePath,
                'is_active' => true,
            ]);

            $workspace->users()->attach($user->id, ['role' => 'admin']);
            $workspace->applyColumnTemplate($this->newWorkspaceTemplate);
        });

        $this->reset(['newWorkspaceName', 'newWorkspaceDescription', 'cover_image']);
        $this->newWorkspaceTemplate = 'standard';
        $this->dispatch('reset-cropper');
        $this->showCreateModal = false;
    }

    public function openEdit($workspaceId): void
    {
        $workspace = Workspace::findOrFail($workspaceId);
        abort_unless($this->canManage($workspace), 403);

        $this->editingWorkspaceId = $workspaceId;
        $this->editName = $workspace->name;
        $this->editDescription = $workspace->description ?? '';
        $this->editCoverImage = null;
        $this->existingCoverImage = $workspace->cover_image
            ? Storage::url($workspace->cover_image)
            : null;

        $this->showEditModal = true;
    }

    public function updateWorkspace(): void
    {
        $this->validate([
            'editName' => 'required|string|max:255',
            'editDescription' => 'nullable|string',
        ]);

        $workspace = Workspace::findOrFail($this->editingWorkspaceId);
        abort_unless($this->canManage($workspace), 403);

        $data = [
            'name' => $this->editName,
            'description' => HtmlSanitizer::clean($this->editDescription),
        ];

        if ($this->editCoverImage === '__remove__') {
            if ($workspace->cover_image) {
                Storage::disk('public')->delete($workspace->cover_image);
            }
            $data['cover_image'] = null;
        } elseif ($this->editCoverImage) {
            $newCoverPath = $this->saveCoverImage($this->editCoverImage);
            if ($newCoverPath !== null) {
                if ($workspace->cover_image) {
                    Storage::disk('public')->delete($workspace->cover_image);
                }
                $data['cover_image'] = $newCoverPath;
            }
        }

        $workspace->update($data);

        $this->reset(['editingWorkspaceId', 'editName', 'editDescription', 'editCoverImage', 'existingCoverImage']);
        $this->dispatch('reset-cropper');
        $this->showEditModal = false;
    }

    public function toggleActive($workspaceId): void
    {
        $workspace = Workspace::findOrFail($workspaceId);
        abort_unless($this->canManage($workspace), 403);

        $workspace->update(['is_active' => ! $workspace->is_active]);
    }

    public function deleteWorkspace($workspaceId): void
    {
        $workspace = Workspace::findOrFail($workspaceId);
        abort_unless($workspace->owner_id === Auth::id() || Auth::user()?->hasRole('Super Admin'), 403);

        if ($workspace->cover_image) {
            Storage::disk('public')->delete($workspace->cover_image);
        }

        $workspace->delete();
    }

    private function saveCoverImage($base64): ?string
    {
        if (! $base64 || ! is_string($base64)) {
            return null;
        }

        return ImageUploadHelper::storeBase64Image($base64, 'workspaces', 'workspace');
    }

    private function canManage(Workspace $workspace): bool
    {
        if ($workspace->owner_id === Auth::id() || Auth::user()?->hasRole('Super Admin')) {
            return true;
        }

        $pivot = $workspace->users()->where('user_id', Auth::id())->first()?->pivot;

        return $pivot && $pivot->role === 'admin';
    }

    public function render()
    {
        $user = Auth::user();
        $userId = $user->id;

        $workspaces = Workspace::withCount(['tasks', 'users', 'objectives', 'kpis'])
            ->with('users')
            ->when(! $user->hasRole(['Manager', 'Super Admin']), function ($q) use ($userId) {
                $q->where(function ($query) use ($userId) {
                    $query->where('owner_id', $userId)
                        ->orWhereHas('users', fn ($sub) => $sub->where('user_id', $userId));
                });
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('livewire.workspace.board-list', [
            'workspaces' => $workspaces,
        ]);
    }
}
