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
<article class="card rs-at__bundle {{ $split ? 'rs-at__bundle--split' : '' }}" data-bundle-id="{{ $bundle['id'] }}" @if ($split) data-active-tab="passage" @endif>
    <div class="card-body">
        <h6 class="font-weight-bold">{{ $bundle['title'] }}</h6>
        @if ($bundle['instructions'])
            <div class="rs-rich rs-at__instructions">{!! $bundle['instructions'] !!}</div>
        @endif

        @if ($split)
            <div class="rs-at__mobile-tabs" role="tablist" aria-label="Tampilan bacaan dan soal">
                <button type="button" class="rs-at__mobile-tab is-active" role="tab" aria-selected="true" data-split-tab="passage">Bacaan</button>
                <button type="button" class="rs-at__mobile-tab" role="tab" aria-selected="false" data-split-tab="questions">Soal</button>
            </div>
        @endif

        <div class="rs-at__split">
            @if ($split)
                <div class="rs-rich rs-at__passage" data-split-panel="passage" tabindex="0" aria-label="Bacaan">{!! $bundle['passage'] !!}</div>
            @endif

            <div class="rs-at__questions" @if ($split) data-split-panel="questions" @endif>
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
                        <audio preload="none" playsinline data-audio-el></audio>
                    </div>
                @endif

                @if ($layoutType === 'diagram_pins' && ! empty($layout['pins']))
                    {!! \App\Services\Assessment\LayoutRenderer::render($bundle) !!}
                    @if ($preview && ! empty($bundle['image_note']))
                        <p class="small text-muted" data-diagram-image-note>{{ $bundle['image_note'] }}</p>
                    @endif
                @else
                    @if ($bundle['image_url'])
                        <img src="{{ $bundle['image_url'] }}" alt="Gambar soal {{ $bundle['title'] }}" class="img-fluid mb-3" loading="lazy" decoding="async">
                    @endif
                    @if ($preview && ! empty($bundle['image_note']))
                        <p class="small text-muted">{{ $bundle['image_note'] }}</p>
                    @endif
                @endif

                @php
                    $poolItems = is_array($bundle['pool'] ?? null) ? $bundle['pool'] : [];
                    $poolMode = $bundle['settings']['pool_mode'] ?? 'text';
                    $hasPoolText = false;
                    foreach ($poolItems as $poolOpt) {
                        if (trim(strip_tags((string) ($poolOpt['text'] ?? ''))) !== '') {
                            $hasPoolText = true;
                            break;
                        }
                    }
                    $showPoolBox = $poolItems !== [] && $poolMode !== 'letters' && $hasPoolText;
                    $poolLabel = trim((string) ($bundle['settings']['pool_label'] ?? ''));
                    if ($poolLabel === '') {
                        $poolLabel = 'List of Terms';
                    }
                @endphp
                @if ($showPoolBox)
                    <div class="rs-at__pool">
                        <strong>{{ $poolLabel }}</strong>
                        <ul class="list-unstyled mb-1">
                            @foreach ($poolItems as $opt)
                                <li><strong>{{ $opt['letter'] }}.</strong> <span class="rs-rich">{!! $opt['text'] !!}</span></li>
                            @endforeach
                        </ul>
                        @if (! empty($bundle['settings']['options_reusable']))
                            <small class="text-muted">Satu huruf boleh dipakai lebih dari sekali.</small>
                        @endif
                    </div>
                @elseif ($poolItems !== [] && ! empty($bundle['settings']['options_reusable']))
                    <p class="small text-muted mb-2">Satu huruf boleh dipakai lebih dari sekali.</p>
                @endif

                @if (! empty($bundle['settings']['answer_format']))
                    <p class="small text-muted">Format jawaban: {{ $bundle['settings']['answer_format'] }}</p>
                @endif

                @if (! empty($bundle['settings']['required_points']) && is_array($bundle['settings']['required_points']))
                    <div class="rs-at__required-points">
                        <strong>Poin yang harus dibahas:</strong>
                        <ul class="mb-0 mt-1">
                            @foreach ($bundle['settings']['required_points'] as $point)
                                <li>{{ $point }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @php
                    $layoutBoxClass = \App\Services\Assessment\LayoutRenderer::boxClass(is_string($layoutType) ? $layoutType : null);
                @endphp
                @if ($layoutBoxClass !== null)
                    <div class="rs-at__box {{ $layoutBoxClass }}">
                        @if (! empty($layout['title']) && is_string($layout['title']))
                            <h6 class="rs-at__box-title">{{ $layout['title'] }}</h6>
                        @endif
                        {!! \App\Services\Assessment\LayoutRenderer::render($bundle) !!}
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
                            @if ($item['max_words']) data-max-words="{{ $item['max_words'] }}" @endif
                            @if (! empty($item['min_words'])) data-min-words="{{ $item['min_words'] }}" @endif>
                            <div class="rs-at__item-head">
                                <span class="rs-at__num">{{ $num }}.</span>
                                <button type="button" class="btn btn-link btn-sm rs-at__flag" data-flag aria-pressed="false">Tandai</button>
                            </div>
                            @if ($item['prompt'])
                                @php
                                    $renderedPrompt = ! empty($bundle['settings']['highlight_segments']) && $item['mechanism'] === 'choice'
                                        ? \App\Services\Assessment\BundleView::formatHighlightedPrompt($item['prompt'], $item['options'] ?? [])
                                        : $item['prompt'];
                                @endphp
                                <div class="rs-rich rs-at__prompt">{!! $renderedPrompt !!}</div>
                            @endif

                            @switch ($item['mechanism'])
                                @case ('choice')
                                @case ('multi_pick')
                                    @php
                                        $type = $item['mechanism'] === 'choice' ? 'radio' : 'checkbox';
                                        $audioOnlyChoices = $item['mechanism'] === 'choice' && ! empty($bundle['settings']['options_audio_only']);
                                    @endphp
                                    @if ($type === 'checkbox')
                                        <p class="small text-muted mb-1">Pilih {{ $item['choose'] }} jawaban.</p>
                                    @endif
                                    @if ($audioOnlyChoices)
                                        <div class="rs-at__audio-choices" role="radiogroup" aria-label="Pilihan nomor {{ $num }}">
                                            @foreach ($item['options'] ?? [] as $opt)
                                                <label class="rs-at__audio-choice" for="rs-at-{{ $item['id'] }}-{{ $opt['letter'] }}">
                                                    <input class="rs-at__audio-choice-input" type="radio" name="rs-at-{{ $item['id'] }}" id="rs-at-{{ $item['id'] }}-{{ $opt['letter'] }}" value="{{ $opt['letter'] }}" data-answer aria-label="Pilihan {{ $opt['letter'] }}">
                                                    <span class="rs-at__audio-choice-btn">{{ $opt['letter'] }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @else
                                        @foreach ($item['options'] ?? [] as $opt)
                                            <div class="form-check">
                                                <input class="form-check-input" type="{{ $type }}" name="rs-at-{{ $item['id'] }}" id="rs-at-{{ $item['id'] }}-{{ $opt['letter'] }}" value="{{ $opt['letter'] }}" data-answer>
                                                <label class="form-check-label" for="rs-at-{{ $item['id'] }}-{{ $opt['letter'] }}"><strong>{{ $opt['letter'] }}.</strong> <span class="rs-rich">{!! $opt['text'] !!}</span></label>
                                            </div>
                                        @endforeach
                                    @endif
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

                                @case ('letters')
                                    @php
                                        $prefix = (string) ($item['shown_prefix'] ?? '');
                                        $missing = max(0, (int) ($item['missing_count'] ?? 0));
                                    @endphp
                                    <div class="rs-at__letters" data-letters-prefix="{{ $prefix }}" data-letters-missing="{{ $missing }}" role="group" aria-label="Lengkapi huruf nomor {{ $num }}">
                                        @foreach (preg_split('//u', $prefix, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch)
                                            <span class="rs-at__letter-prefix" aria-hidden="true">{{ $ch }}</span>
                                        @endforeach
                                        @for ($k = 0; $k < $missing; $k++)
                                            <input type="text" class="rs-at__letter-box" autocomplete="off" spellcheck="false"
                                                   inputmode="text" data-letter-box="{{ $k }}" data-answer
                                                   aria-label="Huruf ke-{{ $k + 1 }} untuk nomor {{ $num }}">
                                        @endfor
                                    </div>
                                    @break

                                @case ('order')
                                    <div class="rs-at__order" data-order-item="{{ $item['id'] }}" data-sequence-length="{{ (int) ($item['sequence_length'] ?? 0) }}">
                                        <div class="small text-muted mb-1">Susun potongan di bawah (seret atau ketuk berurutan):</div>
                                        <div class="rs-at__order-target" data-order-target aria-label="Urutan jawaban nomor {{ $num }}"></div>
                                        <div class="rs-at__order-bank" data-order-bank aria-label="Daftar potongan kata nomor {{ $num }}">
                                            @foreach ($item['options'] ?? [] as $idx => $chunk)
                                                <button type="button" class="rs-at__order-chip" data-answer data-chunk="{{ $chunk }}" data-chunk-idx="{{ $idx }}">{{ $chunk }}</button>
                                            @endforeach
                                        </div>
                                    </div>
                                    @break

                                @case ('writing')
                                    <textarea class="form-control rs-at__writing" rows="12" maxlength="20000" data-answer aria-label="Jawaban nomor {{ $num }}" placeholder="Tulis jawaban Anda di sini..."></textarea>
                                    <div class="d-flex justify-content-between align-items-center mt-1">
                                        <small class="text-muted" data-writing-word-count>
                                            @if (! empty($item['min_words']))
                                                0 / {{ $item['min_words'] }} kata (minimal {{ $item['min_words'] }} kata)
                                            @else
                                                0 kata
                                            @endif
                                        </small>
                                    </div>
                                    @break

                                @default
                                    {{-- mechanism lain (Run 14): teks bebas. --}}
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
