<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tentativa extends Model
{
    protected $table = 'tb_tentativa';

    protected $primaryKey = 'id_tentativa';

    public $timestamps = false;

    protected $fillable = [
        'id_simulado',
        'dt_inicio',
        'dt_fim',
        'qt_acertos',
        'qt_erros',
    ];

    protected function casts(): array
    {
        return [
            'dt_inicio' => 'datetime',
            'dt_fim' => 'datetime',
        ];
    }

    public function simulado(): BelongsTo
    {
        return $this->belongsTo(Simulado::class, 'id_simulado', 'id_simulado');
    }

    public function questoes(): BelongsToMany
    {
        return $this->belongsToMany(Questao::class, 'tb_tentativa_questao', 'id_tentativa', 'id_questao')
            ->withPivot('bl_resposta', 'id_alternativa');
    }
}
