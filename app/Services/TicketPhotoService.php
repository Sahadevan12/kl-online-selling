<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Draw;
use App\Models\Ticket;
use App\Models\TicketPhoto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Photos of the real paper tickets, taken once at stock entry. The customer
 * link shows them next to the numbers, so staff no longer photograph the
 * remaining tickets again for every customer: a sold ticket simply drops off
 * the list together with its photo.
 *
 * Files live in public/uploads/tickets/{draw} (shared hosting has no
 * storage:link), are shrunk to 1600 px, watermarked with the shop name and
 * deleted a few days after the draw.
 */
class TicketPhotoService
{
    public const MAX_SIDE = 1600;

    /** Days after the draw date before photos are deleted. */
    public const KEEP_DAYS = 3;

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly SettingsService $settings,
    ) {}

    /**
     * Save a photo and link it to the tickets of $number (only $series when
     * given). Replaces any earlier photo of those tickets.
     *
     * @param  list<string>  $series
     */
    public function attach(Draw $draw, string $sourcePath, string $number, array $series, User $user): TicketPhoto
    {
        if (! preg_match('/^\d{6}$/', $number)) {
            throw new BusinessRuleException('Enter the 6-digit ticket number shown in the photo.');
        }

        $tickets = Ticket::query()
            ->where('draw_id', $draw->id)
            ->where('number', $number)
            ->when($series !== [], fn ($q) => $q->whereIn('series', $series))
            ->whereNotIn('status', [TicketStatus::Sold->value, TicketStatus::Unsold->value, TicketStatus::Damaged->value])
            ->get(['id', 'photo_id']);

        if ($tickets->isEmpty()) {
            throw new BusinessRuleException("No ticket {$number} is in stock for this draw. Add the stock first, then the photo.");
        }

        $path = $this->store($sourcePath, $draw->id);

        return DB::transaction(function () use ($draw, $number, $tickets, $path, $user) {
            $photo = TicketPhoto::create([
                'draw_id' => $draw->id,
                'number' => $number,
                'path' => $path,
                'uploaded_by' => $user->id,
            ]);

            $oldIds = $tickets->pluck('photo_id')->filter()->unique()->values();
            Ticket::query()->whereKey($tickets->pluck('id'))->update(['photo_id' => $photo->id]);

            // Old photos nobody points at any more.
            TicketPhoto::query()->whereKey($oldIds)->whereDoesntHave('tickets')->get()->each(fn (TicketPhoto $old) => $this->deleteFile($old) && $old->delete());

            $this->logger->log('stock.photo_added', $draw, ['number' => $number, 'tickets' => $tickets->count()], $user);

            return $photo;
        });
    }

    public function remove(TicketPhoto $photo, User $user): void
    {
        $this->deleteFile($photo);
        $photo->delete(); // tickets.photo_id is set to null by the foreign key
        $this->logger->log('stock.photo_removed', $photo->draw, ['number' => $photo->number], $user);
    }

    /** Delete photos of draws held more than KEEP_DAYS ago. */
    public function prune(): int
    {
        $count = 0;

        TicketPhoto::query()
            ->whereHas('draw', fn ($q) => $q->whereDate('draw_date', '<', now()->subDays(self::KEEP_DAYS)->toDateString()))
            ->chunkById(200, function ($photos) use (&$count) {
                foreach ($photos as $photo) {
                    $this->deleteFile($photo);
                    $photo->delete();
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Photo URLs for the numbers on one page of the customer link.
     *
     * @param  list<string>  $numbers
     * @return array{sets: array<string, string>, singles: array<string, string>}
     *                                                                             sets: number => url, singles: "SERIES|NUMBER" => url
     */
    public function urlsFor(Draw $draw, array $numbers): array
    {
        $sets = [];
        $singles = [];

        if ($numbers === []) {
            return compact('sets', 'singles');
        }

        Ticket::query()
            ->where('draw_id', $draw->id)
            ->whereIn('number', $numbers)
            ->whereNotNull('photo_id')
            ->with('photo:id,path,updated_at')
            ->get(['series', 'number', 'photo_id'])
            ->each(function (Ticket $t) use (&$sets, &$singles) {
                if ($t->photo) {
                    $singles[$t->series.'|'.$t->number] = $t->photo->url();
                    $sets[$t->number] ??= $t->photo->url();
                }
            });

        return compact('sets', 'singles');
    }

    /** Resize, watermark and save; returns the path relative to public/. */
    private function store(string $sourcePath, int $drawId): string
    {
        $data = @file_get_contents($sourcePath);
        $image = $data !== false ? @imagecreatefromstring($data) : false;
        if (! $image) {
            throw new BusinessRuleException('That file is not a photo we can read. Use a JPG, PNG or WebP photo.');
        }

        $image = $this->orient($image, $sourcePath);
        $image = $this->shrink($image);
        $this->watermark($image);

        $dir = 'uploads/tickets/'.$drawId;
        if (! is_dir(public_path($dir))) {
            mkdir(public_path($dir), 0755, true);
        }

        $webp = function_exists('imagewebp');
        $path = $dir.'/'.Str::lower(Str::random(24)).($webp ? '.webp' : '.jpg');
        $webp ? imagewebp($image, public_path($path), 78) : imagejpeg($image, public_path($path), 82);
        imagedestroy($image);

        return $path;
    }

    /** Phone cameras store rotation in EXIF; apply it. */
    private function orient(\GdImage $image, string $sourcePath): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($sourcePath);
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }

    private function shrink(\GdImage $image): \GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        if ($scale >= 1) {
            return $image;
        }

        $nw = (int) round($w * $scale);
        $nh = (int) round($h * $scale);
        $out = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($image);

        return $out;
    }

    /** Dark strip along the bottom with the shop name, so the photo can't be passed off by others. */
    private function watermark(\GdImage $image): void
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $stripH = max(24, (int) round($h * 0.065));

        imagealphablending($image, true);
        imagefilledrectangle($image, 0, $h - $stripH, $w, $h, imagecolorallocatealpha($image, 30, 16, 60, 35));

        $name = preg_replace('/[^\x20-\x7E]/', '', (string) $this->settings->get('shop_name')) ?: 'Lottery shop';
        $text = $name.' - Pay & collect at shop - '.now()->format('d M Y');

        // Built-in GD font (no TTF on shared hosting), drawn small then scaled up.
        $font = 5;
        $tw = imagefontwidth($font) * strlen($text);
        $th = imagefontheight($font);
        $tmp = imagecreatetruecolor($tw, $th);
        imagesavealpha($tmp, true);
        imagefill($tmp, 0, 0, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
        imagestring($tmp, $font, 0, 0, $text, imagecolorallocate($tmp, 255, 255, 255));

        $targetH = (int) round($stripH * 0.6);
        $targetW = (int) round($tw * $targetH / $th);
        if ($targetW > $w * 0.94) {
            $targetW = (int) round($w * 0.94);
            $targetH = (int) round($th * $targetW / $tw);
        }
        imagecopyresampled($image, $tmp, (int) (($w - $targetW) / 2), $h - $stripH + (int) (($stripH - $targetH) / 2), 0, 0, $targetW, $targetH, $tw, $th);
        imagedestroy($tmp);
    }

    private function deleteFile(TicketPhoto $photo): bool
    {
        $file = public_path($photo->path);
        if (str_starts_with($photo->path, 'uploads/tickets/') && is_file($file)) {
            @unlink($file);
        }

        return true;
    }
}
