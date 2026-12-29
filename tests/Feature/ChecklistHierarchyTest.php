<?php

namespace Tests\Feature;

use App\Models\ChecklistTemplate;
use App\Models\Task;
use App\Models\TaskSubtask;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceColumn;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ChecklistHierarchyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function createTaskContext(): array
    {
        $user = User::factory()->create();
        $user->assignRole('Manager');

        $workspace = Workspace::create([
            'name' => 'Checklist Board',
            'owner_id' => $user->id,
            'is_active' => true,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        $column = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'To Do',
            'position' => 1,
        ]);

        $task = Task::create([
            'workspace_id' => $workspace->id,
            'workspace_column_id' => $column->id,
            'title' => 'Task Hirarki',
            'position' => 1,
        ]);

        $this->actingAs($user);

        return [$workspace, $column, $task];
    }

    public function test_checklist_loads_and_renders_up_to_five_levels_and_blocks_sixth_level(): void
    {
        [$workspace, $column, $task] = $this->createTaskContext();

        $component = Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->toArray()])
            ->call('openModal', $task->id, [$column->toArray()]);

        $component->call('addSubtask', null, 'Level 1');
        $l1 = TaskSubtask::where('task_id', $task->id)->where('title', 'Level 1')->firstOrFail();

        $component->call('addSubtask', $l1->id, 'Level 2');
        $l2 = TaskSubtask::where('task_id', $task->id)->where('title', 'Level 2')->firstOrFail();

        $component->call('addSubtask', $l2->id, 'Level 3');
        $l3 = TaskSubtask::where('task_id', $task->id)->where('title', 'Level 3')->firstOrFail();

        $component->call('addSubtask', $l3->id, 'Level 4');
        $l4 = TaskSubtask::where('task_id', $task->id)->where('title', 'Level 4')->firstOrFail();

        $component->call('addSubtask', $l4->id, 'Level 5');
        $l5 = TaskSubtask::where('task_id', $task->id)->where('title', 'Level 5')->firstOrFail();

        // Attempting to add a 6th level under level 5 must be blocked
        $component->call('addSubtask', $l5->id, 'Level 6');
        $this->assertDatabaseMissing('task_subtasks', [
            'task_id' => $task->id,
            'title' => 'Level 6',
        ]);

        // Reopen modal in a fresh component instance to verify loadTask() fetches all 5 levels
        $fresh = Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->toArray()])
            ->call('openModal', $task->id, [$column->toArray()]);

        $subtasks = $fresh->get('selectedProject.subtasks');
        $this->assertCount(1, $subtasks);
        $this->assertSame('Level 1', $subtasks[0]['title']);
        $this->assertSame('Level 2', $subtasks[0]['children'][0]['title']);
        $this->assertSame('Level 3', $subtasks[0]['children'][0]['children'][0]['title']);
        $this->assertSame('Level 4', $subtasks[0]['children'][0]['children'][0]['children'][0]['title']);
        $this->assertSame('Level 5', $subtasks[0]['children'][0]['children'][0]['children'][0]['children'][0]['title']);

        $fresh->assertSee('Level 4')->assertSee('Level 5');

        // Toggle level 5 item and verify cascade up reaches level 1 (100% progress)
        $fresh->call('toggleSubtask', $l5->id);
        $this->assertTrue(TaskSubtask::findOrFail($l1->id)->is_completed);
        $this->assertSame(100, (int) $fresh->instance()->getSubtaskProgress());
    }

    public function test_checklist_preserves_reorder_position_on_reload_and_enforces_depth_limit(): void
    {
        [$workspace, $column, $task] = $this->createTaskContext();

        $first = TaskSubtask::create(['task_id' => $task->id, 'title' => 'Item A', 'position' => 0]);
        $second = TaskSubtask::create(['task_id' => $task->id, 'title' => 'Item B', 'position' => 1]);

        $component = Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->toArray()])
            ->call('openModal', $task->id, [$column->toArray()]);

        $component->call('reorderSubtasks', $second->id, null, [$second->id, $first->id]);

        // Reopen modal and verify Item B stays before Item A
        $fresh = Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->toArray()])
            ->call('openModal', $task->id, [$column->toArray()]);

        $subtasks = $fresh->get('selectedProject.subtasks');
        $this->assertSame('Item B', $subtasks[0]['title']);
        $this->assertSame('Item A', $subtasks[1]['title']);

        // Adding a third item should append at the end (position 2)
        $fresh->call('addSubtask', null, 'Item C');
        $subtasksAfterAdd = $fresh->get('selectedProject.subtasks');
        $this->assertSame(['Item B', 'Item A', 'Item C'], array_column($subtasksAfterAdd, 'title'));

        // Build 4-level chain under Item B and try moving a 2-level subtree under level 4 -> blocked (> 5 levels)
        $l2 = TaskSubtask::create(['task_id' => $task->id, 'parent_id' => $second->id, 'title' => 'L2']);
        $l3 = TaskSubtask::create(['task_id' => $task->id, 'parent_id' => $l2->id, 'title' => 'L3']);
        $l4 = TaskSubtask::create(['task_id' => $task->id, 'parent_id' => $l3->id, 'title' => 'L4']);
        $childOfA = TaskSubtask::create(['task_id' => $task->id, 'parent_id' => $first->id, 'title' => 'Child of A']);

        $fresh->call('reorderSubtasks', $first->id, $l4->id, [$first->id]);
        $this->assertNull(TaskSubtask::findOrFail($first->id)->parent_id);
        $this->assertSame($first->id, TaskSubtask::findOrFail($childOfA->id)->parent_id);
    }

    public function test_checklist_enforces_authorization_and_task_workspace_scoping(): void
    {
        [$workspace, $column, $task] = $this->createTaskContext();

        $observer = User::factory()->create();
        $observer->assignRole('Member');
        $workspace->users()->attach($observer->id, ['role' => 'pengawas']);

        $assignee = User::factory()->create();
        $assignee->assignRole('Member');
        $workspace->users()->attach($assignee->id, ['role' => 'member']);
        $task->assignees()->attach($assignee->id);

        $subtask = TaskSubtask::create([
            'task_id' => $task->id,
            'title' => 'Subtask "Quoted" \'Test\'',
            'requires_input' => true,
            'input_value' => "it's initial",
        ]);

        // Another workspace + task for cross-task / cross-workspace isolation test
        $otherOwner = User::factory()->create();
        $otherOwner->assignRole('Manager');
        $otherWorkspace = Workspace::create([
            'name' => 'Other Board',
            'owner_id' => $otherOwner->id,
            'is_active' => true,
        ]);
        $otherTask = Task::create([
            'workspace_id' => $otherWorkspace->id,
            'title' => 'Other Task',
            'position' => 1,
        ]);
        $foreignSubtask = TaskSubtask::create([
            'task_id' => $otherTask->id,
            'title' => 'Secret Subtask',
        ]);

        // Observer cannot mutate checklist and UI hides add controls
        $this->actingAs($observer);
        $observerModal = Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->load('users')])
            ->call('openModal', $task->id, [$column->toArray()]);

        $observerModal->assertDontSee('Add a task')
            ->assertDontSee('Add sub-task')
            ->call('addSubtask', null, 'Unauthorized')
            ->call('toggleSubtask', $subtask->id)
            ->call('renameSubtask', $subtask->id, 'Hacked')
            ->call('saveSubtaskValue', $subtask->id, 'hacked value')
            ->call('deleteSubtask', $subtask->id);

        $this->assertDatabaseMissing('task_subtasks', ['task_id' => $task->id, 'title' => 'Unauthorized']);
        $this->assertFalse(TaskSubtask::findOrFail($subtask->id)->is_completed);
        $this->assertSame('Subtask "Quoted" \'Test\'', TaskSubtask::findOrFail($subtask->id)->title);
        $this->assertSame("it's initial", TaskSubtask::findOrFail($subtask->id)->input_value);

        // Assignee on normal column can edit and save requires_input value, but cannot touch foreign task/workspace
        $this->actingAs($assignee);
        $assigneeModal = Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->load('users')])
            ->call('openModal', $task->id, [$column->toArray()]);

        $assigneeModal->assertSee('Add a task')
            ->assertSee('$wire.saveSubtaskValue', false)
            ->call('saveSubtaskValue', $subtask->id, 'updated value')
            ->call('toggleSubtask', $foreignSubtask->id)
            ->call('deleteSubtask', $foreignSubtask->id)
            ->call('copyChecklistFrom', $otherTask->id);

        $this->assertSame('updated value', TaskSubtask::findOrFail($subtask->id)->input_value);
        $this->assertFalse(TaskSubtask::findOrFail($foreignSubtask->id)->is_completed);
        $this->assertDatabaseMissing('task_subtasks', ['task_id' => $task->id, 'title' => 'Secret Subtask']);

        // Assignee on locked 'done' column cannot edit checklist
        $doneColumn = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'Done',
            'type' => 'done',
            'position' => 2,
        ]);
        $task->update(['workspace_column_id' => $doneColumn->id]);

        $lockedModal = Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->load('users')])
            ->call('openModal', $task->id, [$column->toArray(), $doneColumn->toArray()]);

        $lockedModal->assertDontSee('Add a task')
            ->call('addSubtask', null, 'Blocked on Done');

        $this->assertDatabaseMissing('task_subtasks', ['task_id' => $task->id, 'title' => 'Blocked on Done']);
    }

    public function test_checklist_templates_save_apply_delete_and_workspace_isolation(): void
    {
        [$workspace, $column, $task] = $this->createTaskContext();

        $root = TaskSubtask::create(['task_id' => $task->id, 'title' => 'Prep Aset', 'position' => 0]);
        $child = TaskSubtask::create(['task_id' => $task->id, 'parent_id' => $root->id, 'title' => 'Foto Produk', 'position' => 0, 'requires_input' => true]);

        $modal = Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->toArray()])
            ->call('openModal', $task->id, [$column->toArray()]);

        $modal->call('saveChecklistAsTemplate', 'SOP Konten');

        $template = ChecklistTemplate::where('workspace_id', $workspace->id)->where('name', 'SOP Konten')->first();
        $this->assertNotNull($template);
        $this->assertSame(2, $template->item_count);

        // Apply template to a second task in the same workspace
        $secondTask = Task::create([
            'workspace_id' => $workspace->id,
            'workspace_column_id' => $column->id,
            'title' => 'Campaign 11.11',
            'position' => 2,
        ]);

        $secondModal = Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->toArray()])
            ->call('openModal', $secondTask->id, [$column->toArray()]);

        $secondModal->assertSee('SOP Konten')
            ->assertSee('2 item')
            ->call('applyChecklistTemplate', $template->id);

        $copiedRoot = TaskSubtask::where('task_id', $secondTask->id)->whereNull('parent_id')->where('title', 'Prep Aset')->first();
        $this->assertNotNull($copiedRoot);
        $this->assertDatabaseHas('task_subtasks', [
            'task_id' => $secondTask->id,
            'parent_id' => $copiedRoot->id,
            'title' => 'Foto Produk',
            'requires_input' => true,
        ]);

        // Cross-workspace template cannot be applied or deleted
        $otherOwner = User::factory()->create();
        $otherOwner->assignRole('Manager');
        $otherWorkspace = Workspace::create(['name' => 'Other WS', 'owner_id' => $otherOwner->id, 'is_active' => true]);
        $foreignTemplate = ChecklistTemplate::create([
            'workspace_id' => $otherWorkspace->id,
            'created_by' => $otherOwner->id,
            'name' => 'Foreign SOP',
            'items' => [['title' => 'Secret Step', 'requires_input' => false, 'children' => []]],
            'item_count' => 1,
        ]);

        $secondModal->call('applyChecklistTemplate', $foreignTemplate->id)
            ->call('deleteChecklistTemplate', $foreignTemplate->id);

        $this->assertDatabaseMissing('task_subtasks', ['task_id' => $secondTask->id, 'title' => 'Secret Step']);
        $this->assertDatabaseHas('checklist_templates', ['id' => $foreignTemplate->id]);

        // Workspace owner can delete own workspace template
        $secondModal->call('deleteChecklistTemplate', $template->id);
        $this->assertDatabaseMissing('checklist_templates', ['id' => $template->id]);
    }
}
