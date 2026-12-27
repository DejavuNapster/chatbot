<?php

namespace App\Http\Controllers;

use App\Backup\BackupFolder;
use App\Backup\BackupMaker;
use App\Backup\BackupOpener;
use App\Backup\BackupProblem;
use App\Backup\Restorer;
use App\Http\Requests\BackupRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class BackupController extends Controller
{
    public function index(BackupFolder $folders): Response
    {
        $folders->cleanUp();
        $previous = $folders->previous();

        return Inertia::render('Panel/Backup', [
            'maxBytes' => (int) config('chat.backup.max_kilobytes') * 1024,
            'previous' => $previous === null ? null : [
                'made_at' => Date::createFromTimestamp(filemtime($previous.'/'.BackupFolder::DATABASE))->toIso8601String(),
                'size' => $folders->sizeOf($previous),
            ],
        ]);
    }

    public function store(BackupRequest $request, BackupMaker $maker): JsonResponse
    {
        $this->finishEvenIfClosed();
        $id = $this->orExplain('password', fn (): string => $maker->make($request->string('password')->toString()));

        return response()->json(['url' => route('panel.backup.download', $id, absolute: false)]);
    }

    public function download(string $id, BackupFolder $folders): BinaryFileResponse
    {
        $file = $folders->find($id).'/'.BackupMaker::FILE;
        abort_unless(is_file($file), 404);

        return response()->download($file, 'Chatbot-'.now()->format('Y-m-d').'.chatbot', ['Content-Type' => 'application/octet-stream'])->deleteFileAfterSend();
    }

    /** Isinya diperiksa dan ditampilkan dulu. Yang mengganti data adalah tombol Pulihkan. */
    public function preview(BackupRequest $request, BackupOpener $opener): JsonResponse
    {
        $this->finishEvenIfClosed();

        return response()->json($this->orExplain('file', fn (): array => $opener->open($request->file('file')->getRealPath(), $request->string('password')->toString())));
    }

    public function restore(string $id, Restorer $restorer): RedirectResponse
    {
        return $this->change(fn () => $restorer->restore($id), 'Data dari cadangan sudah dipulihkan. Data sebelumnya masih disimpan di bawah.');
    }

    public function revert(Restorer $restorer): RedirectResponse
    {
        return $this->change(fn () => $restorer->revert(), 'Data sebelumnya sudah dikembalikan.');
    }

    public function destroy(Restorer $restorer): RedirectResponse
    {
        return $this->change(fn () => $restorer->forgetPrevious(), 'Data sebelumnya dihapus.');
    }

    private function change(callable $work, string $notice): RedirectResponse
    {
        $this->finishEvenIfClosed();

        try {
            $work();
        } catch (BackupProblem $problem) {
            return to_route('panel.backup')->with('problem', $problem->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return to_route('panel.backup')->with('problem', 'Pemulihan gagal, dan data Anda tetap seperti semula. Rinciannya ada di log.');
        }

        return to_route('panel.backup')->with('notice', $notice);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function orExplain(string $field, callable $work): mixed
    {
        try {
            return $work();
        } catch (BackupProblem $problem) {
            throw ValidationException::withMessages([$field => $problem->getMessage()]);
        }
    }
}
