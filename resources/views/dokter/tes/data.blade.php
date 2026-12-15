{{-- Bagian 1 tes dokter umum: tanpa batas waktu. Tempel & seret-lepas diblokir (pencegahan saja). --}}
@php
    $in = 'w-full rounded-xl border-2 border-slate-300 px-4 py-3 text-sm focus:border-teal-600 focus:ring-teal-600';
    $n = 0;
@endphp
<x-public-layout>
<x-slot name="title">Tes Seleksi: Bagian 1</x-slot>

<div class="min-h-screen dokter-bg">
  <div class="h-1 bg-gradient-to-r from-teal-800 via-teal-600 to-teal-400" aria-hidden="true"></div>
  <main class="max-w-[860px] mx-auto px-6 pt-8 pb-[72px] space-y-5" x-data="{ tolak: false, cegah() { this.tolak = true; setTimeout(() => this.tolak = false, 2000) } }">
    <div>
      <a href="{{ route('dokter.riwayat', ['lamaran' => $application->id]) }}" class="text-sm font-semibold text-slate-600 hover:text-teal-700"><i class="fa-solid fa-arrow-left text-xs" aria-hidden="true"></i> Kembali</a>
      <h1 class="mt-3 mb-1 text-2xl font-extrabold text-slate-800">Bagian 1. Data diri, pengalaman, dan kecocokan</h1>
      <p class="m-0 text-sm text-slate-500">Tanpa batas waktu. Kolom bertanda <span class="text-red-500">*</span> wajib diisi. Isian harus diketik, tempel tidak diizinkan.</p>
    </div>

    @if ($errors->any())
      <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
        @foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach
      </div>
    @endif

    <div x-show="tolak" x-cloak class="fixed bottom-4 left-1/2 z-50 -translate-x-1/2 rounded-xl bg-slate-800 px-4 py-2 text-sm font-semibold text-white" role="status">Tempel tidak diizinkan</div>

    <form method="POST" action="{{ route('dokter.tes.data', ['lamaran' => $application->id]) }}" class="space-y-5"
          @paste.prevent="cegah()" @drop.prevent="cegah()" autocomplete="off">
      @csrf
      @foreach ($bagian as $g)
        <section class="rounded-2xl bg-white border border-teal-100 p-6 space-y-5">
          <h2 class="m-0 text-lg font-extrabold text-teal-800">{{ $g['judul'] }}</h2>
          @foreach ($g['isian'] as $f)
            @php
                $id = $f['id'];
                $val = old($id, $isi[$id] ?? ($f['type'] === 'check' || $f['type'] === 'table' ? [] : ''));
            @endphp
            <div>
              <label @if (! in_array($f['type'], ['radio', 'check', 'table'])) for="{{ $id }}" @endif class="block text-sm font-semibold text-slate-700 mb-1">
                {{ ++$n }}. {{ $f['label'] }} @if ($f['wajib'])<span class="text-red-500">*</span>@endif
              </label>
              @if (! empty($f['hint']))<p class="m-0 mb-2 text-xs text-slate-500">{{ $f['hint'] }}</p>@endif

              @if ($f['type'] === 'table')
                <div x-data="{ baris: {{ \Illuminate\Support\Js::from(array_values($val) ?: [array_fill(0, count($f['cols']), '')]) }} }" class="space-y-2">
                  <template x-for="(r, i) in baris" :key="i">
                    <div class="grid gap-2 sm:grid-cols-4">
                      @foreach ($f['cols'] as $c => $kolom)
                        <input type="text" class="{{ $in }}" placeholder="{{ $kolom }}" aria-label="{{ $kolom }}" maxlength="255"
                               :name="`{{ $id }}[${i}][{{ $c }}]`" x-model="r[{{ $c }}]" />
                      @endforeach
                    </div>
                  </template>
                  <button type="button" @click="baris.push(Array({{ count($f['cols']) }}).fill(''))" class="rounded-lg border border-teal-200 px-3 py-1.5 text-xs font-bold text-teal-800">+ Tambah baris</button>
                </div>
              @elseif ($f['type'] === 'radio' || $f['type'] === 'check')
                <div class="flex flex-wrap gap-2">
                  @foreach ($f['opts'] as $o)
                    <label class="flex items-center gap-2 rounded-xl border-2 border-slate-200 px-4 py-2 text-sm cursor-pointer has-[:checked]:border-teal-600 has-[:checked]:bg-teal-50">
                      <input type="{{ $f['type'] === 'radio' ? 'radio' : 'checkbox' }}" name="{{ $id }}{{ $f['type'] === 'check' ? '[]' : '' }}" value="{{ $o }}"
                             @checked($f['type'] === 'check' ? in_array($o, (array) $val) : $val === $o) class="text-teal-600 focus:ring-teal-600" />
                      {{ $o }}
                    </label>
                  @endforeach
                </div>
              @elseif ($f['type'] === 'area')
                <textarea id="{{ $id }}" name="{{ $id }}" rows="3" maxlength="3000" class="{{ $in }}">{{ $val }}</textarea>
              @else
                <input id="{{ $id }}" name="{{ $id }}" type="{{ $f['type'] === 'date' ? 'date' : 'text' }}" value="{{ $val }}" class="{{ $in }}" />
              @endif
              @error($id)<p class="m-0 mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
            </div>
          @endforeach
        </section>
      @endforeach

      <button class="w-full rounded-xl bg-teal-600 py-3.5 text-sm font-bold text-white hover:bg-teal-700">Simpan Bagian 1</button>
    </form>
  </main>
</div>
</x-public-layout>
