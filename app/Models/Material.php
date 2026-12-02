<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Material extends Model
{
    protected $table = 'tb_material';
    protected $primaryKey = 'id_material';
    public $timestamps = false;

    protected $fillable = [
        'id_ambiente',
        'id_disciplina',
        'nm_material',
        'ds_caminho_arquivo',
        'fl_processamento',
    ];

    protected function casts(): array
    {
        return [
            'fl_processamento' => 'boolean',
        ];
    }

    public function ambienteEstudo(): BelongsTo
    {
        return $this->belongsTo(AmbienteEstudo::class, 'id_ambiente', 'id_ambiente');
    }
}
