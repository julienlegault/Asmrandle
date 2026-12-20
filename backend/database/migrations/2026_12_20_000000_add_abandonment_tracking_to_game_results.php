<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_results', function (Blueprint $table) {
            $table->unsignedTinyInteger('score')->nullable()->change();
            $table->json('answers')->nullable()->change();
            $table->timestamp('completed_at')->nullable()->after('score');
            $table->timestamp('last_activity_at')->nullable()->after('completed_at');
            $table->unsignedTinyInteger('rounds_completed')->default(0)->after('last_activity_at');
        });

        // Every row that existed before this migration was a completed run.
        DB::table('game_results')->whereNotNull('score')->update(['completed_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        DB::table('game_results')->whereNull('completed_at')->delete();

        Schema::table('game_results', function (Blueprint $table) {
            $table->dropColumn(['completed_at', 'last_activity_at', 'rounds_completed']);
            $table->unsignedTinyInteger('score')->nullable(false)->change();
            $table->json('answers')->nullable(false)->change();
        });
    }
};
