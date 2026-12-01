<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Topico extends Model
{
    protected $table = 'tb_topico';
    protected $primaryKey = 'id_topico';
    public $timestamps = false;

    protected $fillable = [
        'nm_topico',
        'ds_descricao',
    ];

    public function simulados(): BelongsToMany
    {
        return $this->belongsToMany(Simulado::class, 'tb_simulado_topico', 'id_topico', 'id_simulado');
    }

    public function questoes(): HasMany
    {
        return $this->hasMany(Questao::class, 'id_topico', 'id_topico');
    }
}