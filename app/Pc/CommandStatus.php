<?php

namespace App\Pc;

enum CommandStatus: string
{
    /** Menunggu keputusan pengguna. */
    case Pending = 'pending';
    case Running = 'running';

    /** Pengguna menekan Stop, dan prosesnya sedang dihentikan. */
    case Stopping = 'stopping';

    /** Selesai sendiri, berhasil ataupun tidak. */
    case Finished = 'finished';
    case Stopped = 'stopped';
    case TimedOut = 'timed_out';

    /** Hasilnya terlalu banyak. */
    case Overflowed = 'overflowed';

    /** Terhenti karena aplikasi atau PC mati. */
    case Interrupted = 'interrupted';

    /** Tidak bisa dimulai. */
    case Failed = 'failed';

    /** Pengguna menekan Jangan. */
    case Declined = 'declined';

    /** Gugur karena pesan baru, Stop, atau jawaban yang gagal. */
    case Cancelled = 'cancelled';

    public function isRunning(): bool
    {
        return $this === self::Running || $this === self::Stopping;
    }

    /** Sudah berakhir setelah disetujui, jadi ada hasil yang bisa dilaporkan. */
    public function hasEnded(): bool
    {
        return in_array($this, self::ended(), true);
    }

    /**
     * @return list<self>
     */
    public static function ended(): array
    {
        return [self::Finished, self::Stopped, self::TimedOut, self::Overflowed, self::Interrupted, self::Failed];
    }
}
