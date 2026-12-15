{{-- Kartu "Tes Seleksi" di riwayat (dokter umum). $tes = ['boleh' => bool, 'berjalan' => bool]. --}}
@php
    $param = ['lamaran' => $application->id];
    $selesai = (bool) $application->tes_selesai_at;
    $langkah = [
        ['Bagian 1', 'Data dan kecocokan (tanpa batas waktu)', (bool) $application->seleksi],
        ['Bagian 2', 'Gambaran diri / DISC (24 nomor)', $selesai],
        ['Bagian 3', 'Kompetensi klinis (30 soal)', $selesai],
    ];
@endphp
<section id="tes" class="rounded-2xl bg-white border border-teal-100 p-8" x-data="{ tanya: {{ session('tanya_mulai') ? 'true' : 'false' }}, diterima: {{ session('tes_terkirim') ? 'true' : 'false' }} }">
  <h2 class="m-0 mb-5 text-lg font-extrabold text-teal-800"><i class="fa-solid fa-stethoscope mr-2" aria-hidden="true"></i>Tes Seleksi</h2>
  <ul class="m-0 mb-5 list-none space-y-2 p-0 text-sm">
    @foreach ($langkah as [$judul, $isi, $beres])
      <li class="flex items-center gap-3">
        <i class="fa-{{ $beres ? 'solid fa-circle-check text-teal-600' : 'regular fa-circle text-slate-300' }}" aria-hidden="true"></i>
        <span><strong class="text-slate-800">{{ $judul }}</strong> <span class="text-slate-500">{{ $isi }}</span></span>
      </li>
    @endforeach
  </ul>

  @if ($selesai)
    <p class="m-0 rounded-xl bg-teal-50 p-4 text-sm font-semibold text-teal-800">Tes sudah kami terima pada {{ $application->tes_selesai_at->translatedFormat('d F Y, H:i') }}.{{ $application->status === 'tinjau_tes' ? ' Hasilnya sedang ditinjau rumah sakit; kami akan menginformasikan kabar selanjutnya.' : '' }}</p>
  @elseif (! $tes['boleh'])
    <p class="m-0 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">Tes tidak bisa dikerjakan pada tahap ini.</p>
  @elseif ($tes['berjalan'])
    <p class="m-0 mb-3 text-sm font-semibold text-red-700">Tes sedang berjalan, waktu terus dihitung.</p>
    <a href="{{ route('dokter.tes.kerjakan', $param) }}" class="inline-block rounded-xl bg-teal-600 px-5 py-2.5 text-sm font-bold text-white no-underline hover:bg-teal-700">Lanjutkan Tes</a>
  @else
    <p class="m-0 mb-3 text-sm text-slate-600">Bagian 2 dan 3 dikerjakan berurutan dalam <strong>30 menit</strong> dan tidak bisa dijeda.</p>
    <div class="flex flex-wrap gap-2">
      <a href="{{ route('dokter.tes', $param) }}" class="rounded-xl border border-teal-200 px-5 py-2.5 text-sm font-bold text-teal-800 no-underline hover:bg-teal-50">{{ $application->seleksi ? 'Ubah Bagian 1' : 'Isi Bagian 1' }}</a>
      @if ($application->seleksi)
        <button type="button" @click="tanya = true" class="rounded-xl bg-teal-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-teal-700">Mulai Bagian 2</button>
      @endif
    </div>

    {{-- Peringatan sebelum timer berjalan. --}}
    <div x-show="tanya" x-cloak class="fixed inset-0 z-[100] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Mulai kerjakan?">
      <div class="absolute inset-0 bg-slate-900/50" @click="tanya = false"></div>
      <div class="relative w-full max-w-[420px] rounded-2xl bg-white p-6">
        <div class="mb-3 text-2xl font-extrabold text-slate-800">Mulai kerjakan?</div>
        <p class="m-0 mb-6 text-base leading-relaxed text-slate-600">Anda punya <strong>30 menit</strong> untuk Bagian 2 dan 3. Waktu terus berjalan walaupun halaman ditutup.</p>
        <p class="m-0 mb-6 rounded-xl bg-amber-50 px-4 py-3 text-sm leading-relaxed text-amber-800">Pastikan perangkat, jaringan internet, dan alat yang Anda gunakan sudah dalam kondisi siap sebelum memulai (baterai cukup, sinyal stabil).</p>
        <form method="POST" action="{{ route('dokter.tes.mulai', $param) }}" class="m-0 flex justify-end gap-2">
          @csrf
          <button type="button" @click="tanya = false" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-bold text-slate-600">Nanti</button>
          <button class="rounded-xl bg-teal-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-teal-700">Mulai Sekarang</button>
        </form>
      </div>
    </div>
  @endif

  {{-- Tanda terima sesudah Bagian 2 & 3 dikirim. --}}
  @if (session('tes_terkirim'))
    <div x-show="diterima" x-cloak class="fixed inset-0 z-[100] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Jawaban diterima" @keydown.escape.window="diterima = false">
      <div class="absolute inset-0 bg-slate-900/50" @click="diterima = false"></div>
      <div class="relative w-full max-w-[400px] rounded-2xl bg-white p-6 text-center">
        <i class="fa-solid fa-circle-check text-5xl text-teal-600" aria-hidden="true"></i>
        <div class="mt-3 mb-2 text-lg font-extrabold text-slate-800">Jawaban Anda sudah diterima</div>
        <p class="m-0 mb-5 text-sm leading-relaxed text-slate-600">Terima kasih telah mengerjakan Tes Seleksi. Mohon tunggu kabar selanjutnya, yang akan kami sampaikan melalui email maupun portal ini.</p>
        <button type="button" @click="diterima = false" class="w-full rounded-xl bg-teal-600 py-3 text-sm font-bold text-white hover:bg-teal-700">Mengerti</button>
      </div>
    </div>
  @endif
</section>
