@php
    $u = auth()->user();
    $pre = $u ? ['nama' => $u->name, 'nik' => $u->nik, 'email' => $u->email, 'no_hp' => $u->phone] : [];
    $in = 'w-full rounded-xl border-2 border-slate-300 px-4 py-3.5 text-base focus:border-teal-600 focus:ring-teal-600';
    $lb = 'block text-sm font-semibold text-slate-700 mb-2';
    $sections  = \App\Support\DokterForm::sections();
    $repeaters = \App\Support\DokterForm::repeaters();

    // Ringkasan "yang wajib" dihitung dari definisi form yang sama dengan validasi server (DokterForm), jadi selalu sesuai.
    $wajibIsi = collect($sections)->flatMap(fn ($s) => $s[2])->filter(fn ($f) => $f['req'] && $f['type'] !== 'file')
        ->map(fn ($f) => $f['label'].($f['extra'] === 'spesialis' ? ' (spesialis)' : ''))->values();
    $labelBerkas = \App\Support\DokterForm::documents();
    $kunciWajib = \App\Support\DokterForm::requiredDocuments();
    $wajibBerkas = collect($kunciWajib)->map(fn ($k) => $labelBerkas[$k])->values();
    $opsiBerkas = collect($labelBerkas)->except($kunciWajib)->values();
    $tandaOpsional = '<span class="ml-1 text-xs font-normal text-slate-400">(opsional)</span>';
    // Bintang merah disusul tulisan "wajib diisi" di setiap isian yang wajib.
    $tandaWajib = '<span class="text-red-500">* <span class="text-xs font-semibold">wajib diisi</span></span>';
@endphp
<x-public-layout>
<x-slot name="title">Lamaran Dokter — Syifa Global Group</x-slot>

