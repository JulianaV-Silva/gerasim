<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alternativa extends Model
{
    protected $table = 'tb_alternativas';
    protected $primaryKey = 'id_alternativa';
    public $timestamps = false;

    protected $fillable = [
        'id_questao',
        'ds_alternativa',
        'fl_correta',
    ];

    protected function casts(): array
    {
        return [
            'fl_correta' => 'boolean',
        ];
    }

    public function questao(): BelongsTo
    {
        return $this->belongsTo(Questao::class, 'id_questao', 'id_questao');
    }
}