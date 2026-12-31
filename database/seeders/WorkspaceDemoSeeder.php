<?php

namespace Database\Seeders;

use App\Models\KeyResult;
use App\Models\Kpi;
use App\Models\KpiLog;
use App\Models\Objective;
use App\Models\Task;
use App\Models\TaskLabel;
use App\Models\TaskSubtask;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceColumn;
use Illuminate\Database\Seeder;

class WorkspaceDemoSeeder extends Seeder
{
    public function run(): void
    {
        $labels = [
            ['name' => 'Prioritas', 'color' => '#ef4444'],
            ['name' => 'Konten', 'color' => '#3b82f6'],
            ['name' => 'Desain', 'color' => '#a855f7'],
            ['name' => 'Campaign', 'color' => '#f59e0b'],
            ['name' => 'Review', 'color' => '#10b981'],
        ];

        $labelModels = [];
        foreach ($labels as $labelData) {
            $labelModels[$labelData['name']] = TaskLabel::firstOrCreate(
                ['name' => $labelData['name']],
                ['color' => $labelData['color']]
            );
        }

        if (Workspace::exists()) {
            return;
        }

        $owner = User::first();
        if (! $owner) {
            return;
        }

        $workspace = Workspace::create([
            'name' => 'Marketing & Content Hub',
            'description' => '<p>Workspace kolaborasi tim untuk perencanaan campaign, produksi konten, pelacakan OKR, dan evaluasi KPI.</p>',
            'owner_id' => $owner->id,
            'is_active' => true,
        ]);

        // Attach all seeded users to this sample workspace
        $allUsers = User::all();
        foreach ($allUsers as $u) {
            $role = $u->hasRole('Super Admin') ? 'admin' : ($u->hasRole('Manager') ? 'leader' : 'member');
            $workspace->users()->syncWithoutDetaching([$u->id => ['role' => $role]]);
        }

        $colBacklog = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'Ide & Backlog',
            'color' => 'gray',
            'position' => 1,
            'type' => 'normal',
        ]);

        $colProduction = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'Produksi',
            'color' => 'blue',
            'position' => 2,
            'type' => 'group',
        ]);

        $colShooting = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'parent_id' => $colProduction->id,
            'title' => 'Shooting',
            'color' => 'indigo',
            'position' => 1,
            'type' => 'normal',
        ]);

        $colEditing = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'parent_id' => $colProduction->id,
            'title' => 'Editing',
            'color' => 'purple',
            'position' => 2,
            'type' => 'normal',
        ]);

        $colReady = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'Siap Publish',
            'color' => 'amber',
            'position' => 3,
            'type' => 'normal',
        ]);

        $colDone = WorkspaceColumn::create([
            'workspace_id' => $workspace->id,
            'title' => 'Selesai & Publish',
            'color' => 'emerald',
            'position' => 4,
            'type' => 'normal',
        ]);

        $sampleTasks = [
            [
                'column' => $colBacklog,
                'title' => 'Promo Cuci Gudang Akhir Tahun',
                'description' => '<p>Kampanye besar-besaran di semua platform untuk mendorong konversi akhir tahun.</p>',
                'platform' => 'Instagram Reels',
                'budget' => 'Rp 2.500.000',
                'priority' => 'high',
                'due_date' => now()->addDays(5),
                'labels' => ['Prioritas', 'Campaign'],
                'subtasks' => [
                    ['title' => 'Tentukan list produk promo', 'is_completed' => true],
                    ['title' => 'Buat script video reels', 'is_completed' => false],
                    ['title' => 'Cari referensi audio trending', 'is_completed' => false],
                ],
            ],
            [
                'column' => $colShooting,
                'title' => 'Video Unboxing Produk Baru',
                'description' => '<p>Video detail unboxing produk terbaru untuk channel YouTube official.</p>',
                'platform' => 'YouTube',
                'budget' => 'Rp 1.000.000',
                'priority' => 'normal',
                'due_date' => now()->addDays(3),
                'labels' => ['Konten'],
                'subtasks' => [
                    ['title' => 'Siapkan properti studio', 'is_completed' => true],
                    ['title' => 'Take video A-roll (bicara)', 'is_completed' => true],
                    ['title' => 'Take video B-roll (detail produk)', 'is_completed' => false],
                ],
            ],
            [
                'column' => $colEditing,
                'title' => 'Desain Banner Promo 10.10',
                'description' => '<p>Desain berbagai ukuran banner untuk kebutuhan Facebook dan Instagram Ads.</p>',
                'platform' => 'Facebook Ads',
                'budget' => 'Rp 2.000.000',
                'priority' => 'high',
                'due_date' => now()->addDays(2),
                'labels' => ['Desain', 'Campaign'],
                'subtasks' => [
                    ['title' => 'Kumpulkan aset foto produk', 'is_completed' => true],
                    ['title' => 'Draft desain awal', 'is_completed' => true],
                    ['title' => 'Revisi warna dan tipografi', 'is_completed' => false],
                ],
            ],
            [
                'column' => $colReady,
                'title' => 'Email Newsletter Bulanan',
                'description' => '<p>Newsletter berisi rekap artikel terbaik dan promo eksklusif subscriber.</p>',
                'platform' => 'Email Marketing',
                'budget' => 'Rp 0',
                'priority' => 'low',
                'due_date' => now()->addDays(7),
                'labels' => ['Review'],
                'subtasks' => [
                    ['title' => 'Tulis copywriting', 'is_completed' => true],
                    ['title' => 'Buat template email', 'is_completed' => true],
                    ['title' => 'Jadwalkan pengiriman', 'is_completed' => true],
                ],
            ],
            [
                'column' => $colDone,
                'title' => 'Posting Konten Kolaborasi X',
                'description' => '<p>Publikasi video kolaborasi ke berbagai platform sosial media official.</p>',
                'platform' => 'Multi-Platform',
                'budget' => 'Rp 5.000.000',
                'priority' => 'normal',
                'due_date' => now()->subDay(),
                'completed_at' => now(),
                'labels' => ['Konten', 'Campaign'],
                'subtasks' => [
                    ['title' => 'Publish di Facebook Reels', 'is_completed' => true, 'requires_input' => true, 'input_value' => 'https://fb.com/reel/example'],
                    ['title' => 'Publish di TikTok', 'is_completed' => true, 'requires_input' => true, 'input_value' => 'https://tiktok.com/@brand/video/1'],
                ],
            ],
        ];

        $createdTasks = [];
        foreach ($sampleTasks as $idx => $item) {
            $task = Task::create([
                'workspace_id' => $workspace->id,
                'workspace_column_id' => $item['column']->id,
                'position' => $idx + 1,
                'title' => $item['title'],
                'description' => $item['description'],
                'platform' => $item['platform'],
                'budget' => $item['budget'],
                'priority' => $item['priority'],
                'start_date' => now(),
                'due_date' => $item['due_date'],
                'completed_at' => $item['completed_at'] ?? null,
                'last_significant_update_at' => now(),
            ]);

            $task->assignees()->attach($allUsers->pluck('id')->all());

            foreach ($item['labels'] as $labelName) {
                if (isset($labelModels[$labelName])) {
                    $task->labels()->attach($labelModels[$labelName]->id);
                }
            }

            foreach ($item['subtasks'] as $subIdx => $sub) {
                TaskSubtask::create([
                    'task_id' => $task->id,
                    'position' => $subIdx + 1,
                    'title' => $sub['title'],
                    'is_completed' => $sub['is_completed'],
                    'requires_input' => $sub['requires_input'] ?? false,
                    'input_value' => $sub['input_value'] ?? null,
                ]);
            }

            $createdTasks[] = $task;
        }

        // Sample OKR & KPI
        $objective = Objective::create([
            'workspace_id' => $workspace->id,
            'owner_id' => $owner->id,
            'title' => 'Meningkatkan Engagement & Konversi Campaign Q4',
            'description' => 'Memastikan seluruh campaign utama terbit tepat waktu dan mendorong trafik organik.',
            'period' => 'Q4',
            'year' => (int) date('Y'),
            'status' => 'on_track',
            'start_date' => now()->startOfQuarter(),
            'end_date' => now()->endOfQuarter(),
        ]);

        $kr = KeyResult::create([
            'objective_id' => $objective->id,
            'owner_id' => $owner->id,
            'title' => 'Selesaikan 5 Campaign Konten Utama',
            'type' => 'numeric',
            'start_value' => 0,
            'target_value' => 5,
            'current_value' => 1,
            'unit' => 'campaign',
        ]);

        if (isset($createdTasks[4])) {
            $kr->tasks()->attach($createdTasks[4]->id, ['contribution' => 1]);
        }

        $kpi = Kpi::create([
            'workspace_id' => $workspace->id,
            'key_result_id' => $kr->id,
            'owner_id' => $owner->id,
            'title' => 'Jumlah Konten Terpublikasi per Bulan',
            'description' => 'Total konten lintas platform yang berhasil tayang setiap bulan.',
            'formula' => 'Reels + TikTok + YouTube Shorts',
            'target_value' => 20,
            'current_value' => 8,
            'unit' => 'konten',
            'period' => 'monthly',
            'trend' => 'up_is_better',
            'is_active' => true,
        ]);

        KpiLog::create([
            'kpi_id' => $kpi->id,
            'user_id' => $owner->id,
            'old_value' => 0,
            'new_value' => 8,
            'notes' => 'Update awal publikasi konten bulan ini.',
        ]);
    }
}
