<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('content_batches', function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 64)->unique();
            $table->boolean('sample')->default(false);
            $table->json('journal');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_batches');
    }
};
