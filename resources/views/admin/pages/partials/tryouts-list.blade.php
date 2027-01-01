@if ($tryouts->isEmpty())
    <div class="adm-card to-empty-state">
        <div class="to-empty-ic">🗂️</div>
        <h4>Belum Ada Paket Tryout maupun Latihan Soal</h4>
        <p class="text-muted">Pilih preset cepat di bawah untuk mulai menyusun paket ujian atau latihan per sub-bab.</p>
        <div class="to-empty-actions mt-10">
            <button type="button" class="btn-primary" onclick="openTryoutModal(null, 'tryout')">
                🎯 + Buat Paket Tryout
            </button>
            <button type="button" class="btn-outline-soft" onclick="openTryoutModal(null, 'latihan')">
                📝 + Buat Latihan Sub-Bab
            </button>
        </div>
    </div>
@else
    @php
        $sectionsMeta = [
            'tryout' => [
                'title' => '🎯 Paket Tryout Lengkap',
                'desc' => 'Simulasi ujian CAT penuh dengan komposisi kategori dan passing grade resmi.',
                'badge' => 'grp-tryout',
            ],
            'latihan' => [
                'title' => '📝 Latihan Soal (Per Sub-Bab / Materi)',
                'desc' => 'Latihan terfokus per sub-bab untuk pemantapan materi dan akurasi pengerjaan.',
                'badge' => 'grp-latihan',
            ],
        ];
        $globalRenderedIdx = 0;
    @endphp

    <div class="to-cards-stack" id="to-cards-container">
        @foreach ($sectionsMeta as $groupKey => $meta)
            @php
                $groupItems = $groupedSections[$groupKey] ?? collect();
            @endphp

            <div class="to-section-block" data-section-group="{{ $groupKey }}">
                <div class="to-section-heading {{ $meta['badge'] }}">
                    <div class="to-sh-left">
                        <h3>{{ $meta['title'] }}</h3>
                        <small>{{ $meta['desc'] }}</small>
                    </div>
                    <div class="to-sh-right">
                        <span class="to-sh-count" data-section-count="{{ $groupKey }}">
                            {{ $groupItems->count() }} paket
                        </span>
                        <button type="button" class="btn-xs btn-outline-soft"
                            onclick="openTryoutModal(null, '{{ $groupKey }}')">
                            + Tambah {{ $groupKey === 'latihan' ? 'Latihan' : 'Tryout' }}
                        </button>
                    </div>
                </div>

                @if ($groupItems->isEmpty())
                    <div class="to-section-empty">
                        <span>Belum ada data pada kelompok <strong>{{ $meta['title'] }}</strong>.</span>
                    </div>
                @else
                    <div class="to-section-cards">
                        @foreach ($groupItems as $to)
                            @php
                                $isFocused = $focusTryoutId
                                    ? (string) $focusTryoutId === (string) $to->id
                                    : $globalRenderedIdx === 0;
                                $globalRenderedIdx++;

                                $statusBadgeClass = match ($to->readiness_status) {
                                    'ready' => 'st-ready',
                                    'empty' => 'st-empty',
                                    default => 'st-warn',
                                };
                                $statusLabel = match ($to->readiness_status) {
                                    'ready' => '✅ Siap Ujian',
                                    'empty' => '📭 Belum Ada Soal',
                                    default => '⚠️ Kurang ' . $to->total_shortage . ' Soal',
                                };

                                $catsList = $to->categories_list ?? [];
                                $subList = $to->sub_chapters ?? [];
                                $searchText = strtolower(
                                    $to->code .
                                        ' ' .
                                        $to->title .
                                        ' ' .
                                        ($to->program_name ?? 'Umum') .
                                        ' ' .
                                        $to->type .
                                        ' ' .
                                        $to->package_group .
                                        ' ' .
                                        implode(' ', $catsList) .
                                        ' ' .
                                        implode(' ', $subList),
                                );
                            @endphp

                            <section
                                class="to-group-card {{ $isFocused ? 'is-open' : '' }} readiness-{{ $to->readiness_status }} group-kind-{{ $to->package_group }}"
                                id="tryout-card-{{ $to->id }}" data-tryout-id="{{ $to->id }}"
                                data-package-group="{{ $to->package_group }}" data-program-id="{{ $to->program_id }}"
                                data-readiness="{{ $to->readiness_status }}"
                                data-categories="{{ implode('||', array_map('strtoupper', $catsList)) }}"
                                data-subchapters="{{ strtolower(implode('||', $subList)) }}"
                                data-search="{{ $searchText }}">

                                {{-- HEADER KARTU TRYOUT / LATIHAN --}}
                                <header class="to-card-header">
                                    <div class="to-head-main" onclick="toggleTryoutCard({{ $to->id }})">
                                        <span class="to-caret" aria-hidden="true">▾</span>

                                        <div class="to-head-info">
                                            <div class="to-head-top-row">
                                                <span class="to-code-badge">{{ $to->code }}</span>
                                                <span class="to-kind-chip kind-{{ $to->package_group }}">
                                                    {{ $to->package_group === 'latihan' ? '📝 LATIHAN' : '🎯 TRYOUT' }}
                                                </span>
                                                <span
                                                    class="to-status-chip {{ $statusBadgeClass }}">{{ $statusLabel }}</span>
                                                <span class="to-meta-chip">📘 {{ $to->program_name ?? 'Umum' }}</span>
                                                <span class="to-meta-chip">⏱️ {{ $to->duration_minutes }} Menit</span>
                                                @if (!empty($to->detected_sub_chapter))
                                                    <span class="to-subbab-chip" title="Fokus Sub-Bab">
                                                        🔖 {{ $to->detected_sub_chapter }}
                                                    </span>
                                                @endif
                                            </div>

                                            <h3 class="to-title">{{ $to->title }}</h3>

                                            @if (!empty($to->instruction))
                                                <p class="to-inst-preview">{{ Str::limit($to->instruction, 125) }}</p>
                                            @endif

                                            <div class="to-head-cat-summary">
                                                @forelse ($to->category_groups as $cg)
                                                    <span
                                                        class="to-mini-cat-pill {{ $cg->is_fulfilled ? 'is-ok' : 'is-short' }}">
                                                        <b>{{ $cg->sort_order }}. {{ $cg->category }}</b>
                                                        <span>{{ $cg->pool_count }}/{{ $cg->display_quota }}</span>
                                                    </span>
                                                @empty
                                                    <span class="to-mini-cat-pill is-short">Belum ada aturan
                                                        kategori</span>
                                                @endforelse
                                                <span class="to-pool-ratio">
                                                    Kolam: <strong>{{ $to->actual_questions_count }}</strong> • Tampil:
                                                    <strong>{{ $to->total_quota_sum }}</strong> soal
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- AKSI CEPAT --}}
                                    <div class="to-head-actions">
                                        <button type="button" class="btn-composer-launch"
                                            onclick="openTryoutComposer({{ $to->id }})">
                                            🧩 Susun Soal
                                        </button>

                                        <button type="button" class="btn-xs btn-edit"
                                            data-edit-tryout="{{ $to->id }}"
                                            onclick="openTryoutModalById({{ $to->id }})">
                                            ⚙️ Aturan &amp; Edit
                                        </button>

                                        <button type="button" class="toggle-btn {{ $to->is_active ? 'on' : 'off' }}"
                                            onclick="toggleStatus('tryouts', {{ $to->id }}, 'is_active')">
                                            {{ $to->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </button>

                                        <button type="button" class="btn-xs btn-danger"
                                            onclick="deleteRecord('tryouts', {{ $to->id }})">
                                            Hapus
                                        </button>
                                    </div>
                                </header>

                                {{-- BODY KARTU: TAB KATEGORI & SOAL TERPASANG --}}
                                <div class="to-card-body">
                                    @if (empty($to->category_groups))
                                        <div class="to-cat-empty-box">
                                            <div>
                                                <strong>Belum ada aturan kategori &amp; soal di paket ini.</strong>
                                                <p class="text-muted">Atur kategori ujian terlebih dahulu atau tarik
                                                    soal
                                                    dari Bank Soal.</p>
                                            </div>
                                            <div class="flex-gap">
                                                <button type="button" class="btn-xs btn-edit"
                                                    onclick="openTryoutModalById({{ $to->id }})">
                                                    ⚙️ Atur Kategori
                                                </button>
                                                <button type="button" class="btn-xs btn-primary"
                                                    onclick="openTryoutComposer({{ $to->id }})">
                                                    🧩 Susun Soal
                                                </button>
                                            </div>
                                        </div>
                                    @else
                                        @php
                                            $activeCatKey =
                                                $isFocused &&
                                                $focusCategory !== '' &&
                                                collect($to->category_groups)->contains('category', $focusCategory)
                                                    ? $focusCategory
                                                    : $to->category_groups[0]->category;
                                        @endphp

                                        <div class="to-cat-tabs-bar" role="tablist">
                                            @foreach ($to->category_groups as $cg)
                                                @php
                                                    $catSlug = strtolower($cg->category);
                                                    $isCatAct = $cg->category === $activeCatKey;
                                                @endphp
                                                <button type="button"
                                                    class="to-cat-tab cat-tab-{{ $catSlug }} {{ $isCatAct ? 'is-active' : '' }}"
                                                    data-to-id="{{ $to->id }}"
                                                    data-cat-target="{{ $cg->category }}"
                                                    onclick="switchTryoutCategoryTab({{ $to->id }}, '{{ $cg->category }}', this)">
                                                    <span class="to-cat-ord">#{{ $cg->sort_order }}</span>
                                                    <span
                                                        class="badge-cat cat-{{ $catSlug }}">{{ $cg->category }}</span>
                                                    <span
                                                        class="to-cat-cnt {{ $cg->is_fulfilled ? 'is-ok' : 'is-short' }}">
                                                        {{ $cg->pool_count }} / {{ $cg->display_quota }}
                                                    </span>
                                                    @if (!$cg->is_fulfilled && $cg->display_quota > 0)
                                                        <span class="to-cat-dot-warn"
                                                            title="Kurang {{ $cg->shortage }} soal"></span>
                                                    @endif
                                                </button>
                                            @endforeach

                                            <div class="to-cat-tabs-spacer"></div>

                                            <a href="{{ route('admin.questions.index', ['tryout_id' => $to->id]) }}"
                                                class="to-bank-link-mini"
                                                title="Buka daftar soal paket ini di halaman Bank Soal">
                                                🔗 Kelola di Bank Soal &rarr;
                                            </a>
                                        </div>

                                        <div class="to-cat-panels-wrap">
                                            @foreach ($to->category_groups as $cg)
                                                @php
                                                    $catSlug = strtolower($cg->category);
                                                    $isCatAct = $cg->category === $activeCatKey;
                                                @endphp

                                                <div class="to-cat-panel {{ $isCatAct ? 'is-active' : '' }}"
                                                    data-to-panel="{{ $to->id }}"
                                                    data-cat-panel="{{ $cg->category }}">

                                                    <div class="to-cat-summary-bar cat-accent-{{ $catSlug }}">
                                                        <div class="to-cs-left">
                                                            <div class="to-cs-title-row">
                                                                <span
                                                                    class="badge-cat cat-{{ $catSlug }}">{{ $cg->category }}</span>
                                                                <strong>Urutan Tampil ke-{{ $cg->sort_order }}</strong>
                                                                @if ($cg->has_rule)
                                                                    <span class="to-cs-pill">PG:
                                                                        <b>{{ $cg->passing_grade }}</b></span>
                                                                    <span
                                                                        class="to-cs-pill">{{ $cg->is_randomized ? '🎲 Acak Soal' : '🔒 Urut Tetap' }}</span>
                                                                @else
                                                                    <span class="to-cs-pill is-warn">⚠️ Di luar aturan
                                                                        kategori</span>
                                                                @endif
                                                            </div>

                                                            <div class="to-cs-progress-row">
                                                                <div class="to-progress-track">
                                                                    <div class="to-progress-fill {{ $cg->is_fulfilled ? 'is-ok' : 'is-warn' }}"
                                                                        style="width: {{ $cg->progress_pct }}%"></div>
                                                                </div>
                                                                <span class="to-cs-progress-txt">
                                                                    Terpasang <strong>{{ $cg->pool_count }}</strong>
                                                                    dari
                                                                    kuota <strong>{{ $cg->display_quota }}</strong>
                                                                    soal
                                                                    @if ($cg->shortage > 0)
                                                                        <em class="text-amber">(Kurang
                                                                            {{ $cg->shortage }} soal lagi)</em>
                                                                    @elseif ($cg->display_quota > 0 && $cg->pool_count > $cg->display_quota)
                                                                        <em class="text-emerald">(+{{ $cg->pool_count - $cg->display_quota }}
                                                                            cadangan acak)</em>
                                                                    @elseif ($cg->display_quota > 0)
                                                                        <em class="text-emerald">(Kuota pas ✓)</em>
                                                                    @endif
                                                                </span>
                                                            </div>
                                                        </div>

                                                        <div class="to-cs-actions">
                                                            <button type="button" class="btn-xs btn-primary"
                                                                onclick="openTryoutComposer({{ $to->id }}, '{{ $cg->category }}')">
                                                                + Tarik / Susun Soal {{ $cg->category }}
                                                            </button>
                                                        </div>
                                                    </div>

                                                    @if ($cg->questions->isEmpty())
                                                        <div class="to-q-empty">
                                                            <p>Belum ada soal kategori
                                                                <strong>{{ $cg->category }}</strong> yang terpasang.
                                                            </p>
                                                            <button type="button" class="btn-xs btn-primary"
                                                                onclick="openTryoutComposer({{ $to->id }}, '{{ $cg->category }}')">
                                                                🧩 Pilih Soal {{ $cg->category }} dari Bank Soal
                                                            </button>
                                                        </div>
                                                    @else
                                                        <div class="to-q-grid">
                                                            @foreach ($cg->questions as $qIdx => $qItem)
                                                                @php
                                                                    $otherCodes = array_values(
                                                                        array_filter(
                                                                            $qItem->used_tryout_codes ?? [],
                                                                            fn($c) => $c !== $to->code,
                                                                        ),
                                                                    );
                                                                @endphp

                                                                <article
                                                                    class="to-q-card cat-edge-{{ $catSlug }}"
                                                                    data-q-subchapter="{{ strtolower($qItem->sub_chapter) }}">
                                                                    <div class="to-qc-head">
                                                                        <div class="to-qc-left">
                                                                            <span
                                                                                class="to-q-num">#{{ $qIdx + 1 }}</span>
                                                                            <span class="to-q-id">ID
                                                                                {{ $qItem->id }}</span>
                                                                            <span class="to-q-topic"
                                                                                title="{{ $qItem->chapter }} › {{ $qItem->sub_chapter }}">
                                                                                {{ $qItem->chapter }} <span>›</span>
                                                                                <b>{{ $qItem->sub_chapter }}</b>
                                                                            </span>
                                                                        </div>
                                                                        <div class="to-qc-right">
                                                                            <span class="to-q-meta">⏱️
                                                                                {{ $qItem->ideal_time_seconds }}s</span>
                                                                            @if (!empty($qItem->key_labels))
                                                                                <span class="to-q-key">🔑
                                                                                    {{ $qItem->key_labels }}</span>
                                                                            @endif
                                                                            @if (!empty($qItem->question_image))
                                                                                <span class="to-q-media"
                                                                                    title="Soal bergambar">🖼️</span>
                                                                            @endif
                                                                        </div>
                                                                    </div>

                                                                    <div class="to-qc-text js-math-render">
                                                                        {{ $qItem->question_text }}</div>

                                                                    @if (!empty($qItem->options))
                                                                        <div class="to-qc-opts">
                                                                            @foreach ($qItem->options as $op)
                                                                                @php
                                                                                    $isTop =
                                                                                        ($qItem->max_weight ?? 0) > 0 &&
                                                                                        (int) $op['score_weight'] ===
                                                                                            (int) $qItem->max_weight;
                                                                                @endphp
                                                                                <span
                                                                                    class="to-qc-opt {{ $isTop ? 'is-key' : '' }}">
                                                                                    <b>{{ $op['label'] }}.</b>
                                                                                    <span
                                                                                        class="js-math-render">{{ Str::limit($op['text'], 38) }}</span>
                                                                                </span>
                                                                            @endforeach
                                                                        </div>
                                                                    @endif

                                                                    <div class="to-qc-foot">
                                                                        <div class="to-qc-usage">
                                                                            @if (!empty($otherCodes))
                                                                                <span class="to-shared-pill"
                                                                                    title="Dipakai juga di paket lain">
                                                                                    🔗 Juga di:
                                                                                    {{ implode(', ', array_slice($otherCodes, 0, 3)) }}{{ count($otherCodes) > 3 ? ' +' . (count($otherCodes) - 3) : '' }}
                                                                                </span>
                                                                            @else
                                                                                <span class="to-unique-pill">✨
                                                                                    Eksklusif di
                                                                                    paket ini</span>
                                                                            @endif
                                                                        </div>

                                                                        <div class="to-qc-btns">
                                                                            <button type="button"
                                                                                class="btn-xs btn-outline-soft"
                                                                                onclick="openQuestionPreviewModal({{ $qItem->id }})">
                                                                                👁️ Detail
                                                                            </button>
                                                                            <button type="button"
                                                                                class="btn-xs btn-detach"
                                                                                onclick="confirmDetachQuestion({{ $to->id }}, {{ $qItem->id }}, '{{ $cg->category }}', '{{ addslashes($to->code) }}')">
                                                                                ✕ Lepas
                                                                            </button>
                                                                        </div>
                                                                    </div>
                                                                </article>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </section>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="adm-card to-empty-state" id="to-filter-empty" style="display:none;">
        <div class="to-empty-ic">🔍</div>
        <h4>Tidak ada Tryout atau Latihan yang cocok dengan filter</h4>
        <p class="text-muted">Ubah kata kunci pencarian, kategori, sub-bab, atau reset filter di atas.</p>
        <button type="button" class="btn-xs btn-primary mt-8" onclick="resetTryoutFilters()">↺ Reset Filter</button>
    </div>
@endif
