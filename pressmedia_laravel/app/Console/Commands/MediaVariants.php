<?php

namespace App\Console\Commands;

use App\Models\Media;
use App\Support\ImageVariants;
use Illuminate\Console\Command;

/**
 * Builds the responsive WebP variants (ImageVariants::WIDTHS) of images already in the media library: imported covers
 * only came as -420/-860/-1280, and uploads made before variants existed have none. Idempotent: it creates what is
 * missing and nothing else; --recompress also re-encodes derived variants that shrink by at least 8 %.
 */
class MediaVariants extends Command
{
    protected $signature = 'media:variants {--dry-run : list what would be written, change nothing} {--recompress : re-encode existing derived variants when smaller} {--id= : only this media id}';

    protected $description = 'Generate the missing responsive WebP variants of the media library';

    public function handle(): int
    {
        if (! function_exists('imagewebp')) {
            $this->error('PHP GD without WebP support: nothing can be generated.');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $query = Media::query()->where('mime', 'image/webp')->orderBy('id');
        if ($id = $this->option('id')) {
            $query->whereKey((int) $id);
        }

        [$images, $files, $saved, $written, $missing] = [0, 0, 0, 0, 0];
        $query->each(function (Media $m) use ($dry, &$images, &$files, &$saved, &$written, &$missing) {
            if (! ImageVariants::available($m->path)) {
                $missing++;
                $this->warn("missing file: {$m->path} (media #{$m->id})");

                return;
            }
            $actions = ImageVariants::generate($m->path, $dry, (bool) $this->option('recompress'));
            if ($actions) {
                $images++;
            }
            foreach ($actions as $a) {
                $files++;
                $saved += $a['saved'];
                $written += $a['bytes'];
                $this->line(($dry ? '[dry-run] ' : '').$a['action'].' '.$a['path']);
            }
        });

        $this->info(sprintf('%s%d image(s), %d file(s)%s%s.', $dry ? 'Would change: ' : 'Done: ', $images, $files,
            $dry ? '' : sprintf(', %.1f MiB written', $written / 1048576),
            $saved ? sprintf(', %.1f KiB saved by recompression', $saved / 1024) : ''));
        if ($missing) {
            $this->warn("$missing media row(s) point to a file that is not on this disk (nothing to do for them).");
        }

        return self::SUCCESS;
    }
}
