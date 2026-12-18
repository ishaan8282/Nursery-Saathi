<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->after('nursery_id')->constrained()->cascadeOnDelete();
            $table->string('session_token', 36)->nullable()->change();
            $table->unique(['nursery_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            $table->dropUnique(['nursery_id', 'user_id']);
            $table->dropConstrainedForeignId('user_id');
            $table->string('session_token', 36)->nullable(false)->change();
        });
    }
};
