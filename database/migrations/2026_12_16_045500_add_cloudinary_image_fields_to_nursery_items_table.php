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
        Schema::table('nursery_items', function (Blueprint $table) {
            $table->string('image_public_id', 512)->nullable()->after('image_path');
            $table->text('image_url')->nullable()->after('image_public_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nursery_items', function (Blueprint $table) {
            $table->dropColumn(['image_public_id', 'image_url']);
        });
    }
};
