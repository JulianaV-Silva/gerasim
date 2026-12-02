<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Questao extends Model
{
    protected $table = 'tb_questoes';

    protected $primaryKey = 'id_questao';

    public $timestamps = false;

    protected $fillable = [
        'id_simulado',
        'ds_enunciado',
        'id_topico',
        'nu_peso',
    ];

    public function scopeVisiveisPara(Builder $query, int $idUsuario): Builder
    {
        return $query->whereHas('topico', fn (Builder $topicos) => $topicos->doUsuario($idUsuario))
            ->where(fn (Builder $questoes) => $questoes
                ->whereHas('simulado', fn (Builder $simulados) => $simulados->doUsuario($idUsuario))
                ->orWhereNull('tb_questoes.id_simulado'));
    }

    public function scopeComAlternativasValidas(Builder $query): Builder
    {
        return $query->has('alternativas', '>=', 2)
            ->whereHas('alternativas', fn (Builder $alternativas) => $alternativas->where('fl_correta', true));
    }

    public function simulado(): BelongsTo
    {
        return $this->belongsTo(Simulado::class, 'id_simulado', 'id_simulado');
    }

    public function topico(): BelongsTo
    {
        return $this->belongsTo(Topico::class, 'id_topico', 'id_topico');
    }

    public function alternativas(): HasMany
    {
        return $this->hasMany(Alternativa::class, 'id_questao', 'id_questao');
    }

    public function tentativas(): BelongsToMany
    {
        return $this->belongsToMany(Tentativa::class, 'tb_tentativa_questao', 'id_questao', 'id_tentativa')
            ->withPivot('bl_resposta', 'id_alternativa');
    }
}
