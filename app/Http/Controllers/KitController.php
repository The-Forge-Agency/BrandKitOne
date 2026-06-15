<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class KitController extends Controller
{
    /**
     * Télécharge le ZIP final du brand kit.
     */
    public function download(Generation $generation): BinaryFileResponse
    {
        $path = $generation->storageDir().'/'.$generation->zip_filename;
        abort_unless(is_file($path), 410, 'Ce kit a expiré. Régénère ton logo.');

        return response()->download($path, $generation->zip_filename);
    }

    /**
     * Sert un asset généré (favicon ou social image) pour la preview.
     */
    public function preview(Generation $generation, string $category, string $file): BinaryFileResponse
    {
        abort_unless(in_array($category, ['favicons', 'social', 'mockups'], true), 404);
        abort_if(basename($file) !== $file, 404);

        $path = $generation->storageDir()."/{$category}/{$file}";
        abort_unless(is_file($path), 404);

        $mime = str_ends_with($file, '.ico') ? 'image/x-icon' : 'image/png';

        return response()->file($path, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
