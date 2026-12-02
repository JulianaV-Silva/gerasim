<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AmbienteEstudo extends Model
{
    protected $table = 'tb_ambiente_estudo';
    protected $primaryKey = 'id_ambiente';
    public $timestamps = false;

    protected $fillable = [
        'id_usuario',
        'nm_ambiente',
        'ds_descricao',
        'dt_criacao',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    public function materiais(): HasMany
    {
        return $this->hasMany(Material::class, 'id_ambiente', 'id_ambiente');
    }

    public function simulados(): HasMany
    {
        return $this->hasMany(Simulado::class, 'id_ambiente', 'id_ambiente');
    }

    public function topicos(): BelongsToMany
    {
        return $this->belongsToMany(Topico::class, 'tb_ambiente_topico', 'id_ambiente', 'id_topico');
    }
}
