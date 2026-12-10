<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Photos of animals the trust has helped, shown beneath the donation form.
 *
 * They are plain files in public/images/rescues, newest first, so the team adds
 * one by copying it there — no admin screen or database row to keep in step.
 * The caption is the file name: "monkey-wire-rescue.jpg" reads "Monkey wire
 * rescue". With no files the carousel simply does not render.
 */
class RescueGallery
{
    public const DIRECTORY = 'images/rescues';

    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'avif'];

    /** @return array<int, array{url: string, caption: string}> */
    public static function recent(int $limit = 12): array
    {
        $directory = public_path(self::DIRECTORY);

        if (! is_dir($directory)) {
            return [];
        }

        $files = collect(scandir($directory) ?: [])
            ->filter(fn (string $file) => in_array(
                strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::EXTENSIONS, true))
            ->sortByDesc(fn (string $file) => filemtime($directory.'/'.$file))
            ->take($limit);

        return $files->map(fn (string $file) => [
            'url' => asset(self::DIRECTORY.'/'.rawurlencode($file)),
            'caption' => Str::of(pathinfo($file, PATHINFO_FILENAME))
                ->replaceMatches('/[-_]+/', ' ')->trim()->ucfirst()->toString(),
        ])->values()->all();
    }
}
