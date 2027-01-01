<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_subtasks', function (Blueprint $table) {
            if (! Schema::hasColumn('task_subtasks', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('task_id')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('task_subtasks', function (Blueprint $table) {
            if (Schema::hasColumn('task_subtasks', 'created_by')) {
                $table->dropConstrainedForeignId('created_by');
            }
        });
    }
};
