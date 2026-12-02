<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tb_ambiente_topico', function (Blueprint $table) {
            $table->foreignId('id_ambiente')->constrained('tb_ambiente_estudo', 'id_ambiente')->cascadeOnDelete();
            $table->foreignId('id_topico')->constrained('tb_topico', 'id_topico')->cascadeOnDelete();
            $table->primary(['id_ambiente', 'id_topico']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_ambiente_topico');
    }
};
