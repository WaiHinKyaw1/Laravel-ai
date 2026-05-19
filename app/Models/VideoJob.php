<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VideoJob extends Model
{
    protected $fillable = [
        'user_id',
        'url',
        'type',
        'status',
        'input_params',
        'output_path',
        'error_log',
    ];

    protected $casts = [
        'input_params' => 'array', // JSON ကို PHP Array အဖြစ် အလိုအလျောက်ပြောင်းရန်
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function assets()
    {
        return $this->hasMany(MediaAsset::class);
    }
}
