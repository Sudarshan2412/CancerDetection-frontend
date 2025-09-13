<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Palette extends Model {
    protected $fillable = ['name','colors','user_id','album_id'];
    protected $casts = ['colors'=>'array'];
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function album(): BelongsTo { return $this->belongsTo(Album::class); }
}
