<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorApplication extends Model
{
    protected $fillable = ['user_id', 'jenis', 'company_id', 'unit_minat', 'status', 'data', 'files'];

    // wawancara_*, tmt, dan selesai_at diisi HRIS; di portal ini hanya dibaca.
    protected $casts = ['data' => 'array', 'files' => 'array', 'wawancara_tanggal' => 'date', 'tmt' => 'date', 'selesai_at' => 'datetime'];

    public const STATUS = ['baru' => 'Lamaran diterima', 'ditolak' => 'Tidak Dilanjutkan'];

    /** Status yang menutup lamaran; selain ini dianggap masih berjalan. */
    public const TUTUP = ['selesai', 'ditolak'];

    /** Lamaran yang masih berjalan: satu akun hanya boleh punya satu (di rumah sakit mana pun). */
    public function scopeBerjalan(Builder $query): Builder
    {
        return $query->whereNotIn('status', self::TUTUP);
    }

    /**
     * Lamaran milik akun: yang diminta lewat `?lamaran=id`, tanpa itu yang terbaru. ID milik orang lain = 404.
     */
    public static function milik(int $userId, mixed $id = null): ?self
    {
        $query = self::where('user_id', $userId)->latest('id');

        return filled($id) ? $query->whereKey((int) $id)->firstOrFail() : $query->first();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** RKK versi yang berlaku; null bila belum diterbitkan rumah sakit. */
    public function rkkAktif(): ?DoctorApplicationRkk
    {
        return DoctorApplicationRkk::where('doctor_application_id', $this->id)->where('status', '!=', 'diganti')
            ->orderByDesc('versi')->first();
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
        return in_array($this->status, self::TUTUP, true);
    }
}
