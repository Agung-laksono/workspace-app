<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Workspace\BoardList;
use App\Models\KeyResult;
use App\Models\Objective;
use App\Models\Task;
use App\Models\TaskLabel;
use App\Models\TaskLink;
use App\Models\TaskSubtask;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceColumn;
use App\Notifications\TaskDueSoonNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PmEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_workspace_templates_populate_columns_on_creation(): void
    {
        Livewire::withoutLazyLoading();

        $manager = User::factory()->create();
        $manager->assignRole('Manager');
        $this->actingAs($manager);

        Livewire::test(BoardList::class)
            ->set('newWorkspaceName', 'Standard Project')
            ->set('newWorkspaceTemplate', 'standard')
            ->call('createWorkspace')
            ->assertHasNoErrors();

        $wsStandard = Workspace::where('name', 'Standard Project')->firstOrFail();
        $this->assertSame(6, $wsStandard->columns()->count());
        $this->assertTrue($wsStandard->columns()->where('type', 'done')->exists());
        $this->assertTrue($wsStandard->columns()->where('type', 'arsip')->exists());

        Livewire::withoutLazyLoading();
        Livewire::test(BoardList::class)
            ->set('newWorkspaceName', 'Content Hub')
            ->set('newWorkspaceTemplate', 'content')
            ->call('createWorkspace')
            ->assertHasNoErrors();

        $wsContent = Workspace::where('name', 'Content Hub')->firstOrFail();
        $this->assertSame(7, $wsContent->columns()->count());
        $this->assertTrue($wsContent->columns()->where('title', 'Shooting')->whereNotNull('parent_id')->exists());

        Livewire::withoutLazyLoading();
        Livewire::test(BoardList::class)
            ->set('newWorkspaceName', 'Blank Project')
            ->set('newWorkspaceTemplate', 'empty')
            ->call('createWorkspace')
            ->assertHasNoErrors();

        $wsEmpty = Workspace::where('name', 'Blank Project')->firstOrFail();
        $this->assertSame(0, $wsEmpty->columns()->count());
    }

    public function test_task_modal_supports_metadata_append_only_time_logs_and_dependencies(): void
    {
        $leader = User::factory()->create();
        $leader->assignRole('Manager');
        $member = User::factory()->create();
        $member->assignRole('Member');

        $ws = Workspace::create(['name' => 'PM Ops', 'owner_id' => $leader->id, 'is_active' => true]);
        $ws->users()->attach($leader->id, ['role' => 'admin']);
        $ws->users()->attach($member->id, ['role' => 'member']);

        $otherWs = Workspace::create(['name' => 'Other WS', 'owner_id' => $leader->id, 'is_active' => true]);
        $otherCol = WorkspaceColumn::create(['workspace_id' => $otherWs->id, 'title' => 'Col', 'position' => 0]);
        $otherTask = Task::create(['workspace_id' => $otherWs->id, 'workspace_column_id' => $otherCol->id, 'title' => 'Foreign Task', 'position' => 0]);

        $todoCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Editing', 'type' => 'normal', 'position' => 0]);
        $label = TaskLabel::create(['workspace_id' => $ws->id, 'name' => 'Promo', 'color' => 'amber']);
        $taskA = Task::create(['workspace_id' => $ws->id, 'workspace_column_id' => $todoCol->id, 'title' => 'Task A', 'priority' => 'medium', 'position' => 0]);
        $taskB = Task::create(['workspace_id' => $ws->id, 'workspace_column_id' => $todoCol->id, 'title' => 'Task B', 'position' => 1]);
        $taskA->assignees()->attach($member->id);

        // Member CANNOT mutate leader-only metadata/dependencies, CAN add manual time log by time range (rejecting invalid range) & start/stop timer, CANNOT delete time log
        $this->actingAs($member);
        $memberModal = Volt::test('workspace.task-detail-modal', ['workspace' => $ws])
            ->call('openModal', $taskA->id, [])
            ->call('updateProjectField', 'start_date', '2026-12-01')
            ->call('updateProjectField', 'due_date', '2026-12-10')
            ->call('updateProjectField', 'budget', 'Rp 3.000.000')
            ->call('updateProjectField', 'platform', 'TikTok')
            ->call('updateProjectField', 'estimated_minutes', 120)
            ->call('updateProjectField', 'priority', 'critical')
            ->call('updateProjectField', 'description', 'Diubah member')
            ->call('savePlainDescription', 'Diubah member plain')
            ->set('tempDescription', '<p>Diubah member rich</p>')
            ->call('saveRichDescription')
            ->call('toggleAssignee', $leader->id)
            ->call('toggleLabel', $label->id)
            ->call('addTaskLink', $taskB->id)
            ->set('manualTimeDate', '2026-12-30')
            ->set('manualTimeStart', '14:00')
            ->set('manualTimeEnd', '13:00')
            ->call('addManualTimeLog')
            ->set('manualTimeStart', '09:00')
            ->set('manualTimeEnd', '10:30')
            ->call('addManualTimeLog')
            ->call('startTimer')
            ->call('stopTimer');

        $taskA->refresh();
        $this->assertNull($taskA->description);
        $this->assertNull($taskA->start_date);
        $this->assertNull($taskA->due_date);
        $this->assertNull($taskA->budget);
        $this->assertNull($taskA->platform);
        $this->assertNull($taskA->estimated_minutes);
        $this->assertSame('medium', $taskA->priority);
        $this->assertSame([$member->id], $taskA->assignees()->pluck('users.id')->all());
        $this->assertCount(0, $taskA->labels()->get());
        $this->assertSame(0, TaskLink::count());
        $this->assertSame(2, TaskTimeLog::where('task_id', $taskA->id)->count());
        $this->assertSame(2, TaskTimeLog::where('task_id', $taskA->id)->where('description', 'Editing')->count());
        $manualRangeLog = TaskTimeLog::where('task_id', $taskA->id)->where('duration_minutes', 90)->firstOrFail();
        $this->assertSame('2026-12-30 09:00', $manualRangeLog->start_time?->format('Y-m-d H:i'));
        $this->assertSame('2026-12-30 10:30', $manualRangeLog->end_time?->format('Y-m-d H:i'));

        $manualLog = TaskTimeLog::where('task_id', $taskA->id)->where('duration_minutes', 90)->firstOrFail();
        $memberModal->call('deleteTimeLog', $manualLog->id);
        $this->assertDatabaseHas('task_time_logs', ['id' => $manualLog->id]);

        // Leader CAN update metadata, toggle assignees/labels, delete erroneous time log, and manage dependencies
        $this->actingAs($leader);
        $leaderModal = Volt::test('workspace.task-detail-modal', ['workspace' => $ws])
            ->call('openModal', $taskA->id, [])
            ->call('updateProjectField', 'start_date', '2026-12-01')
            ->call('updateProjectField', 'due_date', '2026-12-10')
            ->call('updateProjectField', 'budget', 'Rp 3.000.000')
            ->call('updateProjectField', 'platform', 'TikTok')
            ->call('updateProjectField', 'estimated_minutes', 120)
            ->call('toggleAssignee', $leader->id)
            ->call('toggleLabel', $label->id)
            ->call('deleteTimeLog', $manualLog->id)
            ->set('linkSearchQuery', 'Task B');

        $taskA->refresh();
        $this->assertSame('2026-12-01', $taskA->start_date?->format('Y-m-d'));
        $this->assertSame('2026-12-10', $taskA->due_date?->format('Y-m-d'));
        $this->assertSame('Rp 3.000.000', $taskA->budget);
        $this->assertSame('TikTok', $taskA->platform);
        $this->assertSame('#f59e0b', TaskLabel::resolveHexColor('amber'));
        $this->assertSame(120, $taskA->estimated_minutes);
        $this->assertEqualsCanonicalizing([$member->id, $leader->id], $taskA->assignees()->pluck('users.id')->all());
        $this->assertSame([$label->id], $taskA->labels()->pluck('task_labels.id')->all());

        $this->assertCount(1, $leaderModal->get('linkSearchResults'));
        $this->assertSame($taskB->id, $leaderModal->get('linkSearchResults')[0]['id']);

        $leaderModal->set('newLinkRelation', 'blocked_by')
            ->call('addTaskLink', $taskB->id);

        $this->assertDatabaseMissing('task_time_logs', ['id' => $manualLog->id]);
        $this->assertDatabaseHas('task_links', [
            'from_project_id' => $taskB->id,
            'to_project_id' => $taskA->id,
            'relation_type' => 'blocks',
        ]);

        // Circular check: Task A cannot also block Task B
        $leaderModal->set('newLinkRelation', 'blocks')
            ->set('newLinkTargetTaskId', (string) $taskB->id)
            ->call('addTaskLink');
        $this->assertSame(1, TaskLink::count());

        // Cross-workspace link rejected
        $leaderModal->set('newLinkRelation', 'relates_to')
            ->set('newLinkTargetTaskId', (string) $otherTask->id)
            ->call('addTaskLink');
        $this->assertSame(1, TaskLink::count());
    }

    public function test_review_approval_soft_delete_and_idempotent_kr_sync(): void
    {
        Livewire::withoutLazyLoading();

        $leader = User::factory()->create();
        $leader->assignRole('Manager');
        $member = User::factory()->create();
        $member->assignRole('Member');

        $ws = Workspace::create(['name' => 'Review Flow', 'owner_id' => $leader->id, 'is_active' => true]);
        $ws->users()->attach($leader->id, ['role' => 'admin']);
        $ws->users()->attach($member->id, ['role' => 'member']);

        $workCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'In Progress', 'type' => 'normal', 'position' => 0]);
        $reviewCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Review', 'type' => 'review', 'position' => 1]);
        $doneCol = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Done', 'type' => 'done', 'position' => 2]);

        $obj = Objective::create(['workspace_id' => $ws->id, 'owner_id' => $leader->id, 'title' => 'Ship Features']);
        $kr = KeyResult::create(['objective_id' => $obj->id, 'owner_id' => $leader->id, 'title' => 'Deliver 2 tasks', 'start_value' => 0, 'target_value' => 2, 'current_value' => 0]);

        $task = Task::create(['workspace_id' => $ws->id, 'workspace_column_id' => $reviewCol->id, 'title' => 'Landing Page', 'position' => 0]);
        $task->assignees()->attach($member->id);
        $task->keyResults()->attach($kr->id, ['contribution' => 1]);

        $this->actingAs($leader);
        $modal = Volt::test('workspace.task-detail-modal', ['workspace' => $ws])
            ->call('openModal', $task->id, []);

        // Request revision moves back to normal column and posts [REVISI] comment
        $modal->set('revisionNote', 'Perbaiki kontras tombol CTA')
            ->call('requestRevisionTask');

        $task->refresh();
        $this->assertSame($workCol->id, $task->workspace_column_id);
        $this->assertDatabaseHas('task_comments', ['task_id' => $task->id, 'content' => '[REVISI] Perbaiki kontras tombol CTA']);

        // Move back to review & approve -> Done + KR updates
        $task->update(['workspace_column_id' => $reviewCol->id]);
        $modal->call('openModal', $task->id, [])
            ->call('approveReviewTask');

        $task->refresh();
        $this->assertSame($doneCol->id, $task->workspace_column_id);
        $this->assertNotNull($task->completed_at);
        $this->assertEquals(1.0, $kr->fresh()->current_value);

        // Soft delete recalculates KR back to 0, restore brings it back to 1
        $modal->call('softDeleteTask');
        $this->assertSoftDeleted('tasks', ['id' => $task->id]);
        $this->assertEquals(0.0, $kr->fresh()->current_value);

        Livewire::withoutLazyLoading();
        Volt::test('workspace.board-kanban', ['workspace' => $ws])
            ->call('restoreTask', $task->id);
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'deleted_at' => null]);
        $this->assertEquals(1.0, $kr->fresh()->current_value);
    }

    public function test_board_filters_bulk_actions_subtask_assignee_and_label_scoping(): void
    {
        Livewire::withoutLazyLoading();

        $leader = User::factory()->create();
        $leader->assignRole('Manager');
        $member = User::factory()->create();
        $member->assignRole('Member');

        $wsA = Workspace::create(['name' => 'WS A', 'owner_id' => $leader->id, 'is_active' => true]);
        $wsA->users()->attach($leader->id, ['role' => 'admin']);
        $wsA->users()->attach($member->id, ['role' => 'member']);

        $wsB = Workspace::create(['name' => 'WS B', 'owner_id' => $leader->id, 'is_active' => true]);

        $colTodo = WorkspaceColumn::create(['workspace_id' => $wsA->id, 'title' => 'To Do', 'type' => 'normal', 'position' => 0]);
        $colDone = WorkspaceColumn::create(['workspace_id' => $wsA->id, 'title' => 'Done', 'type' => 'done', 'position' => 1, 'wip_limit' => 2]);

        $labelA = TaskLabel::create(['workspace_id' => $wsA->id, 'name' => 'Urgent A', 'color' => '#ef4444']);
        TaskLabel::create(['workspace_id' => $wsB->id, 'name' => 'Secret B', 'color' => '#3b82f6']);

        $t1 = Task::create(['workspace_id' => $wsA->id, 'workspace_column_id' => $colTodo->id, 'title' => 'Urgent Bug', 'priority' => 'critical', 'due_date' => now()->subDay()->toDateString(), 'position' => 0]);
        $t1->assignees()->attach($member->id);
        $t1->labels()->attach($labelA->id);

        $t2 = Task::create(['workspace_id' => $wsA->id, 'workspace_column_id' => $colTodo->id, 'title' => 'Routine Docs', 'priority' => 'low', 'position' => 1]);
        $sub = TaskSubtask::create(['task_id' => $t1->id, 'title' => 'Check logs', 'position' => 0]);

        $this->actingAs($leader);
        $board = Volt::test('workspace.board-kanban', ['workspace' => $wsA]);

        // Label isolation: WS A only sees Urgent A, not Secret B
        $this->assertNotContains('Secret B', array_column($board->get('availableLabels'), 'name'));

        // Multi-filter tests
        $board->set('filterPriority', 'critical');
        $this->assertCount(1, $board->get('projects'));
        $board->set('filterDue', 'overdue');
        $this->assertCount(1, $board->get('projects'));
        $board->call('resetFilters');
        $this->assertCount(2, $board->get('projects'));

        // View switcher (including cycleViewMode) + Bulk move
        $board->call('cycleViewMode')
            ->assertSet('viewMode', 'table')
            ->call('cycleViewMode')
            ->assertSet('viewMode', 'calendar')
            ->call('cycleViewMode')
            ->assertSet('viewMode', 'timeline')
            ->call('cycleViewMode')
            ->assertSet('viewMode', 'kanban')
            ->call('setViewMode', 'table')
            ->assertSet('viewMode', 'table')
            ->set('selectedTaskIds', [(string) $t1->id, (string) $t2->id])
            ->set('bulkTargetColumnId', (string) $colDone->id)
            ->call('applyBulkMove');

        $this->assertSame($colDone->id, $t1->fresh()->workspace_column_id);
        $this->assertSame($colDone->id, $t2->fresh()->workspace_column_id);

        // Subtask assignee & due date
        Volt::test('workspace.task-detail-modal', ['workspace' => $wsA])
            ->call('openModal', $t1->id, [])
            ->call('assignSubtask', $sub->id, $member->id)
            ->call('updateSubtaskDueDate', $sub->id, '2026-12-31');

        $sub->refresh();
        $this->assertSame($member->id, $sub->assignee_id);
        $this->assertSame('2026-12-31', $sub->due_date?->format('Y-m-d'));

        // CSV Export succeeds
        $board->call('exportTasksCsv')->assertFileDownloaded();

        // Analytics and Trash modals are mutually exclusive and Trash is leader-only
        $board->call('openAnalyticsModal')
            ->assertSet('showAnalyticsModal', true)
            ->assertSet('showTrashModal', false)
            ->assertSee('Ringkasan kecepatan penyelesaian, ketepatan waktu, dan beban tim.', false)
            ->assertDontSee('Pulihkan tugas yang terhapus atau hapus secara permanen.', false);

        $board->call('openTrashModal')
            ->assertSet('showTrashModal', true)
            ->assertSet('showAnalyticsModal', false)
            ->assertSee('Pulihkan tugas yang terhapus atau hapus secara permanen.', false)
            ->assertDontSee('Ringkasan kecepatan penyelesaian, ketepatan waktu, dan beban tim.', false);

        $this->actingAs($member);
        Livewire::withoutLazyLoading();
        Volt::test('workspace.board-kanban', ['workspace' => $wsA])
            ->call('openTrashModal')
            ->assertSet('showTrashModal', false);
    }

    public function test_dashboard_shows_cross_workspace_my_tasks_portfolio_and_workload_and_reminder_skips_arsip(): void
    {
        $leader = User::factory()->create();
        $leader->assignRole('Manager');
        $member = User::factory()->create();
        $member->assignRole('Member');
        $outsider = User::factory()->create();
        $outsider->assignRole('Member');

        $ws = Workspace::create(['name' => 'Alpha Ops', 'owner_id' => $leader->id, 'is_active' => true]);
        $ws->users()->attach($leader->id, ['role' => 'admin']);
        $ws->users()->attach($member->id, ['role' => 'member']);

        $wsOther = Workspace::create(['name' => 'Private Outsider WS', 'owner_id' => $outsider->id, 'is_active' => true]);
        $colOther = WorkspaceColumn::create(['workspace_id' => $wsOther->id, 'title' => 'Todo', 'type' => 'normal', 'position' => 0]);
        $outsiderTask = Task::create(['workspace_id' => $wsOther->id, 'workspace_column_id' => $colOther->id, 'title' => 'Secret Outsider Task', 'position' => 0]);
        $outsiderTask->assignees()->attach($outsider->id);

        $colTodo = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'To Do', 'type' => 'normal', 'position' => 0]);
        $colArsip = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Arsip', 'type' => 'arsip', 'position' => 1]);

        $myTask = Task::create([
            'workspace_id' => $ws->id,
            'workspace_column_id' => $colTodo->id,
            'title' => 'Prepare Q4 Deck',
            'due_date' => now()->toDateString(),
            'priority' => 'high',
            'position' => 0,
        ]);
        $myTask->assignees()->attach($member->id);

        $archivedTask = Task::create([
            'workspace_id' => $ws->id,
            'workspace_column_id' => $colArsip->id,
            'title' => 'Archived Old Task',
            'due_date' => now()->subDays(2)->toDateString(),
            'position' => 1,
        ]);
        $archivedTask->assignees()->attach($member->id);

        // Member sees Dashboard with only their accessible tasks & cannot see outsider workspace
        $this->actingAs($member);
        Livewire::withoutLazyLoading();
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Prepare Q4 Deck')
            ->assertDontSee('Secret Outsider Task')
            ->assertDontSee('Archived Old Task');

        Livewire::withoutLazyLoading();
        Livewire::test(Dashboard::class)
            ->assertViewHas('hasManagedWorkspaces', false);

        // Leader sees Team Workload on Dashboard
        $this->actingAs($leader);
        Livewire::withoutLazyLoading();
        Livewire::test(Dashboard::class)
            ->assertViewHas('hasManagedWorkspaces', true)
            ->assertSee('Radar Beban Kerja Tim');

        // Due reminder command notifies for active task but skips arsip task
        $this->artisan('workspace:send-due-reminders')->assertSuccessful();
        $this->assertEquals(1, $member->notifications()->where('type', TaskDueSoonNotification::class)->count());
    }
}
