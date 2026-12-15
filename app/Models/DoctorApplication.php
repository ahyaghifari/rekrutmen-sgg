<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorApplication extends Model
{
    protected $fillable = ['user_id', 'jenis', 'company_id', 'unit_minat', 'status', 'data', 'files'];

    // wawancara_*, tmt, dan selesai_at diisi HRIS; di portal ini hanya dibaca.
    protected $casts = ['data' => 'array', 'files' => 'array', 'wawancara_tanggal' => 'date', 'tmt' => 'date', 'selesai_at' => 'datetime',
        // Tes online dokter umum (ditulis lewat DokterTesService / DokterTesController).
        'seleksi' => 'array', 'tes_mulai_at' => 'datetime', 'tes_deadline_at' => 'datetime', 'tes_selesai_at' => 'datetime'];

    public const STATUS = ['baru' => 'Lamaran diterima', 'tinjau_tes' => 'Hasil Tes Ditinjau', 'tinjau_wawancara' => 'Hasil Wawancara Ditinjau', 'ditolak' => 'Tidak Dilanjutkan'];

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

    /**
     * Jadwal kredensial pelamar dari DB `doctor` HRIS (hanya baca): sesi pada undangan pelamar yang aktif, atau sesi milik
     * pelamar bila undangannya belum dibuat. Null = belum dijadwalkan, atau DB doctor tidak bisa dibaca (dicatat di log).
     */
    public function jadwalKredensial(): ?object
    {
        try {
            $db = \Illuminate\Support\Facades\DB::connection('doctor');
            $sesi = fn () => $db->table('credentialing_sessions as s')->whereNull('s.deleted_at')->whereNull('s.dibatalkan_at')
                ->select('s.tanggal_pelaksanaan', 's.jam_mulai', 's.jam_selesai', 's.tempat');

            return $sesi()->join('credentialing_invitations as u', 'u.credentialing_session_id', '=', 's.id')
                ->where('u.doctor_application_id', $this->id)->where('u.penerima_tipe', 'pelamar')
                ->whereNull('u.dibatalkan_at')->whereNull('u.deleted_at')->orderByDesc('u.created_at')->first()
                ?? $sesi()->where('s.doctor_application_id', $this->id)->orderByDesc('s.tanggal_pelaksanaan')->first();
        } catch (\Illuminate\Database\QueryException $e) {
            report($e); // jadwal bukan alasan untuk menggagalkan halaman riwayat

            return null;
        }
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

    /** Dokter sudah dinyatakan lolos (Diterima dst.): baru sekarang KTP, ijazah, dan berkas lanjutan lain wajib/bisa diunggah. */
    public function berkasLanjutanTerbuka(): bool
    {
        return in_array($this->status, ['diterima', 'kredensial', 'pemberkasan', 'selesai'], true);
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
