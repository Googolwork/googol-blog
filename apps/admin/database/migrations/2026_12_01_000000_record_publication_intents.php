<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('publication_intents', function (Blueprint $table) {
            $table->id();
            $table->boolean('invalidate');
            $table->boolean('withdraw');
        });
        Schema::table('publications', function (Blueprint $table) {
            $table->string('operation', 20)->default('publish');
        });
    }

    public function down(): void
    {
        Schema::table('publications', fn (Blueprint $table) => $table->dropColumn('operation'));
        Schema::dropIfExists('publication_intents');
    }
};
