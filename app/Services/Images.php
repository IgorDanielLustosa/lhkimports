<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Images
{
    public const RULES = ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=200,min_height=200,max_width=5000,max_height=5000'];

    private const MAX_SIDE = 1600;

    /** Redesenha a imagem: descarta metadados e qualquer conteúdo escondido no arquivo original. */
    public function store(UploadedFile $file): string
    {
        $source = @imagecreatefromstring($file->getContent());

        if ($source === false) {
            throw ValidationException::withMessages(['image' => 'Não foi possível ler esta imagem.']);
        }

        $scale = min(1, self::MAX_SIDE / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $target = imagecreatetruecolor($width, $height);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        ob_start();
        imagewebp($target, null, 82);
        $path = 'fotos/'.Str::random(40).'.webp';
        Storage::disk('public')->put($path, ob_get_clean());

        return $path;
    }
}
