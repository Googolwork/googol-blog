<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary(); $table->json('value'); $table->timestamps();
        });
        Schema::create('contents', function (Blueprint $table) {
            $table->id(); $table->string('kind')->index(); $table->string('slug');
            $table->string('title'); $table->text('description')->nullable(); $table->longText('body')->nullable();
            $table->string('status')->default('draft')->index(); $table->string('visibility')->default('public');
            $table->timestamp('published_at')->nullable()->index(); $table->boolean('featured')->default(false);
            $table->integer('sort_order')->default(0); $table->json('tags')->nullable(); $table->json('media')->nullable();
            $table->json('metadata')->nullable(); $table->timestamps(); $table->unique(['kind', 'slug']);
        });
        Schema::create('guestbook_entries', function (Blueprint $table) {
            $table->id(); $table->string('name', 60); $table->text('body');
            $table->string('status')->default('pending')->index(); $table->timestamps();
        });
        Schema::create('publications', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->string('status')->default('pending');
            $table->text('message')->nullable(); $table->timestamps();
        });
        Schema::create('legacy_imports', function (Blueprint $table) {
            $table->id(); $table->string('source')->unique(); $table->unsignedBigInteger('content_id'); $table->timestamps();
        });
    }
    public function down(): void {
        foreach (['legacy_imports','publications','guestbook_entries','contents','settings'] as $table) Schema::dropIfExists($table);
    }
};