<div class="min-h-screen dokter-bg" x-data="{ jenis: '{{ $jenis }}' }">
  <div class="h-1 bg-gradient-to-r from-teal-800 via-teal-600 to-teal-400" aria-hidden="true"></div>
  <header class="border-b border-teal-100 bg-white">
    <div class="max-w-[1180px] mx-auto px-6 py-[14px] flex items-center gap-4">
      <img src="/logo-sgg.png" alt="Syifa Global Group" class="h-9 w-auto" width="36" height="36" />
      <div class="text-[11px] font-bold tracking-[0.06em] uppercase text-teal-800">Karir Dokter</div>
      <a href="{{ route('dokter.index') }}" class="ml-auto text-sm font-semibold text-slate-600 hover:text-teal-700"><i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i> Kembali</a>
      @auth
        <form method="POST" action="{{ route('logout') }}" class="m-0">@csrf<button class="px-4 py-2 rounded-xl border border-teal-200 text-sm font-bold text-teal-800 hover:bg-teal-50">Keluar</button></form>
      @endauth
    </div>
  </header>

  <main class="max-w-[1180px] mx-auto px-6 pt-8 pb-[72px]">
    @guest
      <div class="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
          <div class="text-sm font-bold text-amber-900">Masuk untuk mengajukan lamaran</div>
          <div class="text-sm text-amber-800/90">Formulir di bawah hanya bisa dilihat. Untuk mengisi dan mengirim, masuk atau daftar akun dokter terlebih dahulu.</div>
        </div>
        <div class="flex gap-3">
          <a href="{{ route('dokter.masuk') }}" class="px-5 py-2.5 rounded-xl border-2 border-amber-600 text-amber-800 text-sm font-bold no-underline hover:bg-white">Masuk</a>
          <a href="{{ route('dokter.daftar') }}" class="px-5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-sm font-bold no-underline">Daftar</a>
        </div>
      </div>
    @endguest

    <h1 class="m-0 text-2xl font-extrabold text-slate-800">Formulir Lamaran Dokter</h1>
    <p class="mt-1 mb-6 text-sm text-slate-500">Dokter umum melamar ke rumah sakit yang sedang membuka penerimaan. Dokter spesialis mengajukan diri langsung ke rumah sakit.</p>

    {{-- Daftar isian & berkas yang wajib, supaya pelamar bisa menyiapkan semuanya sebelum mengisi. --}}
    <section class="mb-6 rounded-2xl border border-teal-200 bg-teal-50/60 p-6" aria-label="Isian yang wajib">
      <h2 class="m-0 text-base font-extrabold text-teal-800"><i class="fa-solid fa-list-check mr-2" aria-hidden="true"></i>Yang perlu disiapkan</h2>
      <p class="mt-1 mb-4 text-sm text-slate-600">Isian bertanda <span class="font-bold text-red-500">*</span> wajib diisi; yang bertanda <i>(opsional)</i> boleh dikosongkan dan bisa dilengkapi kemudian dari halaman riwayat. Tombol Kirim aktif setelah semua yang wajib terisi.</p>
      <div class="grid gap-6 md:grid-cols-2">
        <div>
          <h3 class="m-0 mb-2 text-sm font-bold text-slate-800">Isian wajib</h3>
          <ul class="m-0 space-y-1 pl-5 text-sm text-slate-700">
            <li>Rumah sakit tujuan</li>
            <li x-show="jenis==='spesialis'" x-cloak>Spesialisasi (pilih rumah sakit dulu)</li>
            @foreach ($wajibIsi as $label)<li>{{ $label }}</li>@endforeach
            <li>Alamat: provinsi dan kota/kabupaten</li>
            <li>Riwayat pendidikan, minimal satu baris (jenjang, institusi, program, tahun lulus)</li>
            <li>Pernyataan data benar (dicentang)</li>
          </ul>
        </div>
        <div>
          <h3 class="m-0 mb-2 text-sm font-bold text-slate-800">Berkas wajib <span class="font-normal text-slate-500">(PDF/JPG/PNG)</span></h3>
          <ul class="m-0 space-y-1 pl-5 text-sm text-slate-700">@foreach ($wajibBerkas as $label)<li>{{ $label }}</li>@endforeach</ul>
          <h3 class="mt-4 mb-2 text-sm font-bold text-slate-800">Berkas opsional</h3>
          <p class="m-0 text-sm text-slate-600">{{ $opsiBerkas->implode(', ') }}.</p>
        </div>
      </div>
    </section>

    <form x-data="{ ok: false, guest: {{ auth()->check() ? 'false' : 'true' }} }" x-init="setInterval(() => ok = $el.checkValidity(), 300)" method="POST" action="{{ route('dokter.kirim') }}" enctype="multipart/form-data" class="space-y-8">
      @csrf
      @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700"><ul class="m-0 pl-5">@foreach ($errors->all() as $er)<li>{{ $er }}</li>@endforeach</ul></div>
      @endif
      {{-- Jenis dokter: umum = RS yang buka penerimaan, spesialis = melamar langsung ke RS --}}
      <section class="rounded-2xl bg-white border border-teal-100 p-8">
        <div class="inline-flex rounded-xl bg-teal-50 p-1 mb-4" role="tablist">
          <button type="button" @click="jenis='umum'" :class="jenis==='umum' ? 'bg-teal-600 text-white' : 'text-teal-800'" class="px-4 py-2 rounded-lg text-sm font-bold">Dokter Umum</button>
          <button type="button" @click="jenis='spesialis'" :class="jenis==='spesialis' ? 'bg-teal-600 text-white' : 'text-teal-800'" class="px-4 py-2 rounded-lg text-sm font-bold">Dokter Spesialis</button>
        </div>
        <input type="hidden" name="jenis" :value="jenis">
        {{-- Tamu: formulir hanya bisa dilihat; fieldset disabled mematikan semua isian di dalamnya (tab jenis tetap bisa dipilih). --}}
        <fieldset class="m-0 min-w-0 border-0 p-0 disabled:pointer-events-none disabled:opacity-60" @disabled(auth()->guest())>
        <div x-show="jenis==='umum'">
          <label class="{{ $lb }}">Rumah sakit yang membuka penerimaan {!! $tandaWajib !!}</label>
          <x-dokter.hospital-picker :hospitals="$umumOpen" when="jenis==='umum'" />
          @if ($umumOpen->isEmpty())<p class="mt-2 text-xs text-slate-500">Penerimaan dokter umum sedang ditutup di semua rumah sakit.</p>@endif
        </div>
        {{-- Urutan: rumah sakit dulu, baru spesialisasi. `rs` mengikuti pilihan kartu rumah sakit (event change naik ke sini). --}}
        <div x-show="jenis==='spesialis'" x-cloak class="space-y-6" x-data="{ rs: '{{ old('company_id') }}' }"
             x-on:change="if ($event.target.name === 'company_id') rs = $event.target.value">
          <div>
            <label class="{{ $lb }}">1. Rumah sakit tujuan {!! $tandaWajib !!}</label>
            <x-dokter.hospital-picker :hospitals="$hospitals" when="jenis==='spesialis'" />
          </div>
          {{-- Spesialisasi dari master HRIS; yang tidak ada di daftar lewat "Lainnya" lalu diketik (tidak dicegah).
               Bila daftar tidak terbaca, langsung ke isian ketik. Terkunci sampai rumah sakit dipilih. --}}
          <div class="md:max-w-[50%]" x-data="{ pilihan: '{{ old('specialty_id', $daftarSpesialis->isEmpty() ? 'lainnya' : '') }}' }" :class="rs ? '' : 'opacity-60'">
            <label for="specialty_id" class="{{ $lb }}">2. Spesialisasi {!! $tandaWajib !!}</label>
            <p class="-mt-1 mb-2 text-xs text-amber-700" x-show="!rs" x-cloak>Pilih rumah sakit tujuan dulu, baru spesialisasi bisa dipilih.</p>
            <select id="specialty_id" name="specialty_id" x-model="pilihan" class="{{ $in }}" required :disabled="jenis!=='spesialis' || !rs">
              <option value="">— Pilih —</option>
              @foreach ($daftarSpesialis as $id => $nama)<option value="{{ $id }}" @selected(old('specialty_id') == $id)>{{ $nama }}</option>@endforeach
              <option value="lainnya" @selected(old('specialty_id', $daftarSpesialis->isEmpty() ? 'lainnya' : '') === 'lainnya')>Lainnya (tidak ada di daftar)</option>
            </select>
            <input type="text" name="spesialisasi_lain" value="{{ old('spesialisasi_lain') }}" maxlength="150" aria-label="Spesialisasi lainnya" placeholder="Ketik spesialisasi Anda"
              class="{{ $in }} mt-3" x-show="pilihan==='lainnya'" x-cloak :required="jenis==='spesialis' && pilihan==='lainnya'" :disabled="jenis!=='spesialis' || !rs || pilihan!=='lainnya'">
          </div>
        </div>
        </fieldset>
      </section>

      <fieldset class="m-0 min-w-0 space-y-8 border-0 p-0 disabled:pointer-events-none disabled:opacity-60" @disabled(auth()->guest())>
      @foreach ($sections as [$title, $icon, $fields])
        <section class="rounded-2xl bg-white border border-teal-100 p-8">
          <h2 class="m-0 mb-6 text-lg font-extrabold text-teal-800"><i class="fa-solid {{ $icon }} mr-2" aria-hidden="true"></i>{{ $title }}</h2>
          <div class="grid gap-x-6 gap-y-7 md:grid-cols-6">
            @foreach ($fields as $fl)
              <div class="{{ $fl['type'] === 'textarea' ? 'md:col-span-6' : (in_array($fl['name'], ['gelar_depan', 'nama', 'gelar_belakang']) ? 'md:col-span-2' : 'md:col-span-3') }}" @if($fl['extra'] === 'spesialis') x-show="jenis==='spesialis'" @endif>
                <label class="{{ $lb }}">{{ $fl['label'] }} @if($fl['req']){!! $tandaWajib !!}@else{!! $tandaOpsional !!}@endif</label>
                @if ($fl['type'] === 'select')
                  <select name="{{ $fl['name'] }}" class="{{ $in }}" @required($fl['req']) @if($fl['extra'] === 'spesialis') :disabled="jenis!=='spesialis'" @endif>
                    <option value="">— Pilih —</option>@foreach ($fl['opts'] as $op)<option>{{ $op }}</option>@endforeach
                  </select>
                @elseif ($fl['type'] === 'textarea')
                  <textarea name="{{ $fl['name'] }}" rows="2" class="{{ $in }}" @required($fl['req'])></textarea>
                @elseif ($fl['type'] === 'file')
                  <input type="file" name="{{ $fl['name'] }}" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-teal-600 file:px-4 file:py-3 file:text-white file:font-semibold" @required($fl['req'])>
                  <p class="mt-2 mb-0 text-xs text-slate-500">Format: PDF, JPG, JPEG, PNG &middot; Maks. 5 MB</p>
                @else
                  <input type="{{ $fl['type'] }}" name="{{ $fl['name'] }}" value="{{ $pre[$fl['name']] ?? '' }}" class="{{ $in }}" @required($fl['req']) @if($fl['extra'] === 'spesialis') :disabled="jenis!=='spesialis'" @endif>
                @endif
              </div>
            @endforeach
          </div>
          @if ($title === 'Identitas')
            <x-wilayah-picker prefix="dokter_" :count="2" accent="teal" :big="true" class="mt-7 gap-x-6 gap-y-7" />
            <div class="mt-7">
              <label class="{{ $lb }}">Pas foto {!! $tandaWajib !!}</label>
              <input type="file" name="pas_foto" accept=".jpg,.jpeg,.png" required class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-teal-600 file:px-4 file:py-3 file:text-white file:font-semibold">
              <p class="mt-2 mb-0 text-xs text-slate-500">Format: JPG, JPEG, PNG &middot; Maks. 2 MB</p>
            </div>
          @endif
        </section>
      @endforeach

      @foreach ($repeaters as [$key, $title, $icon, $cols, $wajib])
        <section class="rounded-2xl bg-white border border-teal-100 p-8" x-data="{ rows: [0] }">
          <h2 class="m-0 mb-6 text-lg font-extrabold text-teal-800"><i class="fa-solid {{ $icon }} mr-2" aria-hidden="true"></i>{{ $title }}</h2>
          <template x-for="(r, idx) in rows" :key="r">
            <div class="mb-4 rounded-xl border border-slate-200 p-4">
              <div class="grid gap-x-6 gap-y-7 md:grid-cols-2">
                @foreach ($cols as $c)
                  <div>
                    <label class="{{ $lb }}">{{ $c[1] }} @if(in_array($c[0], $wajib)){!! $tandaWajib !!}@else{!! $tandaOpsional !!}@endif</label>
                    <input type="{{ $c[2] ?? 'text' }}" :name="'{{ $key }}['+idx+'][{{ $c[0] }}]'" class="{{ $in }}" @required(in_array($c[0], $wajib))>
                  </div>
                @endforeach
                <div>
                  <label class="{{ $lb }}">Berkas pendukung {!! $tandaOpsional !!}</label>
                  <input type="file" :name="'{{ $key }}['+idx+'][berkas]'" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-teal-600 file:px-4 file:py-3 file:text-white file:font-semibold">
                  <p class="mt-2 mb-0 text-xs text-slate-500">Format: PDF, JPG, JPEG, PNG &middot; Maks. 5 MB</p>
                </div>
              </div>
              <button type="button" x-show="rows.length > 1" @click="rows.splice(idx,1)" class="mt-3 text-xs font-semibold text-red-600">Hapus baris</button>
            </div>
          </template>
          <button type="button" @click="rows.push(Date.now())" class="w-full py-3 rounded-xl border-2 border-dashed border-teal-700 bg-teal-50 hover:bg-teal-100 text-sm font-bold text-teal-700 transition-colors"><i class="fa-solid fa-plus text-xs" aria-hidden="true"></i> Tambah</button>
        </section>
      @endforeach
      </fieldset>

      @auth
      <section class="rounded-2xl bg-white border border-teal-100 p-8">
        <label class="flex items-start gap-3 text-sm text-slate-700">
          <input type="checkbox" required class="mt-1 rounded border-2 border-slate-300 text-teal-600 focus:ring-teal-600">
          <span>Saya menyatakan data benar, mematuhi kode etik kedokteran, dan tidak sedang menjalani sanksi pelanggaran etik. {!! $tandaWajib !!}</span>
        </label>
      </section>

      <div class="text-center"><button type="submit" :disabled="!ok || guest" class="px-8 py-3 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-sm font-bold transition-colors disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-teal-600">Kirim lamaran</button></div>
      @endauth
    </form>
  </main>
</div>
</x-public-layout>
