<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class Topico extends Model
{
    protected $table = 'tb_topico';
    protected $primaryKey = 'id_topico';
    public $timestamps = false;

    protected $fillable = [
        'id_usuario',
        'nm_topico',
        'ds_descricao',
    ];

    public function scopeDoUsuario(Builder $query, int $idUsuario): Builder
    {
        return $query->where('tb_topico.id_usuario', $idUsuario);
    }

    public function scopeComQuantidadeDeQuestoes(Builder $query, int $idUsuario): Builder
    {
        return $query->doUsuario($idUsuario)->withCount([
            'questoes as qtd_questoes' => fn (Builder $questoes) => $questoes
                ->visiveisPara($idUsuario)
                ->comAlternativasValidas()
                ->select(DB::raw('COUNT(DISTINCT tb_questoes.ds_enunciado)')),
        ]);
    }

    public function simulados(): BelongsToMany
    {
        return $this->belongsToMany(Simulado::class, 'tb_simulado_topico', 'id_topico', 'id_simulado');
    }

    public function questoes(): HasMany
    {
        return $this->hasMany(Questao::class, 'id_topico', 'id_topico');
    }
}
