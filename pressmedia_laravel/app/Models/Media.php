<?php

namespace App\Models;

use App\Support\ImageVariants;
use App\Support\MediaStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    protected $table = 'media';

    protected $fillable = ['path', 'mime', 'size', 'width', 'height', 'alt_fr', 'alt_en', 'uploaded_by'];

    public function url(): string
    {
        return MediaStore::url($this->path);
    }

    /**
     * srcset built from the variants stored next to the file (App\Support\ImageVariants): imported covers (-420/-860/
     * -1280) and uploads alike; null when the image has no smaller sibling. Descriptors are the files' real widths.
     */
    public function srcset(): ?string
    {
        return ImageVariants::srcset($this->path);
    }

    /**
     * Older uploads have no stored size, so their <img> would reserve no space and shift the page (CLS). Read it
     * from the file once and keep it; saved quietly so a page view never empties the page cache.
     */
    public function ensureSize(): void
    {
        if (($this->width && $this->height) || ! $this->isImage()) {
            return;
        }
        $disk = Storage::disk(MediaStore::DISK);
        if (! $disk->exists($this->path) || ! is_array($info = @getimagesize($disk->path($this->path)))) {
            return;
        }
        $this->forceFill(['width' => $info[0], 'height' => $info[1]])->saveQuietly();
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
