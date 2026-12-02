<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tb_disciplina', function (Blueprint $table) {
            $table->id('id_disciplina');
            $table->foreignId('id_usuario')->constrained('tb_usuario', 'id_usuario')->cascadeOnDelete();
            $table->string('nm_disciplina', 60);
            $table->text('ds_descricao')->nullable();
            $table->unique(['id_usuario', 'nm_disciplina']);
        });

        Schema::table('tb_material', function (Blueprint $table) {
            $table->foreignId('id_disciplina')->nullable()->constrained('tb_disciplina', 'id_disciplina')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tb_material', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_disciplina');
        });

        Schema::dropIfExists('tb_disciplina');
    }
};
