<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class Tag extends Model {
    use HasFactory;
    protected $fillable = ['name','description'];
    public function images(): BelongsToMany { return $this->belongsToMany(Image::class, 'image_tag'); }
    public function albums(): BelongsToMany { return $this->belongsToMany(Album::class, 'album_tag'); }
}
