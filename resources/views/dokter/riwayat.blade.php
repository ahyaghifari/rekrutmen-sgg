@php
    $files = $application->files ?? [];
    $data  = $application->data ?? [];
    $done  = collect($documents)->keys()->filter(fn ($k) => isset($files[$k]))->count();
@endphp
<x-public-layout>
<x-slot name="title">Riwayat Lamaran — Portal Dokter</x-slot>

<div class="min-h-screen dokter-bg">
  <div class="h-1 bg-gradient-to-r from-teal-800 via-teal-600 to-teal-400" aria-hidden="true"></div>
  <header class="border-b border-teal-100 bg-white">
    <div class="max-w-[960px] mx-auto px-6 py-[14px] flex items-center gap-4">
      <img src="/logo-sgg.png" alt="Syifa Global Group" class="h-9 w-auto" width="36" height="36" />
      <div class="text-[11px] font-bold tracking-[0.06em] uppercase text-teal-800">Karir Dokter</div>
      <a href="{{ route('dokter.index') }}" class="ml-auto text-sm font-semibold text-slate-600 hover:text-teal-700">Beranda</a>
      <form method="POST" action="{{ route('logout') }}" class="m-0">@csrf
        <button class="px-4 py-2 rounded-xl border border-teal-200 text-sm font-bold text-teal-800 hover:bg-teal-50">Keluar</button>
      </form>
    </div>
  </header>

  <main class="max-w-[960px] mx-auto px-6 pt-8 pb-[72px] space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="m-0 text-2xl font-extrabold text-slate-800">Riwayat Lamaran</h1>
      {{-- Hanya bila tidak ada lamaran yang masih berjalan. --}}
      @if ($semua->whereNotIn('status', \App\Models\DoctorApplication::TUTUP)->isEmpty())
        <a href="{{ route('dokter.lamar') }}" class="rounded-xl bg-teal-600 px-5 py-2.5 text-sm font-bold text-white no-underline hover:bg-teal-700"><i class="fa-solid fa-plus mr-1" aria-hidden="true"></i> Lamar Lagi</a>
      @endif
    </div>

    {{-- Lebih dari satu lamaran: pilih yang mau dilihat; semua isi di bawah mengikuti yang dipilih. --}}
    @if ($semua->count() > 1)
      <nav class="grid gap-3 sm:grid-cols-2" aria-label="Daftar lamaran Anda">
        @foreach ($semua as $item)
          @php $dipilih = $item->id === $application->id; @endphp
          <a href="{{ route('dokter.riwayat', ['lamaran' => $item->id]) }}" @if ($dipilih) aria-current="page" @endif
             class="flex items-center justify-between gap-3 rounded-2xl border-2 bg-white p-4 no-underline {{ $dipilih ? 'border-teal-600' : 'border-teal-100 hover:border-teal-400' }}">
            <span class="min-w-0">
              <span class="block text-sm font-extrabold text-slate-800">{{ $item->company?->name }}</span>
              <span class="block text-xs text-slate-500">Dokter {{ $item->jenis === 'spesialis' ? 'Spesialis' : 'Umum' }} · {{ $item->created_at->translatedFormat('d F Y') }}</span>
            </span>
            <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold {{ $item->status === 'ditolak' ? 'bg-red-50 text-red-700' : 'bg-teal-50 text-teal-800' }}">{{ $item->statusLabel() }}</span>
          </a>
        @endforeach
      </nav>
    @endif

    @if (session('status'))
      <div class="rounded-xl border border-teal-200 bg-teal-50 p-4 text-sm font-semibold text-teal-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
      <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    {{-- Tes dikerjakan: di paling atas. Setelah tahap Tes lewat, kartunya turun ke atas bagian Wawancara. --}}
    @php $tesDiAtas = in_array($application->status, ['baru', 'ditinjau', 'tes'], true); @endphp
    @if ($tes && $tesDiAtas)
      @include('dokter.tes.kartu')
    @endif

    {{-- Ringkasan --}}
    <section class="rounded-2xl bg-white border border-teal-100 p-8">
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
          <div class="text-xs font-bold uppercase tracking-wide text-slate-400">Rumah sakit tujuan</div>
          <div class="mt-1 text-xl font-extrabold text-slate-800">{{ $application->company?->name }}</div>
          <div class="mt-1 text-sm text-slate-500">
            Dokter {{ $application->jenis === 'spesialis' ? 'Spesialis' : 'Umum' }}
            @if ($application->unit_minat) · {{ $application->unit_minat }} @endif
            · dikirim {{ $application->created_at->translatedFormat('d F Y') }}
          </div>
        </div>
        <span class="px-4 py-2 rounded-full bg-teal-50 text-teal-800 text-sm font-bold">{{ $application->statusLabel() }}</span>
      </div>
      <dl class="mt-6 grid gap-x-6 gap-y-4 sm:grid-cols-2 text-sm">
        @foreach ([
          'Nama' => trim(($data['gelar_depan'] ?? '').' '.($data['nama'] ?? '').' '.($data['gelar_belakang'] ?? '')),
          'No. STR' => $data['str_nomor'] ?? null,
          'Spesialisasi' => $data['spesialisasi'] ?? null,
          'Domisili' => trim(($data['dokter_city'] ?? '').', '.($data['dokter_province'] ?? ''), ', '),
        ] as $label => $val)
          @if ($val)
          <div><dt class="font-semibold text-slate-400">{{ $label }}</dt><dd class="m-0 mt-0.5 font-semibold text-slate-800">{{ $val }}</dd></div>
          @endif
        @endforeach
      </dl>
    </section>

    {{-- Lamaran selesai: hasil akhirnya. Nilai wawancara & dokumen internal rumah sakit tidak ditampilkan. --}}
    @if ($application->status === 'selesai')
      <section class="rounded-2xl bg-white border border-teal-100 p-8">
        <h2 class="m-0 mb-1 text-lg font-extrabold text-teal-800"><i class="fa-solid fa-circle-check mr-2" aria-hidden="true"></i>Lamaran Selesai</h2>
        <p class="mt-0 mb-5 rounded-xl bg-teal-50 p-4 text-sm font-semibold text-teal-800">Selamat, Anda dinyatakan diterima dan bergabung sebagai Dokter {{ $application->jenis === 'spesialis' ? 'Spesialis' : 'Umum' }} di {{ $application->company?->name }}.</p>
        <dl class="m-0 grid gap-4 sm:grid-cols-3 text-sm">
          @foreach ([
            ['Hasil', 'fa-user-check', 'Diterima'],
            ['Mulai bertugas', 'fa-calendar-day', $application->tmt?->translatedFormat('l, d F Y')],
            ['Diselesaikan', 'fa-flag-checkered', $application->selesai_at?->translatedFormat('d F Y')],
          ] as [$label, $ikon, $v])
            <div class="flex items-center gap-3 rounded-xl border border-teal-100 p-4">
              <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-teal-50 text-teal-700"><i class="fa-solid {{ $ikon }}" aria-hidden="true"></i></span>
              <div class="min-w-0"><dt class="font-semibold text-slate-400">{{ $label }}</dt><dd class="m-0 mt-0.5 font-semibold text-slate-800 break-words">{{ $v ?: '—' }}</dd></div>
            </div>
          @endforeach
        </dl>
      </section>
    @endif

    {{-- Pemberkasan (sesudah lulus kredensial): data rekening + unggah NPWP & buku rekening; sesudah selesai hanya bisa dilihat. --}}
    @if ($application->lulusKredensial())
      <section class="rounded-2xl bg-white border border-teal-100 p-8">
        <h2 class="m-0 mb-1 text-lg font-extrabold text-teal-800"><i class="fa-solid fa-file-circle-check mr-2" aria-hidden="true"></i>Pemberkasan</h2>
        <p class="mt-0 mb-5 text-sm text-slate-500">{{ $application->bisaIsiRekening()
          ? 'Anda sudah lulus kredensial. Lengkapi data rekening, lalu unggah scan NPWP dan halaman depan buku rekening di bawah.'
          : 'Lamaran sudah selesai, data tidak bisa diubah.' }}</p>
        <form method="POST" action="{{ route('dokter.rekening', ['lamaran' => $application->id]) }}" class="m-0">
          @csrf
          <fieldset class="m-0 p-0 border-0 grid gap-5 sm:grid-cols-2" @disabled(! $application->bisaIsiRekening())>
          @foreach (\App\Support\DokterForm::setelahKredensial() as $fl)
            @continue($fl['type'] === 'file')
            <div>
              <label for="{{ $fl['name'] }}" class="block text-sm font-semibold text-slate-700 mb-2">{{ $fl['label'] }} @if ($fl['req'])<span class="text-red-500">*</span>@endif</label>
              <input id="{{ $fl['name'] }}" type="text" name="{{ $fl['name'] }}" value="{{ old($fl['name'], $data[$fl['name']] ?? '') }}" maxlength="255" @required($fl['req'])
                class="w-full rounded-xl border-2 border-slate-300 px-4 py-3 text-base focus:border-teal-600 focus:ring-teal-600">
            </div>
          @endforeach
          @if ($application->bisaIsiRekening())
            <div class="sm:col-span-2"><button type="submit" class="px-6 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-sm font-bold">Simpan</button></div>
          @endif
          </fieldset>
        </form>

        {{-- Form unggah di luar form data rekening (form tidak boleh bersarang). Keduanya wajib sebelum HR menyelesaikan lamaran. --}}
        <ul class="m-0 mt-6 p-0 list-none divide-y divide-slate-100 border-t border-slate-100">
          @foreach (\App\Support\DokterForm::setelahKredensial() as $fl)
            @continue($fl['type'] !== 'file')
            @include('dokter.partials.berkas-baris', ['key' => $fl['name'], 'label' => $fl['label'], 'wajib' => true])
          @endforeach
        </ul>
      </section>
    @endif

    {{-- RKK: muncul di tahap Kredensial (menunggu diterbitkan atau perlu diisi) dan tetap bisa dilihat sesudahnya. --}}
    @php
      $rkk = in_array($application->status, ['kredensial', 'pemberkasan', 'selesai'], true) ? $application->rkkAktif() : null;
      $perluDiisi = $rkk && $rkk->status === 'draf' && $application->status === 'kredensial';
      $sisa = $perluDiisi ? $rkk->sisaButir() : null;
    @endphp
    @if ($rkk || $application->status === 'kredensial')
      <section class="rounded-2xl bg-white border border-teal-100 p-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div class="min-w-0">
            <h2 class="m-0 mb-1 text-lg font-extrabold text-teal-800"><i class="fa-solid fa-clipboard-check mr-2" aria-hidden="true"></i>Rincian Kewenangan Klinis (RKK)</h2>
            <p class="m-0 text-sm text-slate-500">
              @if (! $rkk)
                Formulir RKK belum diterbitkan rumah sakit.
              @elseif ($rkk->status === 'draf')
                {{ $perluDiisi ? 'Silahkan isi seluruh butir sebelum Anda melaksanakan kredensial.' : 'Formulir belum diselesaikan.' }}
              @else
                Ditandatangani {{ $rkk->dokter_signed_at?->translatedFormat('d F Y') }}.
              @endif
            </p>
            @if ($sisa)
              <p class="m-0 mt-3 inline-block rounded-xl px-4 py-2 text-sm font-bold {{ $sisa['sisa'] ? 'bg-amber-50 text-amber-800' : 'bg-teal-50 text-teal-800' }}">
                {{ $sisa['sisa']
                  ? "Tinggal {$sisa['sisa']} dari {$sisa['total']} butir yang perlu diisi"
                  : "Semua {$sisa['total']} butir terisi, tinggal ditandatangani" }}
              </p>
            @endif
          </div>
          @if ($rkk)
            <a href="{{ route('dokter.rkk', ['lamaran' => $application->id]) }}" class="shrink-0 rounded-xl bg-teal-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-teal-700">{{ $rkk->status === 'draf' && $application->status === 'kredensial' ? 'Isi RKK' : 'Lihat RKK' }}</a>
          @endif
        </div>
      </section>
    @endif

    @if ($tes && ! $tesDiAtas)
      @include('dokter.tes.kartu')
    @endif

    {{-- Jadwal wawancara: selama tahap Wawancara dan Tinjau Wawancara. Jadwal diisi HRIS; hasil & catatan penilaian tidak ditampilkan ke pelamar. --}}
    @if (in_array($application->status, ['wawancara', 'tinjau_wawancara'], true))
      <section class="rounded-2xl bg-white border border-teal-100 p-8">
        <h2 class="m-0 mb-5 text-lg font-extrabold text-teal-800"><i class="fa-solid fa-comments mr-2" aria-hidden="true"></i>Wawancara</h2>
        @if ($application->wawancara_tanggal)
          <dl class="m-0 grid gap-4 sm:grid-cols-3 text-sm">
            @foreach ([
              ['Tanggal', 'fa-calendar-day', $application->wawancara_tanggal->translatedFormat('l, d F Y')],
              ['Jam', 'fa-clock', $application->wawancara_jam ? substr($application->wawancara_jam, 0, 5).' WITA' : null],
              ['Tempat', 'fa-location-dot', $application->wawancara_tempat],
            ] as [$label, $ikon, $v])
              <div class="flex items-center gap-3 rounded-xl border border-teal-100 p-4">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-teal-50 text-teal-700"><i class="fa-solid {{ $ikon }}" aria-hidden="true"></i></span>
                <div class="min-w-0"><dt class="font-semibold text-slate-400">{{ $label }}</dt><dd class="m-0 mt-0.5 font-semibold text-slate-800 break-words">{{ $v ?: '—' }}</dd></div>
              </div>
            @endforeach
          </dl>
        @else
          <p class="m-0 rounded-xl bg-teal-50 p-4 text-sm font-semibold text-teal-800">Jadwal wawancara akan segera diinformasikan.</p>
        @endif
        {{-- Status Tinjau Wawancara (diatur HRIS): hasil dan penilaian wawancara tidak ditampilkan ke pelamar. --}}
        @php $sudahWawancara = $application->status === 'tinjau_wawancara'; @endphp
        <p class="m-0 mt-4 rounded-xl p-4 text-sm font-semibold {{ $sudahWawancara ? 'bg-amber-50 text-amber-800' : 'bg-slate-50 text-slate-600' }}">
          <i class="fa-solid {{ $sudahWawancara ? 'fa-hourglass-half' : 'fa-clock' }} mr-2" aria-hidden="true"></i>{{ $sudahWawancara
            ? 'Wawancara Anda sudah selesai. Hasilnya sedang ditinjau rumah sakit; kami akan menginformasikan kabar selanjutnya.'
            : 'Menunggu pelaksanaan wawancara.' }}
        </p>
      </section>
    @endif

    {{-- Jadwal kredensial: sejak Diterima sampai lulus kredensial. Diatur di HRIS. --}}
    @if (in_array($application->status, ['diterima', 'kredensial'], true))
      {{-- Selama masih Diterima, undangan di HRIS baru berupa draf: jadwalnya belum ditampilkan. --}}
      @php $jadwal = $application->status === 'kredensial' ? $application->jadwalKredensial() : null; @endphp
      <section class="rounded-2xl bg-white border border-teal-100 p-8">
        <h2 class="m-0 mb-5 text-lg font-extrabold text-teal-800"><i class="fa-solid fa-calendar-check mr-2" aria-hidden="true"></i>Jadwal Kredensial</h2>
        @if ($jadwal)
          <dl class="m-0 grid gap-4 sm:grid-cols-3 text-sm">
            @foreach ([
              ['Tanggal', 'fa-calendar-day', \Illuminate\Support\Carbon::parse($jadwal->tanggal_pelaksanaan)->translatedFormat('l, d F Y')],
              ['Jam', 'fa-clock', substr($jadwal->jam_mulai, 0, 5).($jadwal->jam_selesai ? ' – '.substr($jadwal->jam_selesai, 0, 5).' WITA' : ' WITA – Selesai')],
              ['Tempat', 'fa-location-dot', $jadwal->tempat],
            ] as [$label, $ikon, $v])
              <div class="flex items-center gap-3 rounded-xl border border-teal-100 p-4">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-teal-50 text-teal-700"><i class="fa-solid {{ $ikon }}" aria-hidden="true"></i></span>
                <div class="min-w-0"><dt class="font-semibold text-slate-400">{{ $label }}</dt><dd class="m-0 mt-0.5 font-semibold text-slate-800 break-words">{{ $v ?: '—' }}</dd></div>
              </div>
            @endforeach
          </dl>
        @else
          <p class="m-0 rounded-xl bg-teal-50 p-4 text-sm font-semibold text-teal-800">Jadwal kredensial akan segera diinformasikan.</p>
        @endif
      </section>
    @endif

    {{-- Data lamaran: semua isian pelamar (baca saja). Label & urutan diambil dari definisi form (DokterForm), yang kosong disembunyikan.
         Rekening & NPWP tidak di sini karena punya bagian sendiri. --}}
    @php
      $nilai = fn ($v, $tipe) => filled($v) ? ($tipe === 'date' ? \Illuminate\Support\Carbon::parse($v)->translatedFormat('d F Y') : $v) : null;
    @endphp
    <section class="rounded-2xl bg-white border border-teal-100 p-8">
      <h2 class="m-0 mb-5 text-lg font-extrabold text-teal-800"><i class="fa-solid fa-file-lines mr-2" aria-hidden="true"></i>Data Lamaran</h2>

      @foreach (\App\Support\DokterForm::sections() as [$judul, $ikon, $fields])
        @php
          $isian = [];
          foreach ($fields as $fl) {
              if ($fl['type'] !== 'file' && ($v = $nilai($data[$fl['name']] ?? null, $fl['type'])) !== null) {
                  $isian[$fl['label']] = $v;
              }
          }
          // Kota & provinsi diisi lewat pemilih wilayah, bukan bagian daftar field.
          if ($judul === 'Identitas') {
              $isian += array_filter(['Kota / kabupaten' => $data['dokter_city'] ?? null, 'Provinsi' => $data['dokter_province'] ?? null]);
          }
        @endphp
        @continue(! $isian)
        <details class="mb-3 rounded-xl border border-slate-200">
          <summary class="cursor-pointer px-4 py-3 text-xs font-bold uppercase tracking-wide text-teal-700 hover:bg-teal-50 rounded-xl">{{ $judul }}</summary>
          <dl class="m-0 px-4 pt-2 pb-4 grid gap-x-6 gap-y-4 sm:grid-cols-2 text-sm">
            @foreach ($isian as $label => $v)
              <div><dt class="font-semibold text-slate-400">{{ $label }}</dt><dd class="m-0 mt-0.5 font-semibold text-slate-800 break-words">{{ $v }}</dd></div>
            @endforeach
          </dl>
        </details>
      @endforeach

      @foreach (\App\Support\DokterForm::repeaters() as [$key, $judul, $ikon, $kolom])
        @continue(empty($data[$key]))
        <details class="mb-3 rounded-xl border border-slate-200">
          <summary class="cursor-pointer px-4 py-3 text-xs font-bold uppercase tracking-wide text-teal-700 hover:bg-teal-50 rounded-xl">{{ $judul }} ({{ count($data[$key]) }})</summary>
          <div class="px-4 pt-2 pb-4 space-y-3">
            @foreach ($data[$key] as $row)
              <dl class="m-0 rounded-xl border border-slate-200 p-4 grid gap-x-6 gap-y-4 sm:grid-cols-2 text-sm">
                @foreach ($kolom as $c)
                  @continue(($v = $nilai($row[$c[0]] ?? null, $c[2] ?? 'text')) === null)
                  <div><dt class="font-semibold text-slate-400">{{ $c[1] }}</dt><dd class="m-0 mt-0.5 font-semibold text-slate-800 break-words">{{ $v }}</dd></div>
                @endforeach
                @if (! empty($row['berkas']['name']))
                  <div><dt class="font-semibold text-slate-400">Berkas pendukung</dt><dd class="m-0 mt-0.5 font-semibold text-slate-800 break-words">{{ $row['berkas']['name'] }}</dd></div>
                @endif
              </dl>
            @endforeach
          </div>
        </details>
      @endforeach
    </section>

    {{-- Berkas --}}
    <section class="rounded-2xl bg-white border border-teal-100 p-8">
      <div class="flex items-baseline justify-between gap-3 mb-1">
        <h2 class="m-0 text-lg font-extrabold text-teal-800"><i class="fa-solid fa-folder-open mr-2" aria-hidden="true"></i>Kelengkapan Berkas</h2>
        <span class="text-sm font-semibold text-slate-500">{{ $done }} dari {{ count($documents) }} terkumpul</span>
      </div>
      <p class="mt-0 mb-5 text-sm text-slate-500">{{ $application->terkunci() ? 'Lamaran sudah ditutup, berkas tidak bisa diubah.' : ($application->berkasLanjutanTerbuka()
        ? 'Lengkapi semua berkas yang belum terkumpul.'
        : 'KTP, ijazah, dan berkas lainnya wajib diunggah setelah Anda dinyatakan lolos seleksi.') }}</p>
      <ul class="m-0 p-0 list-none divide-y divide-slate-100">
        @foreach ($documents as $key => $label)
          @include('dokter.partials.berkas-baris', ['wajib' => in_array($key, \App\Support\DokterForm::requiredDocuments())])
        @endforeach
      </ul>
    </section>
  </main>
</div>
</x-public-layout>
