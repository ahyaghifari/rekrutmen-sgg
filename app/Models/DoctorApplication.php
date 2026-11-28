<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorApplication extends Model
{
    protected $fillable = ['user_id', 'jenis', 'company_id', 'unit_minat', 'status', 'data', 'files'];

    // wawancara_*, tmt, dan selesai_at diisi HRIS; di portal ini hanya dibaca.
    protected $casts = ['data' => 'array', 'files' => 'array', 'wawancara_tanggal' => 'date', 'tmt' => 'date', 'selesai_at' => 'datetime'];

    public const STATUS = ['baru' => 'Lamaran diterima', 'ditolak' => 'Tidak Dilanjutkan'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status] ?? ucfirst($this->status);
    }

    /** Sudah lulus kredensial (status diubah HRIS): rekening & NPWP mulai ditampilkan. */
    public function lulusKredensial(): bool
    {
        return in_array($this->status, ['pemberkasan', 'selesai'], true);
    }

    /** Rekening & NPWP hanya bisa diisi selama Pemberkasan; HRIS menyalin berkas saat lamaran diselesaikan. */
    public function bisaIsiRekening(): bool
    {
        return $this->status === 'pemberkasan';
    }

    /**
     * Lamaran sudah ditutup (selesai atau tidak dilanjutkan): tidak ada yang bisa diubah. Pada yang selesai, berkas
     * sudah disalin ke data dokter sehingga unggahan baru tidak akan ikut.
     */
    public function terkunci(): bool
    {
        return in_array($this->status, ['selesai', 'ditolak'], true);
    }
}
