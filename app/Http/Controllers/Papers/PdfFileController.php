<?php

namespace App\Http\Controllers\Papers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * PDFs made in the browser, handed back as real files. Phones (Android, iPhone) cannot save a PDF that
 * exists only inside the page (a blob: address): it did not download, and sharing it sent the blob:
 * address instead of the file. So the page sends the finished PDF here once and then opens its address:
 * a normal download with the file's name, which saves and shares as a PDF file.
 *
 * A file is kept for its maker only and removed after an hour.
 */
class PdfFileController extends Controller
{
    private const KEEP_MINUTES = 60;

    public function store(Request $request): JsonResponse
    {
        $bytes = $request->getContent();
        abort_unless(strlen($bytes) > 100 && str_starts_with($bytes, '%PDF-'), 422, 'Not a PDF.');

        $folder = $this->folder();
        // tidy up: files older than an hour
        foreach (File::files($folder) as $old) {
            if ($old->getMTime() < time() - self::KEEP_MINUTES * 60) {
                File::delete($old->getPathname());
            }
        }

        $name = $this->fileName((string) $request->header('X-File-Name', 'paper.pdf'));
        $token = Str::random(40);
        File::put($folder.'/'.$token.'.pdf', $bytes);
        File::put($folder.'/'.$token.'.json', json_encode(['user' => $request->user()->id, 'name' => $name]));

        return response()->json(['url' => route('papers.pdf.file', ['token' => $token, 'name' => $name])]);
    }

    public function show(Request $request): BinaryFileResponse
    {
        $token = (string) $request->route('token');
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $token), 404);
        $file = $this->folder().'/'.$token.'.pdf';
        $meta = json_decode((string) @file_get_contents($this->folder().'/'.$token.'.json'), true);
        abort_unless(is_file($file) && is_array($meta) && (int) $meta['user'] === (int) $request->user()->id, 404);

        return response()->download($file, $meta['name'], [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function folder(): string
    {
        $folder = storage_path('app/private/pdf-out');
        File::ensureDirectoryExists($folder);

        return $folder;
    }

    /** A safe file name ending in .pdf: letters of any language, digits, spaces, dot, dash, underscore. */
    private function fileName(string $name): string
    {
        $name = rawurldecode($name);
        $name = preg_replace('/\.pdf$/i', '', $name);
        $name = trim(preg_replace('/[^\p{L}\p{N} ._-]+/u', '-', $name) ?? '', ' .-') ?: 'paper';

        return Str::limit($name, 80, '').'.pdf';
    }
}
