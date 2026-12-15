<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\DoctorApplication;
use App\Models\User;
use App\Support\DokterForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DokterPortalController extends Controller
{
    private const FILE = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];

    public function index()
    {
        $banners = collect(glob(public_path('banner-dokter/banner-*.{jpg,jpeg,png,webp}'), GLOB_BRACE))
            ->map(fn ($p) => asset('banner-dokter/'.basename($p)))->values();
        $hospitals = $this->hospitals();

        return view('dokter.index', [
            'banners'     => $banners,
            'umumOpen'    => $hospitals->where('dokter_umum_open', true)->count(),
            'hospitals'   => $hospitals->count(),
            'hospitalList' => $hospitals,
            'application' => $this->application(),
        ]);
    }

    /** Pesan saat akun masih punya lamaran berjalan. */
    private const MASIH_BERJALAN = 'Anda masih punya lamaran yang sedang berjalan. Lamaran baru bisa dikirim setelah lamaran itu ditutup.';

    // Akun boleh melamar berkali-kali, tetapi hanya satu lamaran berjalan di seluruh rumah sakit.
    public function lamar(Request $request)
    {
        if (auth()->check() && DoctorApplication::berjalan()->where('user_id', auth()->id())->exists()) {
            return redirect()->route('dokter.riwayat')->with('status', self::MASIH_BERJALAN);
        }

        $hospitals = $this->hospitals();

        return view('dokter.lamar', [
            'jenis'     => $request->query('jenis') === 'spesialis' ? 'spesialis' : 'umum',
            'umumOpen'  => $hospitals->where('dokter_umum_open', true)->values(),
            'hospitals' => $hospitals,
            'daftarSpesialis' => $this->daftarSpesialis(),
        ]);
    }

    /**
     * Pilihan spesialisasi [id => nama] dari master HRIS (DB doctor, hanya baca). Kosong bila DB itu tidak terbaca,
     * sehingga formulir tetap jalan dengan isian ketik.
     */
    private function daftarSpesialis(): Collection
    {
        return rescue(
            fn () => DB::connection('doctor')->table('specialties')->where('status', 'aktif')->orderBy('nama')->pluck('nama', 'id'),
            collect(),
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $jenis   = $request->input('jenis') === 'spesialis' ? 'spesialis' : 'umum';
        $spes     = $jenis === 'spesialis';
        $hospital = $this->hospitals()->when(! $spes, fn ($c) => $c->where('dokter_umum_open', true))->pluck('id');

        $rules = [
            'company_id' => ['required', Rule::in($hospital)],
            'pas_foto'   => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ];
        // Spesialisasi: ID dari daftar, atau "lainnya" lalu diketik.
        $daftar = $spes ? $this->daftarSpesialis() : collect();
        if ($spes) {
            $rules['specialty_id']      = ['required', Rule::in([...$daftar->keys(), 'lainnya'])];
            $rules['spesialisasi_lain'] = ['required_if:specialty_id,lainnya', 'nullable', 'string', 'max:150'];
        }
        $scalar = [];
        foreach (DokterForm::sections() as [, , $fields]) {
            foreach ($fields as $fl) {
                if ($fl['extra'] === 'spesialis' && ! $spes) {
                    continue;
                }
                if ($fl['type'] === 'file') {
                    $rules[$fl['name']] = [$fl['req'] ? 'required' : 'nullable', ...self::FILE];
                    continue;
                }
                $scalar[] = $fl['name'];
                $rules[$fl['name']] = [$fl['req'] ? 'required' : 'nullable', ...match ($fl['type']) {
                    'date'     => ['date'],
                    'email'    => ['email'],
                    'select'   => [Rule::in($fl['opts'])],
                    'textarea' => ['string', 'max:2000'],
                    default    => ['string', 'max:255'],
                }];
            }
        }
        $rules['nik'] = ['required', 'digits:16'];
        $rules['dokter_province'] = ['required', 'string', 'max:100'];
        $rules['dokter_city']     = ['required', 'string', 'max:100'];
        $rules['pendidikan']      = ['required', 'array', 'min:1'];

        foreach (DokterForm::repeaters() as [$key, , , $cols, $wajib]) {
            $rules[$key] = $key === 'pendidikan' ? $rules['pendidikan'] : ['nullable', 'array'];
            foreach ($cols as $c) {
                $rules["$key.*.{$c[0]}"] = [in_array($c[0], $wajib) ? 'required' : 'nullable', ...match ($c[2] ?? 'text') {
                    'date'   => ['date'],
                    'number' => ['numeric'],
                    default  => ['string', 'max:255'],
                }];
            }
            $rules["$key.*.berkas"] = ['nullable', ...self::FILE];
        }

        $data = $request->validate($rules, attributes: ['specialty_id' => 'spesialisasi', 'spesialisasi_lain' => 'spesialisasi']);

        // Baris akun dikunci supaya dua kiriman bersamaan tidak membuat dua lamaran berjalan.
        $app = DB::transaction(function () use ($request, $jenis, $data) {
            User::whereKey($request->user()->id)->lockForUpdate()->first();

            if (DoctorApplication::berjalan()->where('user_id', $request->user()->id)->exists()) {
                throw ValidationException::withMessages(['company_id' => self::MASIH_BERJALAN])
                    ->redirectTo(route('dokter.riwayat'));
            }

            return DoctorApplication::create([
                'user_id'    => $request->user()->id,
                'jenis'      => $jenis,
                'company_id' => $data['company_id'],
                'data'       => [],
            ]);
        });

        $dir   = "doctor-applications/{$app->id}";
        $files = [];
        foreach (array_keys(DokterForm::documents()) as $doc) {
            if ($request->hasFile($doc)) {
                $files[$doc] = $this->storeFile($request->file($doc), $dir);
            }
        }

        $payload = collect($data)->only([...$scalar, 'dokter_province', 'dokter_city'])->all();
        if ($spes) {
            // Nama selalu disimpan (dipakai surat & tampilan); ID hanya bila dipilih dari daftar.
            $id = $data['specialty_id'] === 'lainnya' ? null : (int) $data['specialty_id'];
            $payload['specialty_id'] = $id;
            $payload['spesialisasi'] = $id ? $daftar[$id] : trim($data['spesialisasi_lain']);
        }
        foreach (DokterForm::repeaters() as [$key]) {
            foreach ($data[$key] ?? [] as $i => $row) {
                $berkas = $request->file("$key.$i.berkas");
                unset($row['berkas']);
                if (! array_filter($row)) {
                    continue; // baris kosong
                }
                if ($berkas) {
                    $row['berkas'] = $this->storeFile($berkas, $dir);
                }
                $payload[$key][] = $row;
            }
        }

        $app->update(['data' => $payload, 'files' => $files]);

        return redirect()->route('dokter.riwayat', ['lamaran' => $app->id])->with('status', 'Lamaran berhasil dikirim.');
    }

    public function riwayat(\App\Services\DokterTesService $tes)
    {
        $application = $this->application() ?? abort(redirect()->route('dokter.lamar'));
        $application->load('company');
        $tes->tutupBilaHabis($application);

        // Kelengkapan Berkas hanya berkas lamaran; NPWP & buku rekening tampil di bagian Pemberkasan.
        return view('dokter.riwayat', [
            'application' => $application,
            // Kartu Tes Seleksi: tampil selama boleh dikerjakan, atau sesudah pernah dimulai.
            'tes'         => $tes->boleh($application) || $application->tes_mulai_at ? ['boleh' => $tes->boleh($application), 'berjalan' => $tes->berjalan($application)] : null,
            'semua'       => DoctorApplication::with('company')->where('user_id', auth()->id())->latest('id')->get(),
            'documents'   => DokterForm::documents(ditinjau: $application->berkasLanjutanTerbuka()),
        ]);
    }

    // Data rekening & NPWP: hanya di tahap Pemberkasan (sesudah lulus kredensial).
    public function simpanRekening(Request $request): RedirectResponse
    {
        $application = $this->application() ?? abort(404);
        abort_unless($application->bisaIsiRekening(), 403);

        $rules = [];
        foreach (DokterForm::setelahKredensial() as $fl) {
            if ($fl['type'] !== 'file') {
                $rules[$fl['name']] = [$fl['req'] ? 'required' : 'nullable', 'string', 'max:255'];
            }
        }
        $application->update(['data' => array_merge($application->data ?? [], $request->validate($rules))]);

        return back()->with('status', 'Data rekening & pajak tersimpan.');
    }

    // Melengkapi / mengganti satu berkas dari halaman riwayat.
    public function uploadDokumen(Request $request, string $key): RedirectResponse
    {
        $application = $this->application() ?? abort(404);
        abort_if($application->terkunci(), 403);
        // Berkas lanjutan ditolak sebelum ditinjau, rekening/NPWP sebelum lulus kredensial.
        $documents = DokterForm::documents($application->lulusKredensial(), $application->berkasLanjutanTerbuka());
        abort_unless(array_key_exists($key, $documents), 404);

        // Pas foto mengikuti aturan saat melamar (gambar, maks. 2 MB); berkas lain boleh PDF.
        $request->validate(['berkas' => ['required', ...($key === 'pas_foto' ? ['image', 'mimes:jpg,jpeg,png', 'max:2048'] : self::FILE)]]);

        $files = $application->files ?? [];
        if (isset($files[$key])) {
            Storage::disk('local')->delete($files[$key]['path']);
        }
        $files[$key] = $this->storeFile($request->file('berkas'), "doctor-applications/{$application->id}");
        $application->update(['files' => $files]);

        return back()->with('status', $documents[$key].' berhasil diunggah.');
    }

    public function berkas(string $key)
    {
        $application = $this->application() ?? abort(404);
        $file = ($application->files ?? [])[$key] ?? abort(404);

        return Storage::disk('local')->download($file['path'], $file['name']);
    }

    private function storeFile($upload, string $dir): array
    {
        return [
            // Selalu privat (disk `local` = storage/app/private, yang juga dibaca HRIS sebagai disk `rekrutmen`), tidak ikut FILESYSTEM_DISK.
            'path' => $upload->store($dir, 'local'),
            'name' => $upload->getClientOriginalName(),
            'at'   => now()->toDateTimeString(),
        ];
    }

    private function application(): ?DoctorApplication
    {
        // Semua aksi di riwayat membawa ?lamaran=id supaya mengenai lamaran yang sedang dibuka.
        return auth()->check() ? DoctorApplication::milik(auth()->id(), request()->query('lamaran')) : null;
    }

    private function hospitals()
    {
        return Company::active()->where('is_hospital', true)->orderBy('name')->get(['id', 'name', 'logo_path', 'dokter_umum_open']);
    }
}
