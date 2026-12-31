<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            if (! Schema::hasColumn('tasks', 'estimated_minutes')) {
                $table->unsignedInteger('estimated_minutes')->nullable()->after('budget');
            }
            if (! Schema::hasColumn('tasks', 'deleted_at')) {
                $table->softDeletes();
            }
            $table->index(['workspace_id', 'workspace_column_id', 'position'], 'tasks_ws_col_pos_idx');
            $table->index(['due_date', 'completed_at'], 'tasks_due_completed_idx');
        });

        Schema::table('workspace_columns', function (Blueprint $table) {
            if (! Schema::hasColumn('workspace_columns', 'wip_limit')) {
                $table->unsignedInteger('wip_limit')->nullable()->after('is_hidden');
            }
        });

        Schema::table('task_subtasks', function (Blueprint $table) {
            if (! Schema::hasColumn('task_subtasks', 'assignee_id')) {
                $table->foreignId('assignee_id')->nullable()->after('input_value')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('task_subtasks', 'due_date')) {
                $table->date('due_date')->nullable()->after('assignee_id');
            }
        });

        Schema::table('task_labels', function (Blueprint $table) {
            if (! Schema::hasColumn('task_labels', 'workspace_id')) {
                $table->foreignId('workspace_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
                $table->index(['workspace_id', 'name'], 'task_labels_ws_name_idx');
            }
        });

        if (Schema::hasTable('tasks')) {
            DB::table('tasks')->where('priority', 'medium')->update(['priority' => 'normal']);
        }
    }

    public function down(): void
    {
        Schema::table('task_labels', function (Blueprint $table) {
            if (Schema::hasColumn('task_labels', 'workspace_id')) {
                $table->dropIndex('task_labels_ws_name_idx');
                $table->dropConstrainedForeignId('workspace_id');
            }
        });

        Schema::table('task_subtasks', function (Blueprint $table) {
            if (Schema::hasColumn('task_subtasks', 'due_date')) {
                $table->dropColumn('due_date');
            }
            if (Schema::hasColumn('task_subtasks', 'assignee_id')) {
                $table->dropConstrainedForeignId('assignee_id');
            }
        });

        Schema::table('workspace_columns', function (Blueprint $table) {
            if (Schema::hasColumn('workspace_columns', 'wip_limit')) {
                $table->dropColumn('wip_limit');
            }
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex('tasks_ws_col_pos_idx');
            $table->dropIndex('tasks_due_completed_idx');
            if (Schema::hasColumn('tasks', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
            if (Schema::hasColumn('tasks', 'estimated_minutes')) {
                $table->dropColumn('estimated_minutes');
            }
        });
    }
};
