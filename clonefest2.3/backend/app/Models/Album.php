<?php
namespace App\Models;
use App\Models\Palette;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Album extends Model {
    use HasFactory;

    protected $fillable = ['title', 'description', 'cover_image', 'privacy', 'created_by'];

    public function images(): BelongsToMany {
        return $this->belongsToMany(Image::class, 'album_image');
    }

    public function palettes() {
        return $this->hasMany(Palette::class);
    }

    public function tags(): BelongsToMany {
        return $this->belongsToMany(Tag::class, 'album_tag');
    }

    public function user(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }
}
