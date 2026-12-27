<?php

namespace App\Http\Controllers;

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
}
