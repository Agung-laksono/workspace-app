<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceColumn;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TaskShareDeepLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_opening_workspace_with_task_query_auto_opens_modal_and_renders_share_menu(): void
    {
        Livewire::withoutLazyLoading();

        $leader = User::factory()->create();
        $leader->assignRole('Member');

        $workspace = Workspace::create([
            'name' => 'Marketing Board',
            'owner_id' => $leader->id,
            'is_active' => true,
        ]);
        $workspace->users()->attach($leader->id, ['role' => 'leader']);

        $column = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'To Do',
            'position' => 0,
            'type' => 'normal',
        ]);

        $task = Task::create([
            'workspace_id' => $workspace->id,
            'workspace_column_id' => $column->id,
            'title' => 'Siapkan Kampanye Q1',
            'position' => 0,
        ]);

        $expectedShareUrl = route('workspaces.show', ['workspace' => $workspace->id, 'task' => $task->id]);

        $this->actingAs($leader)
            ->withoutVite()
            ->get($expectedShareUrl)
            ->assertOk()
            ->assertSee('Siapkan Kampanye Q1')
            ->assertSee('Bagikan Tugas #' . $task->id)
            ->assertSee('Salin Tautan Tugas')
            ->assertSee('Salin ID Tugas (#' . $task->id . ')')
            ->assertSee(e(\Illuminate\Support\Js::from($expectedShareUrl)), false);
    }

    public function test_task_detail_modal_syncs_url_query_parameter_on_open_and_close(): void
    {
        $leader = User::factory()->create();
        $leader->assignRole('Member');

        $workspace = Workspace::create([
            'name' => 'Product Board',
            'owner_id' => $leader->id,
            'is_active' => true,
        ]);
        $workspace->users()->attach($leader->id, ['role' => 'leader']);

        $column = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'In Progress',
            'position' => 0,
            'type' => 'normal',
        ]);

        $task = Task::create([
            'workspace_id' => $workspace->id,
            'workspace_column_id' => $column->id,
            'title' => 'Integrasi Deep Link',
            'position' => 0,
        ]);

        $this->actingAs($leader);

        Livewire::withQueryParams(['task' => $task->id]);
        Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->load('users')])
            ->assertSet('urlTaskId', $task->id)
            ->assertSet('showProjectModal', true)
            ->assertSet('selectedProject.id', $task->id)
            ->set('showProjectModal', false)
            ->assertSet('urlTaskId', null);

        Livewire::withQueryParams([]);
        Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->load('users')])
            ->assertSet('urlTaskId', null)
            ->assertSet('showProjectModal', false)
            ->call('openModal', $task->id)
            ->assertSet('urlTaskId', $task->id)
            ->assertSet('showProjectModal', true);
    }

    public function test_deep_link_blocks_unauthorized_member_and_cross_workspace_task(): void
    {
        $leader = User::factory()->create();
        $leader->assignRole('Member');

        $member = User::factory()->create();
        $member->assignRole('Member');

        $workspace = Workspace::create([
            'name' => 'Workspace A',
            'owner_id' => $leader->id,
            'is_active' => true,
        ]);
        $workspace->users()->attach($leader->id, ['role' => 'leader']);
        $workspace->users()->attach($member->id, ['role' => 'member']);

        $column = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'To Do',
            'position' => 0,
            'type' => 'normal',
        ]);

        $unassignedTask = Task::create([
            'workspace_id' => $workspace->id,
            'workspace_column_id' => $column->id,
            'title' => 'Rahasia Leader',
            'position' => 0,
        ]);

        $otherWorkspace = Workspace::create([
            'name' => 'Workspace B',
            'owner_id' => $leader->id,
            'is_active' => true,
        ]);
        $otherWorkspace->users()->attach($leader->id, ['role' => 'leader']);

        $otherColumn = WorkspaceColumn::create([
            'workspace_id' => $otherWorkspace->id,
            'title' => 'To Do',
            'position' => 0,
            'type' => 'normal',
        ]);

        $otherTask = Task::create([
            'workspace_id' => $otherWorkspace->id,
            'workspace_column_id' => $otherColumn->id,
            'title' => 'Tugas Workspace Lain',
            'position' => 0,
        ]);

        $assignedTask = Task::create([
            'workspace_id' => $workspace->id,
            'workspace_column_id' => $column->id,
            'title' => 'Tugas Member',
            'position' => 1,
        ]);
        $assignedTask->assignees()->attach($member->id);

        $this->actingAs($member);
        Livewire::withQueryParams(['task' => $assignedTask->id]);
        Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->load('users')])
            ->assertSet('showProjectModal', true)
            ->assertSet('selectedProject.id', $assignedTask->id)
            ->assertSet('urlTaskId', $assignedTask->id);

        Livewire::withQueryParams(['task' => $unassignedTask->id]);
        Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->load('users')])
            ->assertSet('showProjectModal', false)
            ->assertSet('selectedProject', null)
            ->assertSet('urlTaskId', null);

        $this->actingAs($leader);
        Livewire::withQueryParams(['task' => $otherTask->id]);
        Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->load('users')])
            ->assertSet('showProjectModal', false)
            ->assertSet('selectedProject', null)
            ->assertSet('urlTaskId', null);

        Livewire::withQueryParams([]);
    }
}
