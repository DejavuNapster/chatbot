<?php

namespace App\Files;

use App\Models\FilePlan;
use App\Models\FilePlanItem;
use Illuminate\Support\Collection;

/**
 * Menjalankan rencana yang disetujui pengguna, dan mengurungkannya. Hasil setiap langkah langsung dicatat.
 */
class PlanRunner
{
    public function __construct(
        private readonly FileChanger $changer,
        private readonly RecycleBin $bin,
        private readonly TextBackups $backups,
        private readonly PlanLock $lock,
    ) {}

    /**
     * @param  list<int>  $chosen  item yang dicentang pengguna
     * @return bool salah kalau rencana ini sudah diputuskan, misalnya karena tombolnya ditekan dua kali
     */
    public function run(FilePlan $plan, array $chosen): bool
    {
        return $this->lock->during(fn (): bool => $this->apply($plan, $chosen));
    }

    /** Jalankan seluruh rencana tanpa bertanya. Pemeriksaan setiap langkahnya sama. */
    public function runAll(FilePlan $plan): void
    {
        $this->run($plan, $plan->items->modelKeys());
        $plan->load('items');
    }

    /**
     * @return bool salah kalau rencana ini tidak sedang dalam keadaan sudah dijalankan
     */
    public function undo(FilePlan $plan): bool
    {
        return $this->lock->during(fn (): bool => $this->revert($plan));
    }

    /**
     * Rencana yang terhenti karena aplikasi atau PC mati dianggap sudah dijalankan sebagian, supaya bisa diurungkan.
     */
    public function recover(string $conversationId): void
    {
        $stuck = FilePlan::query()->where('conversation_id', $conversationId)->where('status', PlanStatus::Running);

        if (! $stuck->exists()) {
            return;
        }

        $this->lock->during(function () use ($stuck): void {
            foreach ($stuck->get() as $plan) {
                $plan->items()->where('status', PlanItemStatus::Pending)
                    ->update(['status' => PlanItemStatus::Failed, 'note' => 'terhenti di tengah jalan, jadi periksa filenya']);
                $plan->update(['status' => PlanStatus::Applied]);
            }
        }, waits: false);
    }

    /**
     * @param  list<int>  $chosen
     */
    private function apply(FilePlan $plan, array $chosen): bool
    {
        if (! $this->claim($plan, PlanStatus::Pending)) {
            return false;
        }

        $this->backups->purgeOld();

        $access = FolderAccess::forModel($plan->is_local);
        [$deletions, $others] = $plan->items->where('status', PlanItemStatus::Pending)
            ->partition(fn (FilePlanItem $item): bool => $item->action === FileAction::Delete);

        foreach ($others as $item) {
            $this->attempt($item, $chosen, fn () => $item->update(['status' => PlanItemStatus::Done, 'undo' => $this->changer->apply($access, $item)]));
        }

        // Penghapusan dikerjakan terakhir, karena sebagian file mungkin baru dipindahkan keluar dari folder yang dihapus.
        $this->delete($access, $deletions, $chosen);

        return $plan->update(['status' => PlanStatus::Applied]);
    }

    private function revert(FilePlan $plan): bool
    {
        // Rencana dari cadangan tidak membawa alamat aslinya, karena dibuat untuk PC lain.
        if ($plan->items->whereNotNull('undo')->isEmpty() || ! $this->claim($plan, PlanStatus::Applied)) {
            return false;
        }

        [$deletions, $others] = $plan->items->where('status', PlanItemStatus::Done)
            ->partition(fn (FilePlanItem $item): bool => $item->action === FileAction::Delete);
        $created = $folders = [];

        foreach ([...$deletions->reverse(), ...$others->reverse()] as $item) {
            try {
                $folders = [...$folders, ...$item->undo['folders'] ?? []];
                $leftover = $this->changer->revert($this->bin, $item);

                if ($leftover === null) {
                    $item->update(['status' => PlanItemStatus::Undone, 'note' => null]);
                } else {
                    $created[$leftover['path']] = [$item, $leftover];
                }
            } catch (ItemProblem $problem) {
                $item->update(['note' => $problem->getMessage()]);
            }
        }

        foreach ($this->bin->recycle(array_values(array_column($created, 1))) as $path => ['problem' => $problem]) {
            $created[$path][0]->update($problem === null ? ['status' => PlanItemStatus::Undone, 'note' => null] : ['note' => $problem]);
        }

        $this->changer->removeFolders($folders);
        $this->keepFoldersInUse($others);

        return $plan->update(['status' => PlanStatus::Undone]);
    }

    /**
     * @param  Collection<int, FilePlanItem>  $deletions
     * @param  list<int>  $chosen
     */
    private function delete(FolderAccess $access, Collection $deletions, array $chosen): void
    {
        $requests = [];

        foreach ($deletions as $item) {
            $this->attempt($item, $chosen, function () use ($access, $item, &$requests): void {
                $requests[$item->id] = $this->changer->prepareDelete($access, $item);
            });
        }

        $outcomes = $this->bin->recycle(array_values($requests));

        foreach ($requests as $id => ['path' => $path]) {
            ['bin' => $bin, 'problem' => $problem] = $outcomes[$path];

            $deletions->firstWhere('id', $id)->update($problem === null
                ? ['status' => PlanItemStatus::Done, 'undo' => ['from' => $path, 'bin' => $bin]]
                : ['status' => PlanItemStatus::Failed, 'note' => $problem]);
        }
    }

    /**
     * @param  list<int>  $chosen
     * @param  callable(): mixed  $change
     */
    private function attempt(FilePlanItem $item, array $chosen, callable $change): void
    {
        if (! in_array($item->id, $chosen, true)) {
            $item->update(['status' => PlanItemStatus::Skipped, 'note' => FilePlanItem::NOT_CHOSEN]);

            return;
        }

        try {
            $change();
        } catch (ItemProblem $problem) {
            $item->update(['status' => $problem->status, 'note' => $problem->getMessage()]);
        }
    }

    /**
     * Folder buatan rencana yang sudah diisi hal lain tidak dihapus.
     *
     * @param  Collection<int, FilePlanItem>  $items
     */
    private function keepFoldersInUse(Collection $items): void
    {
        foreach ($items->where('action', FileAction::MakeFolder)->filter(fn (FilePlanItem $item): bool => is_dir($item->undo['to'])) as $item) {
            $item->update(['status' => PlanItemStatus::Done, 'note' => 'sudah berisi hal lain']);
        }
    }

    /** Hanya satu permintaan yang bisa mengambil rencana ini. */
    private function claim(FilePlan $plan, PlanStatus $from): bool
    {
        $isClaimed = FilePlan::query()->whereKey($plan->id)->where('status', $from)->update(['status' => PlanStatus::Running]) === 1;
        $plan->refresh();

        return $isClaimed;
    }
}
