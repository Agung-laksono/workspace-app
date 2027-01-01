<?php

use App\Models\Task;
use App\Models\TaskPlatform;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_platforms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->index(['workspace_id', 'name'], 'task_platforms_ws_name_idx');
        });

        if (Schema::hasTable('workspaces')) {
            $workspaceIds = DB::table('workspaces')->pluck('id');
            foreach ($workspaceIds as $workspaceId) {
                TaskPlatform::seedDefaultsForWorkspace((int) $workspaceId);

                if (Schema::hasTable('tasks')) {
                    $existingPlatforms = DB::table('tasks')
                        ->where('workspace_id', $workspaceId)
                        ->whereNotNull('platform')
                        ->pluck('platform');

                    foreach ($existingPlatforms as $raw) {
                        foreach (Task::parsePlatforms($raw) as $name) {
                            if (strcasecmp($name, 'Multi-Platform') === 0) {
                                continue;
                            }
                            $exists = DB::table('task_platforms')
                                ->where('workspace_id', $workspaceId)
                                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                                ->exists();
                            if (! $exists) {
                                DB::table('task_platforms')->insert([
                                    'workspace_id' => $workspaceId,
                                    'name' => $name,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                            }
                        }
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('task_platforms');
    }
};
