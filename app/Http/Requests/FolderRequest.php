<?php

namespace App\Http\Requests;

use App\Files\ProtectedPlaces;
use App\Files\WindowsPath;
use App\Models\Folder;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FolderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $path = trim((string) $this->input('path'));

        $this->merge([
            'name' => trim((string) $this->input('name')),
            // Alamat disimpan dalam bentuk aslinya, supaya tautan dan perbedaan huruf besar tidak membuatnya terdaftar dua kali.
            'path' => $path === '' ? '' : (realpath($path) ?: WindowsPath::normalize($path)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $folder = $this->route('folder');

        return [
            'name' => ['required', 'string', 'max:60', $this->usableName(...), $this->unusedName(...)],
            'path' => ['required', 'string', 'max:1000', Rule::unique(Folder::class)->ignore($folder), $this->usablePath(...)],
            'can_write' => ['required', 'boolean'],
            'local_only' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Beri nama folder ini.',
            'name.max' => 'Nama maksimal :max huruf.',
            'path.required' => 'Pilih foldernya terlebih dahulu.',
            'path.unique' => 'Folder ini sudah terdaftar.',
            'can_write.required' => 'Pilih apakah isinya boleh diubah.',
            'local_only.required' => 'Pilih siapa yang boleh memakai folder ini.',
        ];
    }

    private function usableName(string $attribute, string $name, Closure $fail): void
    {
        if (! WindowsPath::isValidName($name)) {
            $fail('Nama tidak boleh memuat garis miring atau tanda khusus.');
        }
    }

    /** Model menulis nama tanpa memperhatikan huruf besar, jadi "unduhan" dan "Unduhan" dianggap sama. */
    private function unusedName(string $attribute, string $name, Closure $fail): void
    {
        if (Folder::query()->get()->except($this->route('folder')?->id)->contains(fn (Folder $folder): bool => mb_strtolower($folder->name) === mb_strtolower($name))) {
            $fail('Nama ini sudah dipakai folder lain.');
        }
    }

    private function usablePath(string $attribute, string $path, Closure $fail): void
    {
        $home = getenv('USERPROFILE');
        $systemDrive = substr((string) (getenv('SystemRoot') ?: 'C:\Windows'), 0, 3);

        if (! is_dir($path)) {
            $fail('Folder ini tidak ditemukan.');
        } elseif (app(ProtectedPlaces::class)->covers($path)) {
            $fail('Folder ini dilindungi dan tidak bisa didaftarkan.');
        } elseif (WindowsPath::same($path, $systemDrive) || ($home && WindowsPath::isInside($home, $path))) {
            $fail('Folder ini terlalu luas. Pilih folder yang lebih khusus di dalamnya.');
        }
    }
}
