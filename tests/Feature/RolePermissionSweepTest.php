<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Models\ChecklistTemplate;
use App\Models\Task;
use App\Models\TaskLink;
use App\Models\TaskSubtask;
use App\Models\TaskTimeLog;
use App\Models\TaskUrl;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceColumn;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionSweepTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_dashboard_hides_portfolio_and_workload_from_regular_member(): void
    {
        $leader = User::factory()->create();
        $leader->assignRole('Manager');
        $member = User::factory()->create();
        $member->assignRole('Member');
        $observer = User::factory()->create();
        $observer->assignRole('Member');

        $ws = Workspace::create(['name' => 'Alpha WS', 'owner_id' => $leader->id, 'is_active' => true]);
        $ws->users()->attach($leader->id, ['role' => 'admin']);
        $ws->users()->attach($member->id, ['role' => 'member']);
        $ws->users()->attach($observer->id, ['role' => 'pengawas']);

        $colTodo = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'To Do', 'type' => 'normal', 'position' => 0]);
        $colHidden = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Hidden', 'type' => 'normal', 'is_hidden' => true, 'position' => 1]);

        $t1 = Task::create(['workspace_id' => $ws->id, 'workspace_column_id' => $colTodo->id, 'title' => 'Member Task', 'position' => 0]);
        $t1->assignees()->attach($member->id);
        Task::create(['workspace_id' => $ws->id, 'workspace_column_id' => $colHidden->id, 'title' => 'Secret Task', 'position' => 0]);

        $this->actingAs($member);
        Livewire::test(Dashboard::class)
            ->assertViewHas('hasManagedWorkspaces', false)
            ->assertViewHas('canSeePortfolio', false)
            ->assertDontSee('Kesehatan Portfolio')
            ->assertDontSee('Radar Beban Kerja Tim');

        // Observer sees portfolio (excluding hidden column tasks), not Team Workload
        $this->actingAs($observer);
        $obsDash = Livewire::test(Dashboard::class)
            ->assertViewHas('hasManagedWorkspaces', false)
            ->assertViewHas('canSeePortfolio', true)
            ->assertSee('Kesehatan Portfolio')
            ->assertDontSee('Radar Beban Kerja Tim');
        $portfolio = $obsDash->viewData('portfolio');
        $this->assertSame(1, $portfolio[0]['total_tasks']);

        // Leader sees both portfolio (including hidden) and Team Workload
        $this->actingAs($leader);
        $leaderDash = Livewire::test(Dashboard::class)
            ->assertViewHas('hasManagedWorkspaces', true)
            ->assertViewHas('canSeePortfolio', true)
            ->assertSee('Kesehatan Portfolio')
            ->assertSee('Radar Beban Kerja Tim');
        $this->assertSame(2, $leaderDash->viewData('portfolio')[0]['total_tasks']);
    }

    public function test_board_kanban_blocks_member_analytics_export_arsip_and_hides_leader_ui(): void
    {
        Livewire::withoutLazyLoading();

        $owner = User::factory()->create();
        $owner->assignRole('Manager');
        $admin = User::factory()->create(['email' => 'admin-secret@example.com']);
        $admin->assignRole('Member');
        $leader = User::factory()->create();
        $leader->assignRole('Member');
        $member = User::factory()->create();
        $member->assignRole('Member');

        $ws = Workspace::create(['name' => 'Ops Board', 'owner_id' => $owner->id, 'is_active' => true]);
        $ws->users()->attach($owner->id, ['role' => 'admin']);
        $ws->users()->attach($admin->id, ['role' => 'admin']);
        $ws->users()->attach($leader->id, ['role' => 'leader']);
        $ws->users()->attach($member->id, ['role' => 'member']);

        $todoCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'To Do', 'type' => 'normal', 'position' => 0]);
        $backlogCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Backlog', 'type' => 'backlog', 'position' => 1]);
        $arsipCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Arsip', 'type' => 'arsip', 'position' => 2]);

        $task = Task::create(['workspace_id' => $ws->id, 'workspace_column_id' => $todoCol->id, 'title' => 'Work Item', 'position' => 0]);
        $task->assignees()->attach($member->id);

        // Member cannot see Analitik, Trash, Tugas Saya filter, or admin email, cannot export CSV, cannot open analytics, and cannot move to arsip/backlog
        $this->actingAs($member);
        $board = Volt::test('workspace.board-kanban', ['workspace' => $ws])
            ->assertDontSee('Analitik Workspace')
            ->assertDontSee('Filter Tugas Saya')
            ->assertDontSee('admin-secret@example.com')
            ->call('openAnalyticsModal')
            ->assertSet('showAnalyticsModal', false)
            ->call('move', $task->id, $arsipCol->id)
            ->call('move', $task->id, $backlogCol->id);

        $this->assertSame($todoCol->id, $task->fresh()->workspace_column_id);
        $this->assertSame(0, $board->get('workspaceAnalytics')['total_count']);

        $board->call('exportTasksCsv')->assertForbidden();

        // Non-owner leader cannot change or remove workspace admin
        $this->actingAs($leader);
        Livewire::withoutLazyLoading();
        Volt::test('workspace.board-kanban', ['workspace' => $ws])
            ->call('updateRole', $admin->id, 'member')
            ->call('removeMember', $admin->id);

        $this->assertSame('admin', $ws->users()->where('user_id', $admin->id)->first()->pivot->role);
    }

    public function test_task_detail_modal_blocks_member_from_leader_actions_and_locked_columns(): void
    {
        $leader = User::factory()->create();
        $leader->assignRole('Manager');
        $member = User::factory()->create();
        $member->assignRole('Member');

        $ws = Workspace::create(['name' => 'Task Perms', 'owner_id' => $leader->id, 'is_active' => true]);
        $ws->users()->attach($leader->id, ['role' => 'admin']);
        $ws->users()->attach($member->id, ['role' => 'member']);

        $todoCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'To Do', 'type' => 'normal', 'position' => 0]);
        $backlogCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Backlog', 'type' => 'backlog', 'position' => 1]);
        $hiddenCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Hidden', 'type' => 'normal', 'is_hidden' => true, 'position' => 2]);

        $task = Task::create(['workspace_id' => $ws->id, 'workspace_column_id' => $todoCol->id, 'title' => 'Original Title', 'position' => 0]);
        $task->assignees()->attach($member->id);

        $hiddenTask = Task::create(['workspace_id' => $ws->id, 'workspace_column_id' => $hiddenCol->id, 'title' => 'Secret Blocker', 'position' => 0]);
        TaskLink::create(['from_project_id' => $hiddenTask->id, 'to_project_id' => $task->id, 'relation_type' => 'blocks']);

        $subtask = TaskSubtask::create(['task_id' => $task->id, 'title' => 'Step 1', 'position' => 0]);
        $leaderUrl = TaskUrl::create(['task_id' => $task->id, 'user_id' => $leader->id, 'title' => 'Leader Ref', 'url' => 'https://example.com/leader']);
        $template = ChecklistTemplate::create([
            'workspace_id' => $ws->id,
            'created_by' => $leader->id,
            'name' => 'Leader SOP',
            'items' => [['title' => 'SOP 1', 'requires_input' => false, 'children' => []]],
            'item_count' => 1,
        ]);

        $this->actingAs($member);
        $modal = Volt::test('workspace.task-detail-modal', ['workspace' => $ws->load('users')])
            ->call('openModal', $task->id, []);

        // Hidden blocker is not exposed to member
        $this->assertEmpty($modal->get('selectedProject.linked_from'));

        // Member cannot copy, archive, rename title, delete checklist, save/delete templates, assign/due-date subtasks, or edit/delete leader URL
        $modal->call('updateProjectField', 'title', 'Hacked Title')
            ->call('copyTask')
            ->call('archiveTask')
            ->call('assignSubtask', $subtask->id, $leader->id)
            ->call('updateSubtaskDueDate', $subtask->id, '2026-12-31')
            ->call('editUrlTitle', $leaderUrl->id, 'Hacked URL')
            ->call('deleteUrl', $leaderUrl->id)
            ->call('saveChecklistAsTemplate', 'Member SOP')
            ->call('deleteChecklistTemplate', $template->id)
            ->call('deleteChecklist');

        $task->refresh();
        $this->assertSame('Original Title', $task->title);
        $this->assertSame($todoCol->id, $task->workspace_column_id);
        $this->assertSame(2, Task::where('workspace_id', $ws->id)->count());
        $this->assertNull($subtask->fresh()->assignee_id);
        $this->assertNull($subtask->fresh()->due_date);
        $this->assertSame('Leader Ref', $leaderUrl->fresh()->title);
        $this->assertDatabaseMissing('checklist_templates', ['name' => 'Member SOP']);
        $this->assertDatabaseHas('checklist_templates', ['id' => $template->id]);
        $this->assertDatabaseHas('task_subtasks', ['id' => $subtask->id]);

        // Backlog tasks are locked for members (no checklist edits, no time logging)
        $task->update(['workspace_column_id' => $backlogCol->id]);
        Volt::test('workspace.task-detail-modal', ['workspace' => $ws->load('users')])
            ->call('openModal', $task->id, [])
            ->call('addSubtask', null, 'Blocked Backlog Subtask')
            ->call('startTimer');

        $this->assertDatabaseMissing('task_subtasks', ['task_id' => $task->id, 'title' => 'Blocked Backlog Subtask']);
        $this->assertSame(0, TaskTimeLog::where('task_id', $task->id)->count());
    }

    public function test_route_and_component_guards_enforce_spatie_permissions_and_workspace_membership(): void
    {
        $restrictedRole = Role::create(['name' => 'Limited']);
        $user = User::factory()->create();
        $user->assignRole($restrictedRole);

        $owner = User::factory()->create();
        $owner->assignRole('Manager');
        $ws = Workspace::create(['name' => 'Private WS', 'owner_id' => $owner->id, 'is_active' => true]);

        $this->actingAs($user);

        $this->get(route('dashboard'))->assertForbidden();
        $this->get(route('workspaces.index'))->assertForbidden();
        $this->get(route('workspaces.show', $ws))->assertForbidden();
        $this->get(route('profile.edit'))->assertForbidden();
        $this->get(route('settings.users'))->assertForbidden();

        Volt::test('settings.users')->assertForbidden();
        Volt::test('pages::settings.profile')->assertForbidden();
        Volt::test('workspace.okr', ['workspace' => $ws])->assertForbidden();
        Volt::test('workspace.kpi', ['workspace' => $ws])->assertForbidden();
    }
}
