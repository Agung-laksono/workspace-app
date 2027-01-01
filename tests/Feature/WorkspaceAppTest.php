<?php

namespace Tests\Feature;

use App\Livewire\Workspace\BoardList;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceColumn;
use App\Notifications\TaskAssignedNotification;
use App\Notifications\TaskCommentedNotification;
use App\Notifications\TaskDueSoonNotification;
use App\Notifications\WorkspaceMembershipNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class WorkspaceAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_guest_is_redirected_to_login_and_registration_is_disabled(): void
    {
        $user = User::factory()->create(['name' => 'Dropdown User', 'email' => 'dropdown@example.com']);
        $user->assignRole('Member');

        $this->get('/')->assertRedirect('/login');
        $this->get('/login')
            ->assertOk()
            ->assertSee('name="email"', false)
            ->assertDontSee('<select', false)
            ->assertDontSee('dropdown@example.com');
        $this->get('/register')->assertNotFound();
    }

    public function test_user_can_login_with_email_or_username(): void
    {
        $user = User::factory()->create([
            'username' => 'Joko123',
            'email' => 'joko@example.com',
            'password' => bcrypt('password123'),
        ]);
        $user->assignRole('Member');

        $this->post('/login', [
            'email' => 'joko123',
            'password' => 'password123',
        ])->assertRedirect(route('workspaces.index'));

        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->assertGuest();

        $this->post('/login', [
            'email' => 'joko@example.com',
            'password' => 'password123',
        ])->assertRedirect(route('workspaces.index'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_manager_can_create_workspace_and_member_cannot(): void
    {
        Livewire::withoutLazyLoading();

        $member = User::factory()->create();
        $member->assignRole('Member');

        $this->actingAs($member);
        Livewire::test(BoardList::class)
            ->set('newWorkspaceName', 'Forbidden Board')
            ->call('createWorkspace')
            ->assertForbidden();

        $manager = User::factory()->create();
        $manager->assignRole('Manager');

        $this->actingAs($manager);
        Livewire::withoutLazyLoading();
        Livewire::test(BoardList::class)
            ->set('newWorkspaceName', 'Product Roadmap')
            ->set('newWorkspaceDescription', 'Roadmap deskripsi')
            ->call('createWorkspace')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('workspaces', [
            'name' => 'Product Roadmap',
            'owner_id' => $manager->id,
        ]);
    }

    public function test_workspace_board_access_control_and_rendering(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Manager');

        $member = User::factory()->create();
        $member->assignRole('Member');

        $outsider = User::factory()->create();
        $outsider->assignRole('Member');

        $workspace = Workspace::create([
            'name' => 'Team Alpha',
            'owner_id' => $owner->id,
            'is_active' => true,
        ]);
        $workspace->users()->attach($owner->id, ['role' => 'admin']);
        $workspace->users()->attach($member->id, ['role' => 'member']);

        WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'To Do',
            'color' => 'gray',
            'position' => 1,
        ]);

        Livewire::withoutLazyLoading();

        $this->actingAs($outsider)
            ->get(route('workspaces.show', $workspace))
            ->assertForbidden();

        $this->actingAs($member)
            ->get(route('workspaces.show', $workspace))
            ->assertOk()
            ->assertSee('Team Alpha');
    }

    public function test_workspace_notifications_are_dispatched_on_member_assign_and_comment(): void
    {
        $leader = User::factory()->create();
        $leader->assignRole('Manager');

        $teammate = User::factory()->create();
        $teammate->assignRole('Member');

        $workspace = Workspace::create([
            'name' => 'Design Ops',
            'owner_id' => $leader->id,
            'is_active' => true,
        ]);
        $workspace->users()->attach($leader->id, ['role' => 'admin']);

        $column = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'In Progress',
            'color' => 'blue',
            'position' => 1,
        ]);

        $task = Task::create([
            'workspace_id' => $workspace->id,
            'workspace_column_id' => $column->id,
            'title' => 'Buat Wireframe',
            'position' => 1,
        ]);

        $this->actingAs($leader);

        Volt::test('workspace.board-kanban', ['workspace' => $workspace])
            ->call('addMember', $teammate->id)
            ->call('updateRole', $teammate->id, 'leader');

        $this->assertEquals(
            2,
            $teammate->notifications()->where('type', WorkspaceMembershipNotification::class)->count()
        );

        Volt::test('workspace.task-detail-modal', ['workspace' => $workspace->toArray()])
            ->call('openModal', $task->id, [$column->toArray()])
            ->call('toggleAssignee', $teammate->id)
            ->set('newComment', 'Tolong cek revisi terbaru')
            ->call('addComment');

        $this->assertEquals(
            1,
            $teammate->notifications()->where('type', TaskAssignedNotification::class)->count()
        );
        $this->assertEquals(
            1,
            $teammate->notifications()->where('type', TaskCommentedNotification::class)->count()
        );

        Volt::test('workspace.okr', ['workspace' => $workspace, 'isAdminOrLeader' => true])
            ->set('objTitle', 'Capai 1000 Pengguna')
            ->call('saveObjective')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('objectives', [
            'workspace_id' => $workspace->id,
            'title' => 'Capai 1000 Pengguna',
        ]);

        Volt::test('workspace.kpi', ['workspace' => $workspace, 'isAdminOrLeader' => true])
            ->set('kpiTitle', 'Response Time')
            ->set('kpiTargetValue', 95)
            ->set('kpiCurrentValue', 88)
            ->call('saveKpi')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('kpis', [
            'workspace_id' => $workspace->id,
            'title' => 'Response Time',
        ]);
    }

    public function test_due_date_reminder_command_notifies_assignees_once_per_day(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Manager');

        $assignee = User::factory()->create();
        $assignee->assignRole('Member');

        $workspace = Workspace::create([
            'name' => 'Ops Board',
            'owner_id' => $owner->id,
            'is_active' => true,
        ]);

        $column = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'To Do',
            'position' => 1,
        ]);

        $task = Task::create([
            'workspace_id' => $workspace->id,
            'workspace_column_id' => $column->id,
            'title' => 'Laporan Mingguan',
            'due_date' => now()->addDay()->toDateString(),
            'position' => 1,
        ]);
        $task->assignees()->attach($assignee->id);

        $this->artisan('workspace:send-due-reminders')->assertSuccessful();
        $this->artisan('workspace:send-due-reminders')->assertSuccessful();

        $this->assertEquals(
            1,
            $assignee->notifications()->where('type', TaskDueSoonNotification::class)->count()
        );
    }

    public function test_settings_notifications_and_pwa_endpoints_render(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');

        $this->actingAs($admin);

        $this->get(route('workspaces.index'))->assertOk();
        $this->get(route('notifications.index'))->assertOk();
        $this->get(route('profile.edit'))->assertOk();
        $this->get(route('security.edit'))->assertOk();
        $this->get(route('appearance.edit'))->assertOk();
        $this->get(route('settings.users'))->assertOk();
        $this->get(route('settings.integrations'))->assertOk();
        $this->get(route('settings.pwa'))->assertOk();
        $this->get('/manifest.json')->assertOk()->assertJsonStructure(['name', 'short_name', 'icons']);
        $this->get('/robots.txt')->assertOk();
    }

    public function test_notifications_modal_opens_filters_and_marks_read(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('Manager');

        $member = User::factory()->create();
        $member->assignRole('Member');

        $workspace = Workspace::create([
            'name' => 'Notif Board',
            'owner_id' => $owner->id,
            'is_active' => true,
        ]);

        $member->notify(new WorkspaceMembershipNotification($workspace, $owner, 'member'));

        $this->actingAs($member);

        $notification = $member->notifications()->firstOrFail();

        $modal = Volt::test('notifications.modal')
            ->call('openModal')
            ->assertSet('showModal', true)
            ->assertSee('Notif Board');

        $modal->call('setFilter', 'unread')
            ->assertSee('Notif Board')
            ->call('markAsRead', $notification->id);

        $this->assertNotNull($notification->fresh()->read_at);

        $modal->call('setFilter', 'unread')
            ->assertSee('Tidak ada notifikasi belum dibaca');
    }
}
