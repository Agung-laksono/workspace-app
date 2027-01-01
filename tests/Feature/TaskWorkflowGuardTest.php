<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\TaskLink;
use App\Models\TaskSubtask;
use App\Models\TaskTimeLog;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceColumn;
use App\Support\TaskWorkflowGuard;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TaskWorkflowGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function createBoardSetup(): array
    {
        $leader = User::factory()->create();
        $leader->assignRole('Manager');

        $member = User::factory()->create();
        $member->assignRole('Member');

        $ws = Workspace::create(['name' => 'Workflow WS', 'owner_id' => $leader->id, 'is_active' => true]);
        $ws->users()->attach($leader->id, ['role' => 'leader']);
        $ws->users()->attach($member->id, ['role' => 'member']);

        $backlog = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Ide & Backlog', 'type' => 'backlog', 'is_hidden' => true, 'position' => 0]);
        $todo = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'To Do', 'type' => 'normal', 'position' => 1]);
        $group = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Produksi', 'type' => 'group', 'position' => 2]);
        $shooting = WorkspaceColumn::create(['workspace_id' => $ws->id, 'parent_id' => $group->id, 'title' => 'Shooting', 'type' => 'normal', 'position' => 0]);
        $editing = WorkspaceColumn::create(['workspace_id' => $ws->id, 'parent_id' => $group->id, 'title' => 'Editing', 'type' => 'normal', 'position' => 1]);
        $review = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Review', 'type' => 'review', 'position' => 3]);
        $done = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Selesai', 'type' => 'done', 'position' => 4]);

        $hiddenGroup = WorkspaceColumn::create(['workspace_id' => $ws->id, 'title' => 'Secret Group', 'type' => 'group', 'is_hidden' => true, 'position' => 5]);
        $hiddenChild = WorkspaceColumn::create(['workspace_id' => $ws->id, 'parent_id' => $hiddenGroup->id, 'title' => 'Secret Child', 'type' => 'normal', 'is_hidden' => false, 'position' => 0]);

        return compact('leader', 'member', 'ws', 'backlog', 'todo', 'group', 'shooting', 'editing', 'review', 'done', 'hiddenGroup', 'hiddenChild');
    }

    public function test_member_cannot_skip_columns_or_enter_hidden_parent_child_via_board_or_modal(): void
    {
        Livewire::withoutLazyLoading();
        $env = $this->createBoardSetup();

        $task = Task::create([
            'workspace_id' => $env['ws']->id,
            'workspace_column_id' => $env['todo']->id,
            'title' => 'Produksi Video',
            'position' => 0,
        ]);
        $task->assignees()->attach($env['member']->id);

        $this->actingAs($env['member']);

        $board = Volt::test('workspace.board-kanban', ['workspace' => $env['ws']]);
        // Cannot skip from To Do -> Editing, Review, Done, Backlog, or child of hidden parent
        $board->call('move', $task->id, $env['editing']->id)
            ->call('move', $task->id, $env['review']->id)
            ->call('move', $task->id, $env['done']->id)
            ->call('move', $task->id, $env['backlog']->id)
            ->call('move', $task->id, $env['hiddenChild']->id);

        $this->assertSame($env['todo']->id, $task->fresh()->workspace_column_id);

        // Also blocked via reorder (drag-and-drop) and modal updateProjectField
        $board->call('reorder', [$task->id], $env['editing']->id);
        $this->assertSame($env['todo']->id, $task->fresh()->workspace_column_id);

        $modal = Volt::test('workspace.task-detail-modal', ['workspace' => $env['ws']->load('users')])
            ->call('openModal', $task->id, []);
        $modal->call('updateProjectField', 'workspace_column_id', $env['editing']->id)
            ->call('updateProjectField', 'workspace_column_id', $env['hiddenChild']->id)
            ->call('updateProjectField', 'workspace_column_id', $env['done']->id);
        $this->assertSame($env['todo']->id, $task->fresh()->workspace_column_id);

        // Adjacent step (+1) To Do -> Shooting is allowed, and Shooting -> Editing (+1), and Editing -> Shooting (-1)
        $board->call('move', $task->id, $env['shooting']->id);
        $this->assertSame($env['shooting']->id, $task->fresh()->workspace_column_id);

        $modal->call('openModal', $task->id, [])
            ->call('updateProjectField', 'workspace_column_id', $env['editing']->id);
        $this->assertSame($env['editing']->id, $task->fresh()->workspace_column_id);

        $board->call('move', $task->id, $env['shooting']->id);
        $this->assertSame($env['shooting']->id, $task->fresh()->workspace_column_id);
    }

    public function test_member_cannot_advance_blocked_task_or_submit_incomplete_checklist_to_review_and_timers_autostop(): void
    {
        Livewire::withoutLazyLoading();
        $env = $this->createBoardSetup();

        $blocker = Task::create([
            'workspace_id' => $env['ws']->id,
            'workspace_column_id' => $env['todo']->id,
            'title' => 'Blocker Task',
            'position' => 0,
        ]);

        $task = Task::create([
            'workspace_id' => $env['ws']->id,
            'workspace_column_id' => $env['editing']->id,
            'title' => 'Blocked & Checklist Task',
            'position' => 0,
        ]);
        $task->assignees()->attach($env['member']->id);

        TaskLink::create([
            'from_project_id' => $blocker->id,
            'to_project_id' => $task->id,
            'relation_type' => 'blocks',
        ]);

        $subtask = TaskSubtask::create([
            'task_id' => $task->id,
            'title' => 'Render Final',
            'is_completed' => false,
            'position' => 0,
        ]);

        $openTimer = TaskTimeLog::create([
            'task_id' => $task->id,
            'user_id' => $env['member']->id,
            'start_time' => now()->subMinutes(15),
            'end_time' => null,
            'description' => 'Editing',
        ]);

        $this->actingAs($env['member']);

        $board = Volt::test('workspace.board-kanban', ['workspace' => $env['ws']]);
        // Blocked by incomplete dependency -> cannot advance Editing -> Review
        $board->call('move', $task->id, $env['review']->id);
        $this->assertSame($env['editing']->id, $task->fresh()->workspace_column_id);

        // Complete blocker -> now blocked only by incomplete checklist
        $blocker->update(['workspace_column_id' => $env['done']->id, 'completed_at' => now()]);
        $board->call('move', $task->id, $env['review']->id);
        $this->assertSame($env['editing']->id, $task->fresh()->workspace_column_id);

        // Complete checklist -> member can now advance Editing -> Review, and open timer auto-stops!
        $subtask->update(['is_completed' => true]);
        $board->call('move', $task->id, $env['review']->id);
        $this->assertSame($env['review']->id, $task->fresh()->workspace_column_id);
        $this->assertNotNull($openTimer->fresh()->end_time);
        $this->assertGreaterThanOrEqual(1, $openTimer->fresh()->duration_minutes);
    }

    public function test_leader_can_move_flexibly_and_receives_warning_confirm_on_incomplete_done_move(): void
    {
        $env = $this->createBoardSetup();

        $task = Task::create([
            'workspace_id' => $env['ws']->id,
            'workspace_column_id' => $env['todo']->id,
            'title' => 'Leader Override Task',
            'position' => 0,
        ]);
        TaskSubtask::create([
            'task_id' => $task->id,
            'title' => 'Unfinished Step',
            'is_completed' => false,
            'position' => 0,
        ]);

        $leafColumns = TaskWorkflowGuard::orderedLeafColumns($env['ws']->id, true);
        $eval = TaskWorkflowGuard::evaluateMove($task, $env['done']->id, $env['leader'], true, false, false, $leafColumns);

        $this->assertTrue($eval['allowed']);
        $this->assertNotNull($eval['warning_confirm']);

        $this->actingAs($env['leader']);
        $modal = Volt::test('workspace.task-detail-modal', ['workspace' => $env['ws']->load('users')])
            ->call('openModal', $task->id, []);
        $modal->call('updateProjectField', 'workspace_column_id', $env['done']->id);

        $this->assertSame($env['done']->id, $task->fresh()->workspace_column_id);
        $this->assertNotNull($task->fresh()->completed_at);
    }
}
