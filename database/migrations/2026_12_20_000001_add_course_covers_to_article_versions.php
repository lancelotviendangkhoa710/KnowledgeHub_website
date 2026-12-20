<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('article_versions', function (Blueprint $table) {
            $table->string('cover_template', 16)->nullable();
            $table->string('cover_image_path')->nullable();
        });
    }
    public function down(): void {
        Schema::table('article_versions', function (Blueprint $table) {
            $table->dropColumn(['cover_template', 'cover_image_path']);
        });
    }
};
