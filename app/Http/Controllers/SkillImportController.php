<?php

namespace App\Http\Controllers;

use App\Skills\SkillDownload;
use App\Skills\SkillImport;
use App\Skills\UnreadableSkill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SkillImportController extends Controller
{
    /** Isinya dikembalikan untuk diperiksa pengguna. Yang disimpan adalah yang dikirim lagi lewat tombol Simpan. */
    public function preview(Request $request): JsonResponse
    {
        $limit = (int) config('chat.skills.max_import_kilobytes');
        $request->validate([
            'file' => ['bail', 'required_without:text', 'file', "max:{$limit}"],
            'text' => ['nullable', 'string', 'max:200000'],
        ], [
            'file.required_without' => 'Pilih berkas atau tempel isinya dulu.',
            'file.max' => 'Berkas maksimal '.intdiv($limit, 1024).' MB.',
            'file.*' => 'Berkasnya gagal diunggah. Coba lagi.',
            'text.max' => 'Tulisannya terlalu panjang.',
        ]);
        $file = $request->file('file');

        try {
            return response()->json(['skills' => $file === null
                ? SkillImport::fromText($request->string('text')->toString())
                : SkillImport::fromFile($file->getRealPath(), $file->getClientOriginalName())]);
        } catch (UnreadableSkill $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
    }

    /** Ambil skill dari GitHub untuk diperiksa. Kalau ada beberapa, pengguna memilih salah satunya dulu. */
    public function download(Request $request): JsonResponse
    {
        $url = $request->validate(['url' => ['required', 'string', 'max:2000']], ['url.*' => 'Tempel tautan GitHub-nya dulu.'])['url'];

        try {
            return response()->json(SkillDownload::from($url));
        } catch (UnreadableSkill $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }
    }
}
