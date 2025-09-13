<?php
namespace App\Models;
use App\Models\Album;
use App\Models\Tag;
use App\Models\Comment;
use App\Models\Like;
use App\Models\View;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Image extends Model {
    use HasFactory;

    protected $fillable = [
        'filename','storage_path','title','caption','alt_text','mime_type','width','height','size_bytes','exif','license','attribution','uploaded_by','uploaded_at','privacy','generation_meta','vector_embedding','vector_model','thumbnails','processing_status'
    ];

    protected $casts = [
        'thumbnails' => 'array',
        'exif' => 'array',
        'generation_meta' => 'array',
        'vector_embedding' => 'array',
        'uploaded_at' => 'datetime',
    ];

    protected $appends = ['urls'];

    public function getUrlsAttribute()
    {
        $endpoint = config('filesystems.disks.s3.endpoint');
        $bucket = config('filesystems.disks.s3.bucket');
        $baseUrl = rtrim($endpoint, '/') . '/' . $bucket . '/';

        return [
            'original' => $baseUrl . $this->storage_path,
            'download' => $baseUrl . $this->storage_path,
        ];
    }

    public function getThumbnailsAttribute($value)
    {
        $thumbnails = json_decode($value, true);

        // If thumbnails exist, return them
        if ($thumbnails && is_array($thumbnails)) {
            return $thumbnails;
        }

        // Fallback to optimized thumbnail endpoints
        $baseApiUrl = config('app.url') . '/api';

        return [
            'small' => $baseApiUrl . "/images/{$this->id}/thumbnail/small",
            'medium' => $baseApiUrl . "/images/{$this->id}/thumbnail/medium",
            'large' => $baseApiUrl . "/images/{$this->id}/thumbnail/large",
        ];
    }

    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }
    public function albums(): BelongsToMany { return $this->belongsToMany(Album::class, 'album_image'); }
    public function tags(): BelongsToMany { return $this->belongsToMany(Tag::class, 'image_tag'); }
    public function comments(): HasMany { return $this->hasMany(Comment::class); }
    public function likes(): HasMany { return $this->hasMany(Like::class); }
    public function views(): HasMany { return $this->hasMany(View::class); }
}
