@extends('vendor.layout')
@section('title', 'Installation Photos')
@section('crumb', 'Vendor Panel / Installation Photos')
@section('heading', 'Installation Photos')

@section('styles')
    <style>
        .ip-filters { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)) auto; gap: 16px; align-items: end; }
        @media (max-width: 820px) { .ip-filters { grid-template-columns: 1fr; } }
        .ip-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 18px; padding: 20px; }
        .ip-card { border: 1px solid #E5E7EB; border-radius: 12px; overflow: hidden; background: #fff; display: flex; flex-direction: column; position: relative; }
        .ip-card.is-ticked { border-color: #F97316; box-shadow: 0 0 0 2px #FED7AA; }
        .ip-tick { position: absolute; top: 10px; left: 10px; z-index: 2; background: #fff; border-radius: 6px; padding: 4px 6px; display: flex; align-items: center; box-shadow: 0 1px 3px rgba(15, 23, 42, .25); }
        .ip-tick input { width: 18px; height: 18px; margin: 0; cursor: pointer; accent-color: #F97316; }
        .ip-main { display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: cover; background: #F1F5F9; cursor: zoom-in; border: 0; padding: 0; }
        .ip-main img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .ip-status { position: absolute; top: 10px; right: 10px; font-size: 11px; font-weight: 700; padding: 4px 8px; border-radius: 999px; }
        .ip-status.yes { background: #DCFCE7; color: #166534; }
        .ip-status.no { background: #F1F5F9; color: #475569; }
        .ip-thumbs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; padding: 8px 8px 0; }
        .ip-thumb { border: 0; padding: 0; background: #F1F5F9; border-radius: 6px; overflow: hidden; cursor: zoom-in; position: relative; aspect-ratio: 4 / 3; }
        .ip-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .ip-thumb span { position: absolute; left: 0; right: 0; bottom: 0; background: rgba(15, 23, 42, .7); color: #fff; font-size: 10px; font-weight: 600; padding: 2px 4px; text-align: center; }
        .ip-body { padding: 12px 14px 14px; display: flex; flex-direction: column; gap: 6px; flex: 1; }
        .ip-code { font-size: 12px; font-weight: 700; color: #F97316; }
        .ip-title { font-size: 15px; font-weight: 700; color: #0F172A; margin: 0; line-height: 1.3; }
        .ip-meta { font-size: 12px; color: #475569; }
        .ip-lms { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 2px; }
        .ip-lm { font-size: 11px; background: #EFF6FF; color: #1E3A8A; border-radius: 4px; padding: 2px 6px; }
        .ip-foot { margin-top: auto; padding-top: 8px; }
        .ip-share { position: relative; }
        .ip-share-menu { position: absolute; right: 0; top: calc(100% + 6px); z-index: 20; background: #fff; border: 1px solid #E5E7EB; border-radius: 10px; box-shadow: 0 10px 25px rgba(15, 23, 42, .15); min-width: 220px; padding: 6px; }
        .ip-share-menu button { display: flex; align-items: center; gap: 10px; width: 100%; border: 0; background: none; text-align: left; padding: 10px 12px; border-radius: 8px; font-size: 14px; font-weight: 600; color: #0F172A; cursor: pointer; }
        .ip-share-menu button:hover { background: #FFF7ED; }
        .ip-share-menu .fa-file-excel { color: #15803D; }
        .ip-share-menu .fa-file-powerpoint { color: #C2410C; }
        .ip-share-note { font-size: 12px; color: #64748B; padding: 6px 12px 4px; border-top: 1px solid #F1F5F9; margin-top: 4px; }
        .ip-empty { padding: 50px 20px; text-align: center; color: #475569; }
        .ip-light { position: fixed; inset: 0; z-index: 2000; background: rgba(15, 23, 42, .88); display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 20px; }
        .ip-light img { max-width: 100%; max-height: 82vh; border-radius: 8px; }
        .ip-light p { color: #fff; margin: 12px 0 0; font-weight: 600; }
        .ip-light button { position: absolute; top: 16px; right: 20px; background: none; border: 0; color: #fff; font-size: 30px; cursor: pointer; }
        @media (max-width: 820px) { .ip-grid { padding: 12px; gap: 12px; grid-template-columns: 1fr; } }
    </style>
@endsection

@section('content')
    @php
        $f = $filters;
        $url = fn (array $change) => route('vendor.installation-photos', array_filter(array_merge($f, $change, ['page' => null]), fn ($v) => $v !== '' && $v !== null));
        $photoTabs = ['' => ['All media', $total], 'with' => ['With installation photos', $withPhotos], 'without' => ['No photos yet', $total - $withPhotos]];
    @endphp

    {{-- Category and Landmark dropdowns: picking one loads the matching media at once. --}}
    <form class="vp-card vp-card-pad" method="GET" action="{{ route('vendor.installation-photos') }}" id="ipFilters" role="search" aria-label="Filter media">
        @if ($f['photos'])<input type="hidden" name="photos" value="{{ $f['photos'] }}">@endif
        <div style="margin-bottom:14px">
            <h2 class="vp-h2">Filter media</h2>
            <div class="vp-muted" style="margin-top:2px">Choose a category or a landmark (Hospital, School, ...) to see the media for it.</div>
        </div>
        <div class="ip-filters">
            <div><label class="vp-label" for="ip-cat">Category</label>
                <select id="ip-cat" name="category_id" class="vp-input ip-auto">
                    <option value="">All categories</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected((int) $f['category_id'] === (int) $c->id)>{{ $c->category_name }} ({{ $c->media_count }})</option>
                    @endforeach
                </select></div>
            <div><label class="vp-label" for="ip-lm">Landmark</label>
                <select id="ip-lm" name="landmark_id" class="vp-input ip-auto" @disabled($landmarkTabs->isEmpty() && !$f['landmark_id'])>
                    <option value="">{{ $landmarkTabs->isEmpty() ? 'No landmarks on these media' : 'All landmarks' }}</option>
                    @foreach ($landmarkTabs as $lm)
                        <option value="{{ $lm->id }}" @selected((int) $f['landmark_id'] === (int) $lm->id)>{{ $lm->landmark_name }} ({{ $lm->media_count }})</option>
                    @endforeach
                </select></div>
            <div><label class="vp-label" for="ip-q">Search</label>
                <input id="ip-q" type="search" name="q" class="vp-input" placeholder="Code, title, area, town" value="{{ $f['q'] }}"></div>
            <div class="vp-grid-actions">
                <a href="{{ route('vendor.installation-photos') }}" class="vp-btn vp-btn-g">Reset</a>
                <button type="submit" class="vp-btn vp-btn-n">Filter</button>
            </div>
        </div>
    </form>

    <section class="vp-card" style="margin-top:18px">
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid #E5E7EB">
            <nav class="vp-tabs" aria-label="Installation photos">
                @foreach ($photoTabs as $key => [$label, $count])
                    <a class="vp-tab {{ $f['photos'] === $key ? 'active' : '' }}" href="{{ $url(['photos' => $key]) }}">{{ $label }} · {{ $count }}</a>
                @endforeach
            </nav>

            <div class="vp-acts" style="align-items:center">
                <label class="vp-muted" style="display:flex;align-items:center;gap:6px;margin:0;cursor:pointer">
                    <input type="checkbox" id="ipAll" style="width:16px;height:16px;accent-color:#F97316"> Select all on page
                </label>
                <div class="ip-share">
                    <button type="button" class="vp-btn vp-btn-o" id="ipShareBtn" aria-haspopup="true" aria-expanded="false" aria-controls="ipShareMenu" @disabled($media->total() === 0)>
                        <i class="fa-solid fa-share-nodes"></i>Share <span id="ipShareCount"></span><i class="fa-solid fa-chevron-down" style="font-size:11px"></i>
                    </button>
                    <div class="ip-share-menu" id="ipShareMenu" role="menu" hidden>
                        <button type="button" role="menuitem" data-format="excel"><i class="fa-solid fa-file-excel"></i>Share as Excel</button>
                        <button type="button" role="menuitem" data-format="ppt"><i class="fa-solid fa-file-powerpoint"></i>Share as PPT</button>
                        <div class="ip-share-note" id="ipShareNote"></div>
                    </div>
                </div>
            </div>
        </div>

        @if ($media->isEmpty())
            <div class="ip-empty">
                <i class="fa-regular fa-images" style="font-size:36px;color:#CBD5E1"></i>
                <p style="margin:12px 0 0;font-weight:600">No media found for this filter.</p>
                <a href="{{ route('vendor.installation-photos') }}" class="vp-btn vp-btn-g" style="margin-top:12px">Clear filters</a>
            </div>
        @else
            <div class="ip-grid">
                @foreach ($media as $m)
                    @php $main = $m->photos[0] ?? null; @endphp
                    <article class="ip-card" data-id="{{ $m->id }}">
                        <label class="ip-tick" title="Select for sharing">
                            <input type="checkbox" class="ip-check" value="{{ $m->id }}" aria-label="Select {{ $m->code }}">
                        </label>
                        <div style="position:relative">
                            <button type="button" class="ip-main" data-src="{{ $main->url ?? $m->cover_url }}" data-caption="{{ $m->code }}{{ $main ? ' · ' . $main->shot : '' }}">
                                <img src="{{ $main->url ?? $m->cover_url }}" alt="{{ $m->code }}" loading="lazy">
                            </button>
                            @if ($main)
                                <span class="ip-status yes"><i class="fa-solid fa-check"></i> Installed{{ $main->date ? ' · ' . \Illuminate\Support\Carbon::parse($main->date)->format('d M Y') : '' }}</span>
                            @else
                                <span class="ip-status no">No installation photo yet</span>
                            @endif
                        </div>
                        @if (count($m->photos) > 0)
                            <div class="ip-thumbs">
                                @foreach ($m->photos as $p)
                                    <button type="button" class="ip-thumb" data-src="{{ $p->url }}" data-caption="{{ $m->code }} · {{ $p->shot }}">
                                        <img src="{{ $p->url }}" alt="{{ $p->shot }}" loading="lazy"><span>{{ $p->shot }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                        <div class="ip-body">
                            <div class="ip-code">{{ $m->code }}{{ $m->category_name ? ' · ' . $m->category_name : '' }}</div>
                            <h3 class="ip-title">{{ $m->media_title ?: '-' }}</h3>
                            <div class="ip-meta"><i class="fa-solid fa-location-dot"></i> {{ implode(', ', array_filter([$m->area_name, $m->city_name])) ?: ($m->address ?: '-') }}</div>
                            @if ($m->width && $m->height)
                                <div class="ip-meta"><i class="fa-solid fa-expand"></i> {{ rtrim(rtrim((string) $m->width, '0'), '.') }} x {{ rtrim(rtrim((string) $m->height, '0'), '.') }} ft</div>
                            @endif
                            @if ($m->landmarks)
                                <div class="ip-lms">@foreach ($m->landmarks as $name)<span class="ip-lm">{{ $name }}</span>@endforeach</div>
                            @endif
                            <div class="ip-foot">
                                <a href="{{ route('vendor.media.show', $m->id) }}" class="vp-btn vp-btn-g" style="width:100%;justify-content:center"><i class="fa-regular fa-eye"></i>View media</a>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            @if ($media->hasPages())
                <div class="vp-pagination">
                    <span class="vp-muted">Showing {{ $media->firstItem() }}–{{ $media->lastItem() }} of {{ $media->total() }}</span>
                    {{ $media->onEachSide(1)->links('pagination::bootstrap-4') }}
                </div>
            @endif
        @endif
    </section>

    {{-- Photo viewer --}}
    <div class="ip-light" id="ipLight" hidden role="dialog" aria-modal="true" aria-label="Photo">
        <button type="button" id="ipLightClose" aria-label="Close">&times;</button>
        <img src="" alt="" id="ipLightImg">
        <p id="ipLightCap"></p>
    </div>
@endsection

@section('scripts')
    <script>
        (function () {
            const total = {{ (int) $media->total() }};
            const exportUrl = @json(route('vendor.installation-photos.export', ['format' => '__F__']));
            const filters = @json(array_filter($f, fn ($v) => $v !== '' && $v !== null));
            const checks = () => Array.from(document.querySelectorAll('.ip-check'));
            const ticked = () => checks().filter(c => c.checked).map(c => c.value);
            const btn = document.getElementById('ipShareBtn'), menu = document.getElementById('ipShareMenu');

            function refresh() {
                const n = ticked().length;
                document.getElementById('ipShareCount').textContent = n ? '(' + n + ')' : '';
                document.getElementById('ipShareNote').textContent = n
                    ? 'Shares the ' + n + ' selected media.'
                    : 'Shares all ' + total + ' media in this list' + (total > 500 ? ' (first 500)' : '') + '. Tick media to share only those.';
                checks().forEach(c => c.closest('.ip-card').classList.toggle('is-ticked', c.checked));
                const all = document.getElementById('ipAll');
                if (all) all.checked = checks().length > 0 && checks().every(c => c.checked);
            }

            document.addEventListener('change', function (e) {
                if (e.target.id === 'ipAll') checks().forEach(c => { c.checked = e.target.checked; });
                if (e.target.id === 'ipAll' || e.target.classList.contains('ip-check')) refresh();
            });

            function setMenu(open) {
                menu.hidden = !open;
                btn.setAttribute('aria-expanded', String(open));
            }
            btn && btn.addEventListener('click', function (e) { e.stopPropagation(); setMenu(menu.hidden); });
            document.addEventListener('click', function (e) { if (!menu.contains(e.target)) setMenu(false); });

            menu.querySelectorAll('button[data-format]').forEach(function (b) {
                b.addEventListener('click', function () {
                    const params = new URLSearchParams(filters);
                    ticked().forEach(id => params.append('ids[]', id));
                    setMenu(false);
                    if (b.dataset.format === 'ppt') {
                        Swal.fire({ icon: 'info', title: 'Preparing the PPT', text: 'The download starts in a moment. A long list can take a minute.', timer: 3500, showConfirmButton: false });
                    }
                    window.location.href = exportUrl.replace('__F__', b.dataset.format) + (params.toString() ? '?' + params : '');
                });
            });

            // Category / Landmark: show the matching media as soon as one is picked.
            // A new category gets its own landmark list, so the landmark resets.
            document.querySelectorAll('#ipFilters .ip-auto').forEach(function (sel) {
                sel.addEventListener('change', function () {
                    if (sel.id === 'ip-cat') document.getElementById('ip-lm').value = '';
                    sel.form.submit();
                });
            });

            // Photo viewer
            const light = document.getElementById('ipLight');
            document.addEventListener('click', function (e) {
                const t = e.target.closest('.ip-main, .ip-thumb');
                if (!t) return;
                document.getElementById('ipLightImg').src = t.dataset.src;
                document.getElementById('ipLightCap').textContent = t.dataset.caption || '';
                light.hidden = false;
            });
            function closeLight() { light.hidden = true; document.getElementById('ipLightImg').src = ''; }
            document.getElementById('ipLightClose').addEventListener('click', closeLight);
            light.addEventListener('click', function (e) { if (e.target === light) closeLight(); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !light.hidden) closeLight(); });

            refresh();
        })();
    </script>
@endsection
