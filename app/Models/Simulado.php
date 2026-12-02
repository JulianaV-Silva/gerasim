<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Simulado extends Model
{
    protected $table = 'tb_simulado';
    protected $primaryKey = 'id_simulado';
    public $timestamps = false;

    protected $fillable = [
        'id_ambiente',
        'nm_simulado',
        'qtd_questoes',
        'dt_criacao',
    ];

    public function scopeDoUsuario(Builder $query, int $idUsuario): Builder
    {
        return $query->whereHas('ambienteEstudo', fn (Builder $ambiente) => $ambiente->where('id_usuario', $idUsuario));
    }

    public function ambienteEstudo(): BelongsTo
    {
        return $this->belongsTo(AmbienteEstudo::class, 'id_ambiente', 'id_ambiente');
    }

    public function topicos(): BelongsToMany
    {
        return $this->belongsToMany(Topico::class, 'tb_simulado_topico', 'id_simulado', 'id_topico');
    }

    public function topicosDasQuestoes(): BelongsToMany
    {
        return $this->belongsToMany(Topico::class, 'tb_questoes', 'id_simulado', 'id_topico')->distinct();
    }

    public function temMesmosTopicos(array $ids): bool
    {
        $atuais = $this->topicosDasQuestoes->modelKeys();

        return count($atuais) === count($ids) && array_diff($atuais, $ids) === [];
    }

    public function questoes(): HasMany
    {
        return $this->hasMany(Questao::class, 'id_simulado', 'id_simulado');
    }

    public function tentativas(): HasMany
    {
        return $this->hasMany(Tentativa::class, 'id_simulado', 'id_simulado');
    }
}
