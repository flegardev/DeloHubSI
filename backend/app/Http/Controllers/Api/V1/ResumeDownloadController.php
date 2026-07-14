<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Resume;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResumeDownloadController extends Controller
{
    public function __invoke(Resume $resume): StreamedResponse
    {
        abort_unless($resume->isAvailable(), 404);
        abort_unless(Storage::disk($resume->disk)->exists($resume->path), 404);

        return Storage::disk($resume->disk)->download(
            $resume->path,
            $resume->original_filename,
            [
                'Content-Type' => $resume->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }
}
