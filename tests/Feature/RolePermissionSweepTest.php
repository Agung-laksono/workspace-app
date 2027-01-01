<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Workspace\BoardList;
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
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Mode Gelap / Terang', false)
            ->assertSee('toggleFullscreen()', false);

        Livewire::withoutLazyLoading();

        Livewire::test(Dashboard::class)
            ->assertViewHas('hasManagedWorkspaces', false)
            ->assertViewHas('canSeePortfolio', false)
            ->assertDontSee('Kesehatan Portfolio')
            ->assertDontSee('Radar Beban Kerja Tim');

        // Observer sees portfolio (excluding hidden column tasks), not Team Workload
        $this->actingAs($observer);
        Livewire::withoutLazyLoading();
        $obsDash = Livewire::test(Dashboard::class)
            ->assertViewHas('hasManagedWorkspaces', false)
            ->assertViewHas('canSeePortfolio', true)
            ->assertSee('Kesehatan Portfolio')
            ->assertDontSee('Radar Beban Kerja Tim');
        $portfolio = $obsDash->viewData('portfolio');
        $this->assertSame(1, $portfolio[0]['total_tasks']);

        // Leader sees both portfolio (including hidden) and Team Workload
        $this->actingAs($leader);
        Livewire::withoutLazyLoading();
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
            ->assertDontSee('showAddTask(' . $todoCol->id . ')', false)
            ->assertDontSee('Tambah Kolom Baru')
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
            ->assertSee('showAddTask(\'' . $todoCol->id . '\')', false)
            ->assertSee('Tambah Kolom Baru')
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

        Livewire::withoutLazyLoading();

        Volt::test('settings.users')->assertForbidden();
        Livewire::withoutLazyLoading();
        Volt::test('pages::settings.profile')->assertForbidden();
        Volt::test('workspace.okr', ['workspace' => $ws])->assertForbidden();
        Volt::test('workspace.kpi', ['workspace' => $ws])->assertForbidden();
    }

    public function test_checklist_item_ownership_allows_member_own_items_only_and_blocks_templates(): void
    {
        $leader = User::factory()->create();
        $leader->assignRole('Manager');
        $member = User::factory()->create();
        $member->assignRole('Member');

        $ws = Workspace::create(['name' => 'Checklist Ownership', 'owner_id' => $leader->id, 'is_active' => true]);
        $ws->users()->attach($leader->id, ['role' => 'admin']);
        $ws->users()->attach($member->id, ['role' => 'member']);

        $todoCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'To Do', 'type' => 'normal', 'position' => 0]);
        $task = Task::create(['workspace_id' => $ws->id, 'workspace_column_id' => $todoCol->id, 'title' => 'SOP Task', 'position' => 0]);
        $task->assignees()->attach($member->id);

        $leaderItem = TaskSubtask::create([
            'task_id' => $task->id,
            'created_by' => $leader->id,
            'title' => 'Leader SOP Item',
            'position' => 0,
        ]);

        $template = ChecklistTemplate::create([
            'workspace_id' => $ws->id,
            'created_by' => $leader->id,
            'name' => 'Leader SOP Template',
            'items' => [['title' => 'Template Step', 'requires_input' => false, 'children' => []]],
            'item_count' => 1,
        ]);

        $this->actingAs($member);
        $modal = Volt::test('workspace.task-detail-modal', ['workspace' => $ws->load('users')])
            ->call('openModal', $task->id, [])
            ->assertDontSee('Leader SOP Template');

        // Member cannot apply template or mutate/copy/delete/reorder leader's item
        $modal->call('applyChecklistTemplate', $template->id)
            ->call('renameSubtask', $leaderItem->id, 'Hacked Leader Item')
            ->call('duplicateSubtask', $leaderItem->id)
            ->call('deleteSubtask', $leaderItem->id);

        $this->assertDatabaseMissing('task_subtasks', ['task_id' => $task->id, 'title' => 'Template Step']);
        $this->assertSame('Leader SOP Item', $leaderItem->fresh()->title);
        $this->assertDatabaseMissing('task_subtasks', ['task_id' => $task->id, 'title' => 'Leader SOP Item (Copy)']);

        $modal->call('reorderSubtasks', $leaderItem->id, null, [$leaderItem->id])
            ->assertReturned(false);

        // Member CAN add their own item, rename, copy, reorder, and delete it
        $modal->call('addSubtask', null, 'Member Step');
        $memberItem = TaskSubtask::where('task_id', $task->id)->where('title', 'Member Step')->firstOrFail();
        $this->assertSame($member->id, $memberItem->created_by);

        $modal->call('renameSubtask', $memberItem->id, 'Member Step Renamed')
            ->call('duplicateSubtask', $memberItem->id)
            ->call('reorderSubtasks', $memberItem->id, null, [$memberItem->id, $leaderItem->id]);

        $this->assertSame('Member Step Renamed', $memberItem->fresh()->title);
        $copiedMemberItem = TaskSubtask::where('task_id', $task->id)->where('title', 'Member Step Renamed (Copy)')->firstOrFail();
        $this->assertSame($member->id, $copiedMemberItem->created_by);

        // Member can delete their own copy
        $modal->call('deleteSubtask', $copiedMemberItem->id);
        $this->assertDatabaseMissing('task_subtasks', ['id' => $copiedMemberItem->id]);

        // If Leader adds a child under Member's item, Member cannot delete the parent
        TaskSubtask::create([
            'task_id' => $task->id,
            'created_by' => $leader->id,
            'parent_id' => $memberItem->id,
            'title' => 'Leader Child',
            'position' => 0,
        ]);
        $modal->call('deleteSubtask', $memberItem->id);
        $this->assertDatabaseHas('task_subtasks', ['id' => $memberItem->id]);

        // Leader CAN delete any item regardless of creator
        $this->actingAs($leader);
        Volt::test('workspace.task-detail-modal', ['workspace' => $ws->load('users')])
            ->call('openModal', $task->id, [])
            ->call('deleteSubtask', $memberItem->id);
        $this->assertDatabaseMissing('task_subtasks', ['id' => $memberItem->id]);
    }

    public function test_leader_can_manage_custom_estimate_and_multi_platform_while_delete_requires_manager_or_super_admin(): void
    {
        $superAdmin = \App\Models\User::factory()->create();
        $superAdmin->assignRole('Super Admin');

        $manager = \App\Models\User::factory()->create();
        $manager->assignRole('Manager');

        $leader = \App\Models\User::factory()->create();
        $leader->assignRole('Member');

        $member = \App\Models\User::factory()->create();
        $member->assignRole('Member');

        $ws = \App\Models\Workspace::create([
            'name' => 'Custom Estimate & Platform WS',
            'owner_id' => $manager->id,
            'is_active' => true,
        ]);
        $ws->users()->attach($superAdmin->id, ['role' => 'admin']);
        $ws->users()->attach($manager->id, ['role' => 'admin']);
        $ws->users()->attach($leader->id, ['role' => 'admin']);
        $ws->users()->attach($member->id, ['role' => 'member']);

        $col = \App\Models\WorkspaceColumn::create([
            'workspace_id' => $ws->id,
            'title' => 'To Do',
            'type' => 'normal',
            'position' => 0,
        ]);

        $task = \App\Models\Task::create([
            'workspace_id' => $ws->id,
            'workspace_column_id' => $col->id,
            'title' => 'Campaign Konten Multi Platform',
            'position' => 0,
        ]);
        $task->assignees()->attach($member->id);

        // Default platforms auto-seeded on workspace creation
        $ig = \App\Models\TaskPlatform::where('workspace_id', $ws->id)->where('name', 'Instagram Reels')->firstOrFail();
        $tiktok = \App\Models\TaskPlatform::where('workspace_id', $ws->id)->where('name', 'TikTok')->firstOrFail();

        // 1. Workspace Leader can set custom estimate, toggle multi-platform, add & rename platforms
        $this->actingAs($leader);
        $leaderModal = Volt::test('workspace.task-detail-modal', ['workspace' => $ws->load('users')])
            ->call('openModal', $task->id, [])
            ->call('saveCustomEstimate', 1, 45);

        $this->assertSame(105, $task->fresh()->estimated_minutes);

        $leaderModal->call('saveCustomEstimate', 0, 20);
        $this->assertSame(20, $task->fresh()->estimated_minutes);

        $leaderModal->call('saveCustomEstimate', 1, 45)
            ->call('togglePlatform', $ig->id)
            ->call('togglePlatform', $tiktok->id);

        $this->assertSame(['Instagram Reels', 'TikTok'], \App\Models\Task::parsePlatforms($task->fresh()->platform));

        $leaderModal->call('addPlatform', 'Threads');
        $threads = \App\Models\TaskPlatform::where('workspace_id', $ws->id)->where('name', 'Threads')->firstOrFail();
        $this->assertSame(['Instagram Reels', 'TikTok', 'Threads'], \App\Models\Task::parsePlatforms($task->fresh()->platform));

        $leaderModal->call('renamePlatform', $threads->id, 'Threads Meta');
        $this->assertDatabaseHas('task_platforms', ['id' => $threads->id, 'name' => 'Threads Meta']);
        $this->assertSame(['Instagram Reels', 'TikTok', 'Threads Meta'], \App\Models\Task::parsePlatforms($task->fresh()->platform));

        // Workspace Leader (without Manager / Super Admin role) gets 403 when trying to delete a platform
        $leaderModal->call('deletePlatform', $threads->id)->assertForbidden();
        $this->assertDatabaseHas('task_platforms', ['id' => $threads->id]);

        // 2. Member sees ClickUp Compact read-only view and cannot mutate estimate or platforms
        $this->actingAs($member);
        $memberModal = Volt::test('workspace.task-detail-modal', ['workspace' => $ws->load('users')])
            ->call('openModal', $task->id, [])
            ->assertSee('Instagram Reels')
            ->assertSee('TikTok')
            ->assertSee('Threads Meta');

        $memberModal->call('saveCustomEstimate', 2, 0)
            ->call('togglePlatform', $ig->id)
            ->call('addPlatform', 'Blocked Platform')
            ->call('renamePlatform', $threads->id, 'Hacked');

        $this->assertSame(105, $task->fresh()->estimated_minutes);
        $this->assertSame(['Instagram Reels', 'TikTok', 'Threads Meta'], \App\Models\Task::parsePlatforms($task->fresh()->platform));
        $this->assertDatabaseMissing('task_platforms', ['workspace_id' => $ws->id, 'name' => 'Blocked Platform']);
        $this->assertDatabaseHas('task_platforms', ['id' => $threads->id, 'name' => 'Threads Meta']);

        $memberModal->call('deletePlatform', $threads->id)->assertForbidden();
        $this->assertDatabaseHas('task_platforms', ['id' => $threads->id]);

        // 3. Manager & Super Admin CAN delete platforms (removes catalog entry & strips from tasks)
        $this->actingAs($manager);
        Volt::test('workspace.task-detail-modal', ['workspace' => $ws->load('users')])
            ->call('openModal', $task->id, [])
            ->call('deletePlatform', $threads->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('task_platforms', ['id' => $threads->id]);
        $this->assertSame(['Instagram Reels', 'TikTok'], \App\Models\Task::parsePlatforms($task->fresh()->platform));

        $this->actingAs($superAdmin);
        Volt::test('workspace.task-detail-modal', ['workspace' => $ws->load('users')])
            ->call('openModal', $task->id, [])
            ->call('deletePlatform', $tiktok->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('task_platforms', ['id' => $tiktok->id]);
        $this->assertSame(['Instagram Reels'], \App\Models\Task::parsePlatforms($task->fresh()->platform));
    }

    public function test_realtime_alpine_timer_renders_active_stopwatch_on_modal_and_kanban_card(): void
    {
        $member = User::factory()->create();
        $member->assignRole('Member');

        $ws = Workspace::create([
            'name' => 'Realtime Timer WS',
            'owner_id' => $member->id,
            'is_active' => true,
        ]);
        $ws->users()->attach($member->id, ['role' => 'member']);

        $col = WorkspaceColumn::create([
            'workspace_id' => $ws->id,
            'title' => 'In Progress',
            'type' => 'normal',
            'position' => 0,
        ]);

        $task = Task::create([
            'workspace_id' => $ws->id,
            'workspace_column_id' => $col->id,
            'title' => 'Edit Reels Produk',
            'position' => 0,
        ]);
        $task->assignees()->attach($member->id);

        $this->actingAs($member);
        $modal = Volt::test('workspace.task-detail-modal', ['workspace' => $ws->load('users')])
            ->call('openModal', $task->id, [$col->toArray()])
            ->assertSee('Mode Fullscreen', false)
            ->assertSee('sm:grid-cols-12', false)
            ->assertSee('sm:order-2', false)
            ->assertSee('sm:order-1', false)
            ->call('startTimer')
            ->assertSee('Timer Aktif')
            ->assertSee('liveTaskTimer(', false)
            ->assertSee('fullClock()', false)
            ->assertSee('shortClock()', false);

        \Livewire\Livewire::withoutLazyLoading();
        Volt::test('workspace.board-kanban', ['workspace' => $ws->load('users')])
            ->assertSee('card-timer-' . $task->id, false)
            ->assertSee('liveTaskTimer(', false);

        $modal->call('stopTimer')
            ->assertDontSee('Timer Aktif');

        $this->assertDatabaseHas('task_time_logs', [
            'task_id' => $task->id,
            'user_id' => $member->id,
        ]);
    }

    public function test_rich_editor_description_preserves_and_renders_tables_and_headings(): void
    {
        $leader = User::factory()->create();
        $leader->assignRole('Manager');

        $ws = Workspace::create([
            'name' => 'Rich Desc WS',
            'owner_id' => $leader->id,
            'is_active' => true,
        ]);
        $ws->users()->attach($leader->id, ['role' => 'admin']);

        $col = WorkspaceColumn::create([
            'workspace_id' => $ws->id,
            'title' => 'To Do',
            'type' => 'normal',
            'position' => 0,
        ]);

        $task = Task::create([
            'workspace_id' => $ws->id,
            'workspace_column_id' => $col->id,
            'title' => 'Brief Rich HTML',
            'position' => 0,
        ]);

        $richHtml = '<h2>Brief Konten</h2><table border="1" style="border-collapse: collapse; width: 100%;"><colgroup><col style="width: 50%;"><col style="width: 50%;"></colgroup><thead><tr><th>Item</th><th>Status</th></tr></thead><tbody><tr><td><span style="color: #ef4444;">Syuting</span></td><td>Siap</td></tr></tbody></table>';

        $this->actingAs($leader);
        Volt::test('workspace.task-detail-modal', ['workspace' => $ws->load('users')])
            ->call('openModal', $task->id, [$col->toArray()])
            ->set('tempDescription', $richHtml)
            ->call('saveRichDescription')
            ->assertSee('<h2>Brief Konten</h2>', false)
            ->assertSee('<colgroup>', false)
            ->assertSee('<th>Item</th>', false)
            ->assertSee('color: #ef4444', false);
    }

    public function test_lazy_pages_render_skeletons_and_alpine_modal_triggers(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');

        $ws = Workspace::create([
            'name' => 'Skeleton WS',
            'owner_id' => $admin->id,
            'is_active' => true,
        ]);
        $ws->users()->attach($admin->id, ['role' => 'admin']);
        WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'To Do', 'type' => 'normal', 'position' => 0]);

        $this->actingAs($admin);

        // Full-page lazy components should emit page skeletons immediately on initial HTTP response
        $this->get(route('dashboard'))->assertOk()->assertSee('data-page-skeleton="dashboard"', false)->assertSee('animate-pulse', false);
        $this->get(route('workspaces.index'))->assertOk()->assertSee('data-page-skeleton="grid"', false)->assertSee('animate-pulse', false);
        $this->get(route('workspaces.show', $ws))->assertOk()->assertSee('data-page-skeleton="board"', false)->assertSee('animate-pulse', false);
        $this->get(route('notifications.index'))->assertOk()->assertSee('data-page-skeleton="list"', false)->assertSee('animate-pulse', false);
        $this->get(route('settings.users'))->assertOk()->assertSee('data-page-skeleton="table"', false)->assertSee('animate-pulse', false);
        $this->get(route('profile.edit'))->assertOk()->assertSee('data-page-skeleton="settings"', false)->assertSee('animate-pulse', false);
        $this->get(route('security.edit'))->assertOk()->assertSee('data-page-skeleton="settings"', false)->assertSee('animate-pulse', false);
        $this->get(route('appearance.edit'))->assertOk()->assertSee('data-page-skeleton="settings"', false)->assertSee('animate-pulse', false);
        $this->get(route('settings.integrations'))->assertOk()->assertSee('data-page-skeleton="settings"', false)->assertSee('animate-pulse', false);
        $this->get(route('settings.pwa'))->assertOk()->assertSee('data-page-skeleton="settings"', false)->assertSee('animate-pulse', false);
        $this->get(route('settings.backup'))->assertOk()->assertSee('data-page-skeleton="settings"', false)->assertSee('animate-pulse', false);
        $this->get(route('settings.update'))->assertOk()->assertSee('data-page-skeleton="settings"', false)->assertSee('animate-pulse', false);

        // Child lazy skeletons render when kanban mounts eagerly ('lazy' => false on parent only)
        Volt::test('workspace.board-kanban', ['workspace' => $ws->load('users'), 'lazy' => false])
            ->assertSee('$flux.modal(\'board-members\').show()', false)
            ->assertSee('$flux.modal(\'board-okr\').show()', false)
            ->assertSee('$flux.modal(\'board-kpi\').show()', false)
            ->assertSee('$flux.modal(\'board-info\').show()', false)
            ->assertSee('openAddCol = true', false)
            ->assertSee('data-page-skeleton="okr-kpi"', false);

        Volt::test('settings.users', ['lazy' => false])
            ->assertSee('data-page-skeleton="okr-kpi"', false);

        Livewire::test(BoardList::class, ['lazy' => false])
            ->assertSee('$flux.modal(\'create-workspace-modal\').show()', false)
            ->assertSee('$flux.modal(\'guide-workspace-modal\').show()', false);

        Volt::test('notifications.modal')
            ->assertSee('loadingNotifs = true; $flux.modal(\'notifications-modal\').show()', false);
    }
}
