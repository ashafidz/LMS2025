{{--
    Satu bundle Assessment (Run 9b), dipakai halaman pengerjaan siswa (take.blade) dan pratinjau instructor.
    $bundle: array dari App\Services\Assessment\BundleView (tanpa kunci jawaban). $isExam: mode ujian.
    $preview (opsional): pratinjau instructor. Audio memakai pemutar biasa (selalu bisa diputar ulang) dan setiap
    butir mendapat slot hasil coba + kunci dari $keys (hanya dikirim ke instructor, tidak pernah dari halaman siswa).
--}}
@php
    $preview = $preview ?? false;
    $numberLabel = fn (?array $n) => $n === null ? '?' : ($n[0] === $n[1] ? (string) $n[0] : $n[0].'-'.$n[1]);
    $split = $bundle['passage'] !== null && $bundle['passage'] !== '';
    $layout = is_array($bundle['layout'] ?? null) ? $bundle['layout'] : null;
    $layoutType = $layout['type'] ?? null;
@endphp
<article class="card rs-at__bundle {{ $split ? 'rs-at__bundle--split' : '' }}" data-bundle-id="{{ $bundle['id'] }}">
    <div class="card-body">
        <h6 class="font-weight-bold">{{ $bundle['title'] }}</h6>
        @if ($bundle['instructions'])
            <div class="rs-rich rs-at__instructions">{!! $bundle['instructions'] !!}</div>
        @endif

        <div class="rs-at__split">
            @if ($split)
                <div class="rs-rich rs-at__passage" tabindex="0" aria-label="Bacaan">{!! $bundle['passage'] !!}</div>
            @endif

            <div class="rs-at__questions">
                @if ($preview && ($bundle['has_audio'] || ! empty($bundle['audio_note'])))
                    <div class="rs-at__audio">
                        @if (! empty($bundle['audio_url']))
                            <audio controls preload="none" src="{{ $bundle['audio_url'] }}"></audio>
                        @endif
                        <span class="small text-muted" data-preview-audio-hint>{{ $bundle['audio_note'] ?? '' }}</span>
                    </div>
                @elseif ($bundle['has_audio'])
                    <div class="rs-at__audio" data-audio-bundle="{{ $bundle['id'] }}" data-start-url="{{ $bundle['audio_start_url'] }}" data-played="{{ $bundle['audio_played'] ? '1' : '0' }}">
                        <button type="button" class="btn btn-primary btn-sm" data-audio-play>Putar audio</button>
                        <span class="small text-muted" data-audio-status>
                            {{ $isExam ? 'Audio hanya bisa diputar satu kali, tanpa jeda.' : '' }}
                        </span>
                        <audio preload="auto" data-audio-el></audio>
                    </div>
                @endif

                @if ($bundle['image_url'])
                    <img src="{{ $bundle['image_url'] }}" alt="Gambar soal {{ $bundle['title'] }}" class="img-fluid mb-3">
                @endif
                @if ($preview && ! empty($bundle['image_note']))
                    <p class="small text-muted">{{ $bundle['image_note'] }}</p>
                @endif

                @if (! empty($bundle['pool']))
                    <div class="rs-at__pool">
                        <strong>Pilihan:</strong>
                        <ul class="list-unstyled mb-1">
                            @foreach ($bundle['pool'] as $opt)
                                <li><strong>{{ $opt['letter'] }}.</strong> <span class="rs-rich">{!! $opt['text'] !!}</span></li>
                            @endforeach
                        </ul>
                        @if (! empty($bundle['settings']['options_reusable']))
                            <small class="text-muted">Satu huruf boleh dipakai lebih dari sekali.</small>
                        @endif
                    </div>
                @endif

                @if (! empty($bundle['settings']['answer_format']))
                    <p class="small text-muted">Format jawaban: {{ $bundle['settings']['answer_format'] }}</p>
                @endif

                @if ($layoutType === 'inline_gaps')
                    <div class="rs-at__box rs-at__box--notes">
                        @if (! empty($layout['title']))
                            <h6 class="rs-at__box-title">{{ $layout['title'] }}</h6>
                        @endif
                        <div class="rs-rich rs-at__box-body">
                            {!! \App\Services\Assessment\LayoutRenderer::renderInlineGaps($bundle) !!}
                        </div>
                    </div>
                    @if ($preview)
                        @include('instructor.assessments.preview._layout_keys', ['bundle' => $bundle, 'keys' => $keys ?? []])
                    @endif
                @elseif ($layoutType === 'table')
                    <div class="rs-at__box rs-at__box--table">
                        @if (! empty($layout['title']))
                            <h6 class="rs-at__box-title">{{ $layout['title'] }}</h6>
                        @endif
                        {!! \App\Services\Assessment\LayoutRenderer::renderTable($bundle) !!}
                    </div>
                    @if ($preview)
                        @include('instructor.assessments.preview._layout_keys', ['bundle' => $bundle, 'keys' => $keys ?? []])
                    @endif
                @elseif ($layoutType === 'flowchart')
                    <div class="rs-at__box rs-at__box--flowchart">
                        @if (! empty($layout['title']))
                            <h6 class="rs-at__box-title">{{ $layout['title'] }}</h6>
                        @endif
                        {!! \App\Services\Assessment\LayoutRenderer::renderFlowchart($bundle) !!}
                    </div>
                    @if ($preview)
                        @include('instructor.assessments.preview._layout_keys', ['bundle' => $bundle, 'keys' => $keys ?? []])
                    @endif
                @else
                    @foreach ($bundle['items'] as $item)
                        @php $num = $numberLabel($item['number']); @endphp
                        <div class="rs-at__item" id="rs-at-item-{{ $item['id'] }}" data-item-id="{{ $item['id'] }}"
                            data-mechanism="{{ $item['mechanism'] }}" data-number="{{ $num }}"
                            @if ($item['choose']) data-choose="{{ $item['choose'] }}" @endif
                            @if ($item['max_words']) data-max-words="{{ $item['max_words'] }}" @endif>
                            <div class="rs-at__item-head">
                                <span class="rs-at__num">{{ $num }}.</span>
                                <button type="button" class="btn btn-link btn-sm rs-at__flag" data-flag aria-pressed="false">Tandai</button>
                            </div>
                            @if ($item['prompt'])
                                <div class="rs-rich rs-at__prompt">{!! $item['prompt'] !!}</div>
                            @endif

                            @switch ($item['mechanism'])
                                @case ('choice')
                                @case ('multi_pick')
                                    @php $type = $item['mechanism'] === 'choice' ? 'radio' : 'checkbox'; @endphp
                                    @if ($type === 'checkbox')
                                        <p class="small text-muted mb-1">Pilih {{ $item['choose'] }} jawaban.</p>
                                    @endif
                                    @foreach ($item['options'] ?? [] as $opt)
                                        <div class="form-check">
                                            <input class="form-check-input" type="{{ $type }}" name="rs-at-{{ $item['id'] }}" id="rs-at-{{ $item['id'] }}-{{ $opt['letter'] }}" value="{{ $opt['letter'] }}" data-answer>
                                            <label class="form-check-label" for="rs-at-{{ $item['id'] }}-{{ $opt['letter'] }}"><strong>{{ $opt['letter'] }}.</strong> <span class="rs-rich">{!! $opt['text'] !!}</span></label>
                                        </div>
                                    @endforeach
                                    @break

                                @case ('match')
                                    <select class="form-control rs-at__select" data-answer aria-label="Jawaban nomor {{ $num }}">
                                        <option value="">Pilih</option>
                                        @foreach ($bundle['pool'] ?? [] as $opt)
                                            <option value="{{ $opt['letter'] }}">{{ $opt['letter'] }}</option>
                                        @endforeach
                                    </select>
                                    @break

                                @case ('fill')
                                    <input type="text" class="form-control rs-at__fill" data-answer maxlength="255" autocomplete="off" spellcheck="false" aria-label="Jawaban nomor {{ $num }}">
                                    @if ($item['max_words'])
                                        <small class="text-muted" data-word-count>0/{{ $item['max_words'] }} kata</small>
                                    @endif
                                    @break

                                @default
                                    {{-- writing dan mechanism lain: teks bebas. Halaman writing lengkap di Run 10. --}}
                                    <textarea class="form-control" rows="8" maxlength="20000" data-answer aria-label="Jawaban nomor {{ $num }}"></textarea>
                            @endswitch
                            @if ($preview)
                                @include('instructor.assessments.preview._item_key', ['key' => $keys[$item['id']] ?? null])
                            @endif
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>
</article>
