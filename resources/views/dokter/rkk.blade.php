@php
    $kepala = $rkk->kepala ?? [];
@endphp
<x-public-layout>
<x-slot name="title">Rincian Kewenangan Klinis — Portal Dokter</x-slot>

<div class="min-h-screen dokter-bg">
  <div class="h-1 bg-gradient-to-r from-teal-800 via-teal-600 to-teal-400" aria-hidden="true"></div>
  <header class="border-b border-teal-100 bg-white">
    <div class="max-w-[960px] mx-auto px-6 py-[14px] flex items-center gap-4">
      <img src="/logo-sgg.png" alt="Syifa Global Group" class="h-9 w-auto" width="36" height="36" />
      <div class="text-[11px] font-bold tracking-[0.06em] uppercase text-teal-800">Karir Dokter</div>
      <a href="{{ route('dokter.riwayat', ['lamaran' => $application->id]) }}" class="ml-auto text-sm font-semibold text-slate-600 hover:text-teal-700">&larr; Riwayat Lamaran</a>
    </div>
  </header>

  <main class="max-w-[960px] mx-auto px-6 pt-8 pb-[140px] space-y-6">
    @if (session('status'))
      <div class="rounded-xl border border-teal-200 bg-teal-50 p-4 text-sm font-semibold text-teal-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
      <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <section class="rounded-2xl bg-white border border-teal-100 p-8">
      @php $spesialis = $kepala['spesialis'] ?? ''; @endphp
      <h1 class="m-0 text-xl font-extrabold text-slate-800">RKK {{ $nama }}</h1>
      <p class="mt-1 mb-0 text-sm font-semibold text-teal-800">{{ $spesialis === 'Dokter Umum' ? $spesialis : trim('Dokter Spesialis '.$spesialis) }} · {{ $kepala['rumah_sakit'] ?? $application->company?->name }}</p>
      <p class="mt-1 mb-4 text-xs text-slate-500">Rincian Kewenangan Klinis (<i>Clinical Privilege</i>)</p>
      <p class="m-0 text-sm text-slate-600">Saya menyatakan bahwa saya kompeten untuk menangani kasus-kasus yang saya minta. Saya juga menyatakan kompeten untuk melakukan prosedur teknis seperti yang tercantum di bawah ini sebagai kewenangan klinis (<i>clinical privilege</i>) berdasarkan status kesehatan saat ini, pendidikan dan / atau pelatihan yang telah saya jalani, serta pengalaman yang saya miliki.</p>
      {{-- Acuan utama saat mengisi: dibuat menonjol, nomor kode dalam lingkaran. --}}
      <div class="mt-5 rounded-2xl border-2 border-teal-600 bg-teal-50 p-5">
        <h2 class="m-0 text-lg font-extrabold text-teal-800">Kode Kewenangan</h2>
        <ol class="m-0 mt-4 p-0 list-none space-y-3">
          @foreach ($kode as $k => $label)
            <li class="flex items-center gap-3">
              <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-teal-600 text-base font-extrabold text-white">{{ $k }}</span>
              <span class="text-base font-semibold text-slate-800">{{ $label }}</span>
            </li>
          @endforeach
        </ol>
        @if ($bisaIsi && $terisiOtomatis > 0)
          <p class="m-0 mt-4 border-t border-teal-200 pt-4 text-sm font-semibold text-slate-800">{{ $terisiOtomatis }} butir sudah terisi otomatis menurut acuan Standar Kompetensi Dokter Indonesia. <b>Periksa tiap butir dan ubah bila kompetensi Anda berbeda</b> sebelum menandatangani.</p>
        @endif
        @if ($bisaIsi)
          <p class="m-0 mt-4 border-t border-teal-200 pt-4 text-sm text-slate-700">Isi kode untuk <b>seluruh</b> jenis pelayanan. Anda bisa menyimpan draf dan melanjutkannya nanti. Setelah ditandatangani, isian tidak bisa diubah kecuali rumah sakit meminta revisi.</p>
        @endif
      </div>
    </section>

    {{-- Tanda tangan dokter: QR disajikan HRIS. --}}
    @if ($rkk->dokter_kode)
      <section class="rounded-2xl bg-white border border-teal-100 p-8 flex flex-wrap items-center gap-6">
        @if (config('services.hris.url'))
          <img src="{{ config('services.hris.url') }}/verifikasi/{{ $rkk->dokter_kode }}/qr.png" alt="QR tanda tangan" width="130" height="130" class="rounded-lg border border-slate-200">
        @endif
        <div class="text-sm text-slate-700">
          <div class="font-extrabold text-teal-800">Ditandatangani secara elektronik</div>
          <div class="mt-1">{{ $kepala['nama'] ?? '' }} · {{ $rkk->dokter_signed_at?->translatedFormat('d F Y H:i') }} WITA</div>
          <div class="mt-1 font-mono">{{ $rkk->dokter_kode }}</div>
          @if (config('services.hris.url'))
            <a href="{{ config('services.hris.url') }}/verifikasi/{{ $rkk->dokter_kode }}" target="_blank" rel="noopener" class="mt-1 inline-block font-bold text-teal-700 underline">Periksa keaslian</a>
          @endif
        </div>
      </section>
    @endif

    {{-- Pendidikan pada kepala formulir: diketik dokter (ikut tersimpan di draf, wajib saat tanda tangan). --}}
    @php $pendidikan = $application->jenis === 'spesialis' ? 'Spesialis' : 'Profesi Dokter'; @endphp
    <section class="rounded-2xl bg-white border border-teal-100 p-8">
      <h2 class="m-0 mb-1 text-lg font-extrabold text-teal-800">Pendidikan {{ $pendidikan }}</h2>
      @if ($bisaIsi)
        <p class="mt-3 mb-5 flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm font-semibold text-amber-800">
          <i class="fa-solid fa-circle-info mt-0.5" aria-hidden="true"></i>
          <span>Isikan data kelulusan <b>{{ strtolower($pendidikan) }}</b> Anda{{ $application->jenis === 'spesialis' ? ', bukan pendidikan profesi dokter' : '' }}. Data ini dipakai sebagai data {{ $application->jenis === 'spesialis' ? 'spesialistik' : 'pendidikan' }} pada formulir RKK.</span>
        </p>
        <div class="grid gap-5 sm:grid-cols-3">
          <div class="sm:col-span-2">
            <label for="universitas" class="block text-sm font-semibold text-slate-700 mb-2">Universitas <span class="text-red-500">*</span></label>
            <input id="universitas" name="universitas" form="form-rkk" type="text" maxlength="200" value="{{ old('universitas', $kepala['universitas'] ?? '') }}"
              class="wajib w-full rounded-xl border-2 border-slate-300 px-4 py-3 text-base focus:border-teal-600 focus:ring-teal-600">
          </div>
          <div>
            @if ($umum)
              {{-- Dokter umum: tanggal lulus lengkap, tercetak di halaman depan RKK. --}}
              <label for="tanggal_lulus" class="block text-sm font-semibold text-slate-700 mb-2">Tanggal lulus <span class="text-red-500">*</span></label>
              <input id="tanggal_lulus" name="tanggal_lulus" form="form-rkk" type="date" min="1950-01-01" max="{{ date('Y-m-d') }}" value="{{ old('tanggal_lulus', $kepala['tanggal_lulus'] ?? '') }}"
                class="wajib w-full rounded-xl border-2 border-slate-300 px-4 py-3 text-base focus:border-teal-600 focus:ring-teal-600">
            @else
              <label for="tahun_lulus" class="block text-sm font-semibold text-slate-700 mb-2">Tahun lulus <span class="text-red-500">*</span></label>
              <input id="tahun_lulus" name="tahun_lulus" form="form-rkk" type="number" min="1950" max="{{ date('Y') }}" inputmode="numeric" value="{{ old('tahun_lulus', $kepala['tahun_lulus'] ?? '') }}"
                class="wajib w-full rounded-xl border-2 border-slate-300 px-4 py-3 text-base focus:border-teal-600 focus:ring-teal-600">
            @endif
          </div>
        </div>
      @else
        <dl class="m-0 mt-4 grid gap-4 sm:grid-cols-3 text-sm">
          <div class="sm:col-span-2"><dt class="font-semibold text-slate-400">Universitas</dt><dd class="m-0 mt-0.5 font-semibold text-slate-800">{{ ($kepala['universitas'] ?? null) ?: '—' }}</dd></div>
          @if ($umum)
            <div><dt class="font-semibold text-slate-400">Tanggal lulus</dt><dd class="m-0 mt-0.5 font-semibold text-slate-800">{{ ! empty($kepala['tanggal_lulus']) ? \Illuminate\Support\Carbon::parse($kepala['tanggal_lulus'])->translatedFormat('d F Y') : '—' }}</dd></div>
          @else
            <div><dt class="font-semibold text-slate-400">Tahun lulus</dt><dd class="m-0 mt-0.5 font-semibold text-slate-800">{{ ($kepala['tahun_lulus'] ?? null) ?: '—' }}</dd></div>
          @endif
        </dl>
      @endif

      {{-- Pelatihan (umum dan spesialis): awalnya dari isian lamaran, bisa diperbarui di sini; tercetak di halaman depan RKK.
           Data lamaran tidak berubah. Sesudah tanda tangan memakai salinan beku. --}}
      <div class="mt-6 border-t border-slate-100 pt-5">
        <h3 class="m-0 text-sm font-extrabold text-slate-800">Pelatihan</h3>
        @if ($bisaIsi)
          <p class="m-0 mt-1 mb-3 text-sm text-slate-500">Pelatihan yang Anda isi di lamaran sudah terisi di sini. Tambah, ubah, atau hapus sesuai kebutuhan; semuanya akan tercetak pada RKK.</p>
          <p class="mb-3 flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm font-semibold text-amber-800">
            <i class="fa-solid fa-circle-info mt-0.5" aria-hidden="true"></i>
            <span>Jika pelatihan dikosongkan atau tidak diisi, pada RKK akan tercetak "Terlampir di <i>Curriculum Vitae</i>". Maka <b>CV Anda wajib memuat daftar pelatihan</b> dan dilampirkan.</span>
          </p>
          <div x-data="{ baris: @js(array_values($pelatihan)) }">
            <template x-for="(p, i) in baris" :key="i">
              <div class="mb-3 grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-[2fr_1fr_2fr_auto] sm:items-end">
                <div><label class="block text-xs font-semibold text-slate-600 mb-1">Nama pelatihan</label>
                  <input :name="`pelatihan[${i}][nama]`" form="form-rkk" type="text" maxlength="200" x-model="p.nama" class="w-full rounded-lg border-2 border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:ring-teal-600"></div>
                <div><label class="block text-xs font-semibold text-slate-600 mb-1">Tanggal</label>
                  <input :name="`pelatihan[${i}][tanggal]`" form="form-rkk" type="date" max="{{ date('Y-m-d') }}" x-model="p.tanggal" class="w-full rounded-lg border-2 border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:ring-teal-600"></div>
                <div><label class="block text-xs font-semibold text-slate-600 mb-1">Penyelenggara</label>
                  <input :name="`pelatihan[${i}][penyelenggara]`" form="form-rkk" type="text" maxlength="200" x-model="p.penyelenggara" class="w-full rounded-lg border-2 border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:ring-teal-600"></div>
                <button type="button" x-on:click="baris.splice(i, 1)" class="rounded-lg border border-red-200 px-3 py-2 text-sm font-semibold text-red-600 hover:bg-red-50">Hapus</button>
              </div>
            </template>
            <button type="button" x-on:click="baris.push({ nama: '', tanggal: '', penyelenggara: '' })" class="rounded-lg border border-teal-300 px-4 py-2 text-sm font-bold text-teal-800 hover:bg-teal-50">+ Tambah pelatihan</button>
          </div>
        @else
          @forelse ($pelatihan as $p)
            <p class="m-0 mt-2 text-sm text-slate-700"><b>{{ $p['nama'] }}</b> · {{ ! empty($p['tanggal']) ? \Illuminate\Support\Carbon::parse($p['tanggal'])->translatedFormat('d F Y') : 'tanggal tidak diisi' }} · {{ $p['penyelenggara'] ?? '-' }}</p>
          @empty
            <p class="m-0 mt-2 text-sm text-slate-500">Tidak ada pelatihan yang diisi: tercetak "Terlampir di Curriculum Vitae", sehingga CV wajib memuat daftar pelatihan.</p>
          @endforelse
        @endif
      </div>
    </section>

    @if ($total === 0)
      <p class="rounded-xl bg-amber-50 p-4 text-sm font-semibold text-amber-800">Daftar kewenangan belum tersedia. Silakan hubungi rumah sakit.</p>
    @endif

    {{-- Pengingat arti kode yang menempel di atas layar selama dokter menggulir daftar butir; bisa dilipat. Hanya saat mengisi. --}}
    @if ($bisaIsi && $total > 0)
      <div id="kode-lengket" x-data="{ buka: true }" class="sticky top-0 z-20 -mx-2 rounded-xl border border-teal-300 bg-white/95 px-5 py-3 shadow-md backdrop-blur">
        <div class="flex items-center justify-between gap-3">
          <span class="text-sm font-extrabold uppercase tracking-wide text-teal-800">Arti kode</span>
          <button type="button" x-on:click="buka = !buka" class="text-sm font-semibold text-teal-700 underline" x-text="buka ? 'Sembunyikan' : 'Tampilkan'"></button>
        </div>
        <ul x-show="buka" class="m-0 mt-2 grid list-none gap-x-6 gap-y-1.5 p-0 sm:grid-cols-2">
          @foreach ($kode as $k => $label)
            <li class="flex items-start gap-2.5 text-sm leading-snug text-slate-700">
              <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-teal-600 text-xs font-extrabold text-white">{{ $k }}</span>
              <span>{{ $label }}</span>
            </li>
          @endforeach
        </ul>
      </div>
    @endif

    <div id="daftar" class="space-y-3">
      @php $bidangBuka = false; @endphp
      @foreach ($blok as $b)
          @php $baris = $b['butir']; @endphp
          {{-- Dokter umum: bidang = lipatan yang membungkus kelompok-kelompoknya, dengan jumlah butir terisi di judulnya. --}}
          @if ($b['bidangBaru'])
            @if ($bidangBuka)</div></details>@endif
            <details class="bidang mt-6" open>
              <summary class="cursor-pointer px-1 text-base font-extrabold uppercase tracking-wide text-teal-800">{{ $b['bidang'] }}
                <span class="hitung-bidang ml-1 text-sm font-semibold normal-case tracking-normal text-slate-400"></span>
              </summary>
              <div class="mt-2 space-y-3">
            @php $bidangBuka = true; @endphp
          @endif
          <details class="kelompok rounded-2xl bg-white border border-teal-100" open>
            <summary class="cursor-pointer px-5 py-4 text-sm font-bold text-teal-800">
              {{ $b['kelompok'] }}@if ($b['bidang']) <span class="font-semibold text-slate-400">– {{ \Illuminate\Support\Str::title(mb_strtolower($b['bidang'])) }}</span>@endif
              <span class="hitung ml-1 font-semibold text-slate-400"></span>
            </summary>
            <div class="px-5 pb-4">
              @if ($bisaIsi)
                <div class="mb-3 flex flex-wrap items-center gap-2 rounded-xl bg-slate-50 p-3 text-sm">
                  <span class="font-semibold text-slate-600">Isi yang masih kosong di kelompok ini dengan</span>
                  <select class="massal rounded-lg border-slate-300 text-sm" aria-label="Kode untuk mengisi kelompok">
                    @foreach (array_keys($kode) as $k)<option value="{{ $k }}">{{ $k }}</option>@endforeach
                  </select>
                  <button type="button" class="isi-massal rounded-lg bg-teal-600 px-3 py-1.5 font-bold text-white hover:bg-teal-700">Terapkan</button>
                </div>
              @endif
              <ol class="m-0 p-0 list-none divide-y divide-slate-100">
                @foreach ($baris as $item)
                  <li class="flex items-center gap-3 py-2 text-sm">
                    <span class="w-8 shrink-0 text-slate-400">{{ $b['mulai'] + $loop->index }}.</span>
                    <span class="min-w-0 flex-1 text-slate-800">{{ $item->nama }}</span>
                    @if ($bisaIsi)
                      <select data-id="{{ $item->id }}" class="kode w-20 shrink-0 rounded-lg border-2 border-slate-300 py-1.5 text-sm font-bold focus:border-teal-600 focus:ring-teal-600" aria-label="Kode untuk {{ $item->nama }}">
                        <option value="">—</option>
                        @foreach (array_keys($kode) as $k)<option value="{{ $k }}" @selected(($isian[$item->id] ?? null) == $k)>{{ $k }}</option>@endforeach
                      </select>
                    @else
                      <span class="w-10 shrink-0 text-center font-extrabold text-teal-800">{{ $isian[$item->id] ?? '—' }}</span>
                    @endif
                  </li>
                @endforeach
              </ol>
            </div>
          </details>
      @endforeach
      @if ($bidangBuka)</div></details>@endif
    </div>
  </main>

  @if ($bisaIsi && $total > 0)
    <form method="POST" action="{{ route('dokter.rkk.simpan', ['lamaran' => $application->id]) }}" id="form-rkk" class="fixed inset-x-0 bottom-0 m-0 border-t border-teal-200 bg-white">
      @csrf
      <input type="hidden" name="isian" id="isian">
      <input type="hidden" name="sidik" value="{{ $sidik }}">
      <div class="max-w-[960px] mx-auto px-6 py-4 flex flex-wrap items-center gap-3">
        <span class="text-sm font-bold text-slate-700"><span id="terisi">0</span> / {{ $total }} terisi</span>
        <button type="submit" name="aksi" value="draf" class="ml-auto rounded-xl border border-teal-300 px-5 py-2.5 text-sm font-bold text-teal-800 hover:bg-teal-50">Simpan draf</button>
        <button type="submit" name="aksi" value="selesai" id="selesai" class="rounded-xl bg-teal-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-teal-700 disabled:cursor-not-allowed disabled:bg-slate-300">Selesaikan &amp; tanda tangan</button>
      </div>
    </form>
    <script>
      (() => {
        const kode = [...document.querySelectorAll('select.kode')];
        const wajib = document.querySelectorAll('input.wajib');
        let berubah = false;
        wajib.forEach(i => i.addEventListener('input', () => { berubah = true; hitung(); }));

        const hitung = () => {
          const terisi = kode.filter(s => s.value).length;
          document.getElementById('terisi').textContent = terisi;
          document.getElementById('selesai').disabled = terisi !== kode.length || [...wajib].some(i => !i.value.trim());
          // Jumlah butir terisi/total per kelompok dan per bidang (bidang menjumlah semua kelompok di dalamnya).
          document.querySelectorAll('#daftar details').forEach(d => {
            const isi = [...d.querySelectorAll('select.kode')];
            const label = d.querySelector('.hitung, .hitung-bidang');
            label.textContent = `(${isi.filter(s => s.value).length}/${isi.length})`;
          });
        };

        document.getElementById('daftar').addEventListener('change', e => {
          if (e.target.classList.contains('kode')) { berubah = true; hitung(); }
        });
        document.querySelectorAll('.isi-massal').forEach(tombol => tombol.addEventListener('click', () => {
          const d = tombol.closest('details');
          const nilai = d.querySelector('.massal').value;
          d.querySelectorAll('select.kode').forEach(s => { if (!s.value) { s.value = nilai; berubah = true; } });
          hitung();
        }));
        document.getElementById('form-rkk').addEventListener('submit', e => {
          if (e.submitter?.value === 'selesai' && !confirm('Selesaikan dan tanda tangani RKK? Setelah ini isian tidak bisa diubah.')) {
            e.preventDefault();
            return;
          }
          document.getElementById('isian').value = JSON.stringify(Object.fromEntries(kode.filter(s => s.value).map(s => [s.dataset.id, Number(s.value)])));
          berubah = false;
        });
        window.addEventListener('beforeunload', e => { if (berubah) e.preventDefault(); });
        hitung();
      })();
    </script>
  @endif
</div>
</x-public-layout>
