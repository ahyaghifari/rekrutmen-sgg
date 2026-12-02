{{-- Satu baris berkas di halaman riwayat dokter: status, tautan unduh, dan form unggah / ganti.
     Variabel: $key, $label, $wajib, $application. --}}
@php
  $berkas = ($application->files ?? [])[$key] ?? null;
  // Pas foto: gambar saja, maks. 2 MB. Harus sama dengan validasi di DokterPortalController.
  $foto = $key === 'pas_foto';
@endphp
<li class="py-4 flex flex-wrap items-center gap-x-4 gap-y-3">
  <div class="flex items-center gap-3 min-w-[220px] flex-1">
    <i class="fa-solid {{ $berkas ? 'fa-circle-check text-teal-600' : 'fa-circle text-slate-300' }}" aria-hidden="true"></i>
    <div>
      <div class="text-sm font-semibold text-slate-800">{{ $label }} @if ($wajib)<span class="text-red-500">*</span>@endif</div>
      @if ($berkas)
        <a href="{{ route('dokter.berkas', [$key, 'lamaran' => $application->id]) }}"class="text-[12.5px] font-semibold text-teal-700 hover:underline">{{ $berkas['name'] }}</a>
      @else
        <div class="text-[12.5px] text-slate-400">Belum diunggah</div>
      @endif
    </div>
  </div>
  @unless ($application->terkunci())
    <form method="POST" action="{{ route('dokter.dokumen', [$key, 'lamaran' => $application->id]) }}" enctype="multipart/form-data" class="m-0" x-data="{ f: false }">
      @csrf
      <div class="flex items-center gap-2">
        <input type="file" name="berkas" aria-label="{{ $label }}" accept="{{ $foto ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png' }}" required @change="f = $event.target.files.length > 0"
          class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-teal-600 file:px-4 file:py-2.5 file:text-white file:font-semibold max-w-[260px]">
        <button type="submit" x-show="f" x-cloak class="px-4 py-2.5 rounded-lg border-2 border-teal-600 text-teal-700 text-sm font-bold hover:bg-teal-50">{{ $berkas ? 'Ganti' : 'Unggah' }}</button>
      </div>
      <p class="mt-2 mb-0 text-xs text-slate-500">Format: {{ $foto ? 'JPG, JPEG, PNG · Maks. 2 MB' : 'PDF, JPG, JPEG, PNG · Maks. 5 MB' }}</p>
    </form>
  @endunless
</li>
