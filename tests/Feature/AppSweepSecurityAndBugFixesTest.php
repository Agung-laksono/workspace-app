<?php

namespace Tests\Feature;

use App\Livewire\Workspace\BoardList;
use App\Models\KeyResult;
use App\Models\Kpi;
use App\Models\Objective;
use App\Models\Task;
use App\Models\TaskSubtask;
use App\Models\TaskUrl;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceColumn;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AppSweepSecurityAndBugFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_media_controller_enforces_user_isolation_and_rejects_svg(): void
    {
        Storage::fake('public');

        $memberA = User::factory()->create();
        $memberA->assignRole('Member');
        $memberB = User::factory()->create();
        $memberB->assignRole('Member');

        $this->actingAs($memberA);
        $this->post('/media/upload', [
            'image' => UploadedFile::fake()->create('xss.svg', 10, 'image/svg+xml'),
        ])->assertSessionHasErrors('image');

        $uploadResp = $this->postJson('/media/upload', [
            'image' => UploadedFile::fake()->image('photo.png', 100, 100),
        ])->assertOk();

        $path = $uploadResp->json('path');
        $this->assertStringStartsWith('media/'.$memberA->id.'/', $path);
        Storage::disk('public')->assertExists($path);

        // Member B cannot list or delete Member A's media
        $this->actingAs($memberB);
        $this->getJson('/media/list')->assertOk()->assertExactJson([]);
        $this->deleteJson('/media/delete', ['path' => $path])->assertForbidden();
        Storage::disk('public')->assertExists($path);

        // Member A can delete their own media
        $this->actingAs($memberA);
        $this->deleteJson('/media/delete', ['path' => $path])->assertOk()->assertJson(['deleted' => true]);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_board_list_loads_users_for_many_workspaces_sanitizes_html_and_rejects_svg_cover(): void
    {
        Livewire::withoutLazyLoading();

        $manager = User::factory()->create();
        $manager->assignRole('Manager');
        $this->actingAs($manager);

        for ($i = 1; $i <= 7; $i++) {
            $ws = Workspace::create([
                'name' => "Workspace {$i}",
                'owner_id' => $manager->id,
                'is_active' => true,
            ]);
            $ws->users()->attach($manager->id, ['role' => 'admin']);
        }

        $component = Livewire::test(BoardList::class);
        $workspaces = $component->viewData('workspaces');
        $this->assertCount(7, $workspaces);
        foreach ($workspaces as $ws) {
            $this->assertGreaterThan(0, $ws->users->count());
        }

        $svgBase64 = 'data:image/svg+xml;base64,'.base64_encode('<svg onload="alert(1)"></svg>');
        $component->set('newWorkspaceName', 'Safe Board')
            ->set('newWorkspaceDescription', '<p>Hello</p><script>alert(1)</script><img src="x" onerror="alert(2)">')
            ->set('cover_image', $svgBase64)
            ->call('createWorkspace')
            ->assertHasNoErrors();

        $created = Workspace::where('name', 'Safe Board')->firstOrFail();
        $this->assertNull($created->cover_image);
        $this->assertStringNotContainsString('<script', $created->description);
        $this->assertStringNotContainsString('onerror', $created->description);
        $this->assertStringContainsString('<p>Hello</p>', $created->description);
    }

    public function test_inactive_workspace_is_blocked_on_direct_route_access(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Manager');

        $workspace = Workspace::create([
            'name' => 'Inactive Board',
            'owner_id' => $owner->id,
            'is_active' => false,
        ]);
        $workspace->users()->attach($owner->id, ['role' => 'admin']);

        Livewire::withoutLazyLoading();

        $this->actingAs($owner)
            ->get(route('workspaces.show', $workspace))
            ->assertForbidden();
    }

    public function test_kanban_enforces_roles_updates_completed_at_and_filters_search(): void
    {
        Livewire::withoutLazyLoading();

        $owner = User::factory()->create();
        $owner->assignRole('Manager');
        $member = User::factory()->create();
        $member->assignRole('Member');
        $observer = User::factory()->create();
        $observer->assignRole('Member');

        $workspace = Workspace::create([
            'name' => 'Sprint Board',
            'owner_id' => $owner->id,
            'is_active' => true,
        ]);
        $workspace->users()->attach($owner->id, ['role' => 'admin']);
        $workspace->users()->attach($member->id, ['role' => 'member']);
        $workspace->users()->attach($observer->id, ['role' => 'pengawas']);

        $todoCol = WorkspaceColumn::create(['workspace_id' => $workspace->id, 'title' => 'To Do', 'type' => 'normal', 'position' => 0]);
        $doneCol = WorkspaceColumn::create(['workspace_id' => $workspace->id, 'title' => 'Published', 'type' => 'done', 'position' => 1]);
        $hiddenCol = WorkspaceColumn::create(['workspace_id' => $workspace->id, 'title' => 'Secret Col', 'type' => 'normal', 'is_hidden' => true, 'position' => 2]);

        $task = Task::create([
            'workspace_id' => $workspace->id,
            'workspace_column_id' => $todoCol->id,
            'title' => 'Alpha Task',
            'due_date' => now()->subDay()->toDateString(),
            'position' => 0,
        ]);
        $task->assignees()->attach($member->id);
        $hiddenTask = Task::create([
            'workspace_id' => $workspace->id,
            'workspace_column_id' => $hiddenCol->id,
            'title' => 'Hidden Task',
            'position' => 0,
        ]);
        $hiddenTask->assignees()->attach($member->id);

        $obj = Objective::create(['workspace_id' => $workspace->id, 'owner_id' => $owner->id, 'title' => 'Goal']);
        $kr = KeyResult::create(['objective_id' => $obj->id, 'owner_id' => $owner->id, 'title' => 'KR', 'start_value' => 0, 'target_value' => 5, 'current_value' => 0]);
        $task->keyResults()->attach($kr->id, ['contribution' => 2]);

        // Observer cannot see hidden columns/tasks and cannot move tasks
        $this->actingAs($observer);
        $obsBoard = Volt::test('workspace.board-kanban', ['workspace' => $workspace]);
        $this->assertNotContains($hiddenCol->id, array_column($obsBoard->get('columns'), 'id'));
        $this->assertNotContains($hiddenTask->id, array_column($obsBoard->get('projects'), 'id'));

        $obsBoard->call('move', $task->id, $doneCol->id);
        $this->assertSame($todoCol->id, $task->fresh()->workspace_column_id);

        // Search filters projects cleanly
        $obsBoard->set('search', 'Alpha');
        $this->assertCount(1, $obsBoard->get('projects'));
        $obsBoard->set('search', 'NonExistent');
        $this->assertCount(0, $obsBoard->get('projects'));

        // Admin moves task to 'done' type column (even though titled 'Published') -> sets completed_at and updates KR
        $this->actingAs($owner);
        Livewire::withoutLazyLoading();
        Volt::test('workspace.board-kanban', ['workspace' => $workspace])
            ->call('move', $task->id, $doneCol->id);

        $task->refresh();
        $this->assertSame($doneCol->id, $task->workspace_column_id);
        $this->assertNotNull($task->completed_at);
        $this->assertEquals(2.0, $kr->fresh()->current_value);

        // Due reminder command skips completed tasks
        $this->artisan('workspace:send-due-reminders')
            ->expectsOutput('Due date reminders sent: 0')
            ->assertSuccessful();
    }

    public function test_task_modal_enforces_isolation_sanitizes_html_and_ignores_mentions_in_url_extraction(): void
    {
        $owner = User::factory()->create(['name' => 'Budi']);
        $owner->assignRole('Manager');
        $outsider = User::factory()->create();
        $outsider->assignRole('Member');

        $wsA = Workspace::create(['name' => 'WS A', 'owner_id' => $owner->id, 'is_active' => true]);
        $wsB = Workspace::create(['name' => 'WS B', 'owner_id' => $outsider->id, 'is_active' => true]);

        $colA = WorkspaceColumn::create(['workspace_id' => $wsA->id, 'title' => 'Normal', 'position' => 0]);
        $colB = WorkspaceColumn::create(['workspace_id' => $wsB->id, 'title' => 'Normal', 'position' => 0]);

        $taskA = Task::create(['workspace_id' => $wsA->id, 'workspace_column_id' => $colA->id, 'title' => 'Task A', 'position' => 0]);
        $taskB = Task::create(['workspace_id' => $wsB->id, 'workspace_column_id' => $colB->id, 'title' => 'Task B', 'position' => 0]);

        // Owner in WS A cannot open Task B via openModal
        $this->actingAs($owner);
        $modal = Volt::test('workspace.task-detail-modal', ['workspace' => $wsA])
            ->call('openModal', $taskB->id, []);
        $this->assertNull($modal->get('selectedProject'));

        // Open Task A: updateProjectField blocks changing workspace_id
        $modal->call('openModal', $taskA->id, [])
            ->call('updateProjectField', 'workspace_id', $wsB->id)
            ->set('tempDescription', '<p>Aman</p><script>alert(1)</script>')
            ->call('saveRichDescription');

        $taskA->refresh();
        $this->assertSame($wsA->id, $taskA->workspace_id);
        $this->assertStringNotContainsString('<script', $taskA->description);
        $this->assertStringContainsString('<p>Aman</p>', $taskA->description);

        // Comment with @Budi mention should NOT create a fake https://user:X TaskUrl
        $modal->set('newComment', 'Halo @Budi cek https://example.com')
            ->call('addComment');

        $urls = TaskUrl::where('task_id', $taskA->id)->pluck('url')->toArray();
        $this->assertSame(['https://example.com'], $urls);
    }

    public function test_okr_kpi_enforce_authorization_workspace_isolation_and_down_is_better_progress(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Manager');
        $member = User::factory()->create();
        $member->assignRole('Member');

        $ws1 = Workspace::create(['name' => 'WS 1', 'owner_id' => $owner->id, 'is_active' => true]);
        $ws1->users()->attach($member->id, ['role' => 'member']);

        $ws2 = Workspace::create(['name' => 'WS 2', 'owner_id' => $owner->id, 'is_active' => true]);
        $foreignObj = Objective::create(['workspace_id' => $ws2->id, 'owner_id' => $owner->id, 'title' => 'Foreign Obj']);
        $foreignKpi = Kpi::create(['workspace_id' => $ws2->id, 'owner_id' => $owner->id, 'title' => 'Foreign KPI', 'target_value' => 10, 'current_value' => 5]);

        // Member cannot mutate OKR or KPI
        $this->actingAs($member);
        Volt::test('workspace.okr', ['workspace' => $ws1])
            ->set('objTitle', 'Hack Obj')
            ->call('saveObjective')
            ->assertForbidden();

        Volt::test('workspace.kpi', ['workspace' => $ws1])
            ->set('kpiTitle', 'Hack KPI')
            ->call('saveKpi')
            ->assertForbidden();

        // Owner cannot edit/steal foreign workspace's Objective or KPI
        $this->actingAs($owner);
        Volt::test('workspace.okr', ['workspace' => $ws1])
            ->call('editObjective', $foreignObj->id)
            ->assertNotFound();

        Volt::test('workspace.kpi', ['workspace' => $ws1])
            ->call('editKpi', $foreignKpi->id)
            ->assertNotFound();
    }

    public function test_kpi_down_is_better_progress_and_history_empty_state(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Manager');
        $this->actingAs($owner);

        $ws = Workspace::create(['name' => 'WS KPI', 'owner_id' => $owner->id, 'is_active' => true]);

        $bugKpi = Kpi::create([
            'workspace_id' => $ws->id,
            'owner_id' => $owner->id,
            'title' => 'Bug Count',
            'target_value' => 10,
            'current_value' => 5,
            'trend' => 'down_is_better',
        ]);
        $this->assertSame(100.0, $bugKpi->progress);

        $bugKpi->update(['current_value' => 20]);
        $this->assertSame(50.0, $bugKpi->fresh()->progress);

        Volt::test('workspace.kpi', ['workspace' => $ws])
            ->call('viewHistory', $bugKpi->id)
            ->assertSee('Belum ada histori perubahan untuk KPI ini.');
    }

    public function test_settings_prevent_privilege_escalation_to_super_admin_and_gate_admin_pages(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('Super Admin');

        $manager = User::factory()->create();
        $manager->assignRole('Manager');

        $memberRole = Role::where('name', 'Member')->firstOrFail();

        $this->actingAs($manager);
        Livewire::withoutLazyLoading();

        // Manager cannot create a Super Admin user
        Volt::test('settings.users')
            ->set('newUserName', 'Evil')
            ->set('newUserUsername', 'eviluser')
            ->set('newUserEmail', 'evil@example.com')
            ->set('newUserPassword', 'password123')
            ->set('newUserPasswordConfirmation', 'password123')
            ->set('newUserRoles', ['Super Admin'])
            ->call('createUser')
            ->assertForbidden();

        // Manager cannot modify a Super Admin user
        Livewire::withoutLazyLoading();
        Volt::test('settings.users')
            ->call('editUser', $superAdmin->id)
            ->assertForbidden();

        // Manager cannot open or save role-permissions-modal
        Volt::test('settings.role-permissions-modal')
            ->dispatch('open-role-permissions', roleId: $memberRole->id)
            ->assertForbidden();

        // Manager cannot mount integrations or pwa components
        Livewire::withoutLazyLoading();
        Volt::test('settings.integrations')->assertForbidden();
        Livewire::withoutLazyLoading();
        Volt::test('settings.pwa')->assertForbidden();
    }
}
