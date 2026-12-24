<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Uploads\UnreadableDocument;
use App\Uploads\UploadStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UploadController extends Controller
{
    public function store(Request $request, UploadStore $store): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:'.implode(',', UploadStore::EXTENSIONS), 'max:'.config('chat.uploads.max_kilobytes')],
        ], [
            'file.required' => 'Pilih file terlebih dahulu.',
            'file.uploaded' => 'File gagal diunggah.',
            'file.extensions' => 'Jenis file ini belum didukung.',
            'file.max' => 'Ukuran file melebihi '.intdiv((int) config('chat.uploads.max_kilobytes'), 1024).' MB.',
        ]);

        // PDF besar bisa butuh lebih dari 30 detik.
        set_time_limit(180);

        try {
            return response()->json($store->store($request->file('file'))->summary(), 201);
        } catch (UnreadableDocument $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
    }

    public function show(Upload $upload): StreamedResponse
    {
        abort_unless(Storage::disk(Upload::DISK)->exists($upload->path), 404);

        return Storage::disk(Upload::DISK)->response($upload->path, $upload->original_name, [
            'Content-Type' => $upload->isImage() ? $upload->mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ], $upload->isImage() ? 'inline' : 'attachment');
    }
}
