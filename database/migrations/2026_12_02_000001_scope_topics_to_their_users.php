<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_topico', function (Blueprint $table) {
            $table->foreignId('id_usuario')->nullable()->constrained('tb_usuario', 'id_usuario')->nullOnDelete();
            $table->unique(['id_usuario', 'nm_topico']);
            $table->dropUnique(['nm_topico']);
        });

        DB::transaction(function () {
            DB::table('tb_topico')->whereNull('id_usuario')->chunkById(200, function (Collection $topicos) {
                foreach ($topicos as $topico) {
                    $usuarios = DB::table('tb_questoes as questao')
                        ->join('tb_simulado as simulado', 'simulado.id_simulado', '=', 'questao.id_simulado')
                        ->join('tb_ambiente_estudo as ambiente', 'ambiente.id_ambiente', '=', 'simulado.id_ambiente')
                        ->where('questao.id_topico', $topico->id_topico)
                        ->distinct()
                        ->pluck('ambiente.id_usuario');

                    foreach ($usuarios as $idUsuario) {
                        // O tópico global pode ter uma descrição gravada por outra conta.
                        $idNovo = DB::table('tb_topico')->insertGetId([
                            'id_usuario' => $idUsuario,
                            'nm_topico' => $topico->nm_topico,
                        ]);

                        $simulados = DB::table('tb_simulado as simulado')
                            ->join('tb_ambiente_estudo as ambiente', 'ambiente.id_ambiente', '=', 'simulado.id_ambiente')
                            ->where('ambiente.id_usuario', $idUsuario)
                            ->select('simulado.id_simulado');

                        foreach (['tb_questoes', 'tb_simulado_topico'] as $tabela) {
                            DB::table($tabela)->where('id_topico', $topico->id_topico)
                                ->whereIn('id_simulado', $simulados)
                                ->update(['id_topico' => $idNovo]);
                        }
                    }
                }
            }, 'id_topico');
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::table('tb_topico')->chunkById(200, function (Collection $topicos) {
                foreach ($topicos as $topico) {
                    $idLegado = DB::table('tb_topico')->where('nm_topico', $topico->nm_topico)->min('id_topico');

                    if ((int) $idLegado === (int) $topico->id_topico) {
                        continue;
                    }

                    DB::table('tb_questoes')->where('id_topico', $topico->id_topico)->update(['id_topico' => $idLegado]);
                    $simulados = DB::table('tb_simulado_topico')->where('id_topico', $topico->id_topico)->pluck('id_simulado');
                    foreach ($simulados as $idSimulado) {
                        DB::table('tb_simulado_topico')->insertOrIgnore([
                            'id_topico' => $idLegado,
                            'id_simulado' => $idSimulado,
                        ]);
                    }

                    DB::table('tb_simulado_topico')->where('id_topico', $topico->id_topico)->delete();
                    DB::table('tb_topico')->where('id_topico', $topico->id_topico)->delete();
                }
            }, 'id_topico');
        });

        Schema::table('tb_topico', function (Blueprint $table) {
            $table->dropForeign(['id_usuario']);
            $table->dropUnique(['id_usuario', 'nm_topico']);
            $table->dropColumn('id_usuario');
            $table->unique('nm_topico');
        });
    }
};
