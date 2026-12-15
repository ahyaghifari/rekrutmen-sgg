{{-- Bagian 2 (DISC) & 3 (kompetensi): satu timer, tiap jawaban langsung disimpan. Kunci jawaban tidak ada di halaman ini. --}}
@php
    $param = ['lamaran' => $application->id];
    $soal = $kompetensi->questions->sortBy(fn ($q) => [$q->section?->sort_order, $q->sort_order])->values();
    $nomor = $disc->questions->sortBy(fn ($q) => [$q->section?->sort_order, $q->sort_order])->groupBy('quiz_section_id')->values();
    $idKompetensi = $soal->pluck('id')->values();
    $pasanganDisc = $nomor->map(fn ($p) => $p->pluck('id')->values())->values();
@endphp
<x-public-layout>
<x-slot name="title">Tes Seleksi Dokter Umum</x-slot>

<div class="min-h-screen dokter-bg"
     x-data="{
        tab: 'disc',
        jawaban: {{ \Illuminate\Support\Js::from((object) $jawaban->all()) }},
        idKompetensi: {{ \Illuminate\Support\Js::from($idKompetensi) }},
        pasangan: {{ \Illuminate\Support\Js::from($pasanganDisc) }},
        {{-- Batas waktu dihitung dari sisa detik server, supaya jam komputer peserta tidak berpengaruh. --}}
        batas: Date.now() + {{ (int) max(0, now()->diffInSeconds($application->tes_deadline_at)) }} * 1000,
        sisa: {{ (int) max(0, now()->diffInSeconds($application->tes_deadline_at)) }},
        antre: {}, proses: null, info: '', tolak: false, konfirmasi: false, dikirim: false,
        init() {
            setInterval(() => {
                this.sisa = Math.max(0, Math.round((this.batas - Date.now()) / 1000));
                if (this.sisa <= 0) this.selesai();
            }, 1000);
            setInterval(() => this.kirimAntre(), 5000);
        },
        {{-- Layar penuh wajib dipicu klik peserta (aturan browser), jadi lewat tombol di header; status mengikuti Esc/keluar manual. --}}
        penuh: !! document.fullscreenElement,
        layarPenuh() {
            if (document.fullscreenElement) document.exitFullscreen();
            else document.documentElement.requestFullscreen?.().catch(() => {});
        },
        cegah() { this.tolak = true; setTimeout(() => this.tolak = false, 2000) },
        simpan(id) { this.antre[id] = true; this.kirimAntre(); },
        {{-- Satu pengirim saja supaya urutan jawaban tidak tertukar; yang gagal tetap di antrean. --}}
        kirimAntre() {
            if (this.proses) return this.proses;
            this.proses = (async () => {
                let id;
                while ((id = Object.keys(this.antre)[0])) {
                    delete this.antre[id];
                    try {
                        const res = await fetch({{ \Illuminate\Support\Js::from(route('dokter.tes.jawab', $param)) }}, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': {{ \Illuminate\Support\Js::from(csrf_token()) }} },
                            body: JSON.stringify({ soal: id, nilai: this.jawaban[id] || null }),
                        });
                        if (! res.ok) throw new Error(res.status);
                        this.info = 'Tersimpan ' + new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                    } catch (e) {
                        this.antre[id] = true;
                        this.info = 'Belum tersimpan, dicoba lagi. Periksa koneksi internet.';
                        break;
                    }
                }
            })().finally(() => this.proses = null);
            return this.proses;
        },
        {{-- DISC: satu pernyataan tidak boleh sekaligus P dan K; pilihan di kolom lawan dilepas (sama seperti formulir aslinya). --}}
        disc(id, lawan) {
            if (this.jawaban[lawan] === this.jawaban[id]) { this.jawaban[lawan] = ''; }
            this.simpan(id);
        },
        terjawab() { return this.idKompetensi.filter(k => (this.jawaban[k] || '').trim()).length; },
        discLengkap() { return this.pasangan.filter(p => this.jawaban[p[0]] && this.jawaban[p[1]]).length; },
        {{-- Berurutan: Bagian 3 (kompetensi) terbuka setelah semua nomor Bagian 2 (DISC) lengkap; kirim setelah Bagian 3 lengkap. --}}
        bagian2Lengkap() { return this.discLengkap() === this.pasangan.length; },
        bagian3Lengkap() { return this.terjawab() === this.idKompetensi.length; },
        buka(tab) { this.tab = tab; window.scrollTo(0, 0); },
        async selesai() {
            if (this.dikirim) return;
            this.dikirim = true;
            await Promise.race([this.kirimAntre(), new Promise(r => setTimeout(r, 4000))]);
            this.$refs.selesai.submit();
        },
     }"
     @fullscreenchange.document="penuh = !! document.fullscreenElement"
     @paste.prevent="cegah()" @drop.prevent="cegah()">

  <header class="sticky top-0 z-40 border-b border-teal-100 bg-white">
    <div class="max-w-[1100px] mx-auto px-6 py-3 flex items-center justify-between gap-4">
      <div class="min-w-0">
        <div class="truncate text-sm font-extrabold text-slate-800">Tes Seleksi Dokter Umum</div>
        <div class="text-xs text-slate-500" role="status" x-text="info"></div>
      </div>
      <button type="button" @click="layarPenuh()" class="ml-auto shrink-0 rounded-xl border border-teal-200 px-3 py-2 text-xs font-bold text-teal-800 hover:bg-teal-50"
              x-text="penuh ? 'Keluar layar penuh' : 'Layar penuh'"></button>
      <div class="text-right shrink-0">
        <div class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Sisa waktu</div>
        <div class="text-2xl font-extrabold tabular-nums" :class="sisa < 300 ? 'text-red-600' : 'text-teal-800'"
             x-text="String(Math.floor(sisa / 60)).padStart(2, '0') + ':' + String(sisa % 60).padStart(2, '0')"></div>
      </div>
    </div>
    <div class="max-w-[1100px] mx-auto px-6 flex gap-2 pb-2">
      <button type="button" @click="buka('disc')" class="rounded-xl px-4 py-2 text-sm font-bold"
              :class="tab === 'disc' ? 'bg-teal-600 text-white' : 'bg-teal-50 text-teal-800'">
        Bagian 2: DISC <span x-text="discLengkap() + '/' + pasangan.length"></span>
      </button>
      <button type="button" @click="buka('kompetensi')" :disabled="! bagian2Lengkap()" :title="bagian2Lengkap() ? '' : 'Lengkapi semua nomor Bagian 2 dulu'"
              class="rounded-xl px-4 py-2 text-sm font-bold disabled:opacity-40 disabled:cursor-not-allowed"
              :class="tab === 'kompetensi' ? 'bg-teal-600 text-white' : 'bg-teal-50 text-teal-800'">
        <i class="fa-solid fa-lock mr-1" x-show="! bagian2Lengkap()" aria-hidden="true"></i>Bagian 3: Kompetensi <span x-text="terjawab() + '/' + idKompetensi.length"></span>
      </button>
    </div>
  </header>

  <div x-show="tolak" x-cloak class="fixed bottom-4 left-1/2 z-50 -translate-x-1/2 rounded-xl bg-slate-800 px-4 py-2 text-sm font-semibold text-white" role="status">Tempel tidak diizinkan</div>

  <main class="max-w-[1100px] mx-auto px-6 py-6">
    <div x-show="tab === 'kompetensi'" class="grid gap-4 lg:grid-cols-[1fr_220px] items-start">
      <div class="space-y-4">
        @foreach ($soal as $i => $q)
          @if ($i === 0 || $soal[$i - 1]->quiz_section_id !== $q->quiz_section_id)
            <h2 class="m-0 pt-2 text-sm font-extrabold uppercase tracking-wide text-teal-800">{{ $q->section?->name }}</h2>
          @endif
          <fieldset id="soal-{{ $i + 1 }}" class="m-0 scroll-mt-40 rounded-2xl border border-teal-100 bg-white p-5">
            <div class="mb-3 text-sm font-semibold text-slate-800">{{ $i + 1 }}. {{ $q->question }}</div>
            @if (empty($q->options))
              <textarea rows="3" maxlength="2000" autocomplete="off" aria-label="Jawaban soal {{ $i + 1 }}"
                        class="w-full rounded-xl border-2 border-slate-300 px-4 py-3 text-sm focus:border-teal-600 focus:ring-teal-600"
                        x-model="jawaban['{{ $q->id }}']" @input.debounce.800ms="simpan('{{ $q->id }}')" @blur="simpan('{{ $q->id }}')"></textarea>
            @else
              <div class="space-y-2">
                @foreach ($q->options as $o => $opsi)
                  <label class="flex gap-3 rounded-xl border-2 border-slate-200 px-4 py-3 text-sm cursor-pointer has-[:checked]:border-teal-600 has-[:checked]:bg-teal-50">
                    <input type="radio" name="s{{ $q->id }}" value="{{ $opsi }}" x-model="jawaban['{{ $q->id }}']" @change="simpan('{{ $q->id }}')" class="mt-0.5 text-teal-600 focus:ring-teal-600" />
                    <span class="font-bold text-slate-500">{{ chr(65 + $o) }}.</span><span>{{ $opsi }}</span>
                  </label>
                @endforeach
              </div>
            @endif
          </fieldset>
        @endforeach

        <p class="m-0 text-center text-sm font-semibold text-amber-700" x-show="! bagian3Lengkap()" x-text="(idKompetensi.length - terjawab()) + ' soal belum dijawab.'"></p>
        <button type="button" @click="konfirmasi = true" :disabled="! bagian3Lengkap()" class="w-full rounded-xl bg-teal-600 py-3.5 text-sm font-bold text-white disabled:opacity-40 disabled:cursor-not-allowed">Kirim Tes</button>
      </div>

      <nav class="sticky top-40 hidden rounded-2xl border border-teal-100 bg-white p-4 lg:block" aria-label="Nomor soal">
        <div class="grid grid-cols-5 gap-2">
          @foreach ($soal as $i => $q)
            <a href="#soal-{{ $i + 1 }}" class="flex h-8 items-center justify-center rounded-lg border text-xs font-bold no-underline"
               :class="(jawaban['{{ $q->id }}'] || '').trim() ? 'border-teal-600 bg-teal-600 text-white' : 'border-slate-200 text-slate-500'">{{ $i + 1 }}</a>
          @endforeach
        </div>
      </nav>
    </div>

    <div x-show="tab === 'disc'" x-cloak>
      {{-- Dua pilihan ditonjolkan berwarna supaya tidak tertukar; teksnya tetap dari instruksi kuis (di-escape dulu). --}}
      <p class="mt-0 mb-4 text-base leading-loose text-slate-700">{!! strtr(e($disc->instructions), [
          'PALING TIDAK (K)' => '<strong class="whitespace-nowrap rounded-lg bg-teal-600 px-2.5 py-1 font-extrabold text-white">PALING TIDAK (K)</strong>',
          'PALING (P)' => '<strong class="whitespace-nowrap rounded-lg bg-amber-600 px-2.5 py-1 font-extrabold text-white">PALING (P)</strong>',
      ]) !!}</p>
      <div class="mx-auto max-w-[720px] space-y-3">
        @foreach ($nomor as $i => $pasang)
          @php [$p, $k] = [$pasang->values()[0], $pasang->values()[1]]; @endphp
          <div class="rounded-2xl border border-teal-100 bg-white p-4">
            <div class="grid grid-cols-[1fr_40px_40px] items-center gap-x-1 gap-y-2 text-sm">
              <div class="font-extrabold text-teal-800">{{ $i + 1 }}</div>
              <div class="rounded-lg bg-amber-600 py-1 text-center text-sm font-extrabold text-white">P</div>
              <div class="rounded-lg bg-teal-600 py-1 text-center text-sm font-extrabold text-white">K</div>
              @foreach ($p->options as $opsi)
                <div>{{ $opsi }}</div>
                <label class="flex justify-center rounded-lg bg-amber-100 py-1 cursor-pointer"><input type="radio" name="s{{ $p->id }}" value="{{ $opsi }}" x-model="jawaban['{{ $p->id }}']" @change="disc('{{ $p->id }}', '{{ $k->id }}')" aria-label="P: {{ $opsi }}" class="h-5 w-5 text-amber-600 focus:ring-amber-600" /></label>
                <label class="flex justify-center rounded-lg bg-teal-100 py-1 cursor-pointer"><input type="radio" name="s{{ $k->id }}" value="{{ $opsi }}" x-model="jawaban['{{ $k->id }}']" @change="disc('{{ $k->id }}', '{{ $p->id }}')" aria-label="K: {{ $opsi }}" class="h-5 w-5 text-teal-600" /></label>
              @endforeach
            </div>
          </div>
        @endforeach
      </div>
      <p class="mt-4 mb-0 text-center text-sm font-semibold text-amber-700" x-show="! bagian2Lengkap()" x-text="(pasangan.length - discLengkap()) + ' nomor belum lengkap (pilih P dan K). Lengkapi semua untuk membuka Bagian 3.'"></p>
      <button type="button" @click="buka('kompetensi')" :disabled="! bagian2Lengkap()" class="mt-3 w-full rounded-xl bg-teal-600 py-3.5 text-sm font-bold text-white disabled:opacity-40 disabled:cursor-not-allowed">Lanjut ke Bagian 3</button>
    </div>
  </main>

  <form x-ref="selesai" method="POST" action="{{ route('dokter.tes.selesai', $param) }}" class="hidden">@csrf</form>

  <div x-show="konfirmasi" x-cloak class="fixed inset-0 z-[100] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Kirim tes?">
    <div class="absolute inset-0 bg-slate-900/50" @click="konfirmasi = false"></div>
    <div class="relative w-full max-w-[400px] rounded-2xl bg-white p-6">
      <div class="mb-2 text-lg font-extrabold text-slate-800">Kirim tes?</div>
      <p class="m-0 mb-5 text-sm text-slate-600">
        Kompetensi <strong x-text="terjawab() + '/' + idKompetensi.length"></strong>, DISC <strong x-text="discLengkap() + '/' + pasangan.length"></strong> terjawab.
        Setelah dikirim, jawaban tidak bisa diubah lagi.
      </p>
      <div class="flex justify-end gap-2">
        <button type="button" @click="konfirmasi = false" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-bold text-slate-600">Kembali</button>
        <button type="button" @click="selesai()" class="rounded-xl bg-teal-600 px-5 py-2.5 text-sm font-bold text-white">Ya, Kirim</button>
      </div>
    </div>
  </div>
</div>
</x-public-layout>
