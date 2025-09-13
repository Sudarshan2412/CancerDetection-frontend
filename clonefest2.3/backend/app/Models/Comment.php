<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Comment extends Model {
    protected $fillable = ['image_id','user_id','body','is_spam'];
    public function image(): BelongsTo { return $this->belongsTo(Image::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
