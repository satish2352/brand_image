{{-- The landmark(s) a search was made for, each with the hoardings found near it, and their pins on
     the page's map. Used by /search, shared shortlists and the vendor websites.

     $landmarks  LandmarkResults::panel()
     $mediaUrl   fn (int $id) => the hoarding's details page

     The page's map script calls LandmarkResults.attach(map) once its map is ready. --}}
@php
    $lmFirst = 10; // rows shown before "Show all"
    $lmOne = $landmarks['term'] === null;
    $lmRows = $landmarks['places'];
    $lmPins = array_map(fn ($l) => ['name' => $l['name'], 'lat' => $l['lat'], 'lng' => $l['lng']], $lmRows);
@endphp
<style>
    .lm { margin-bottom: 18px; padding: 16px 18px; background: #fff; border: 1px solid #E5E7EB; border-radius: 14px; color: #0F172A; font-family: 'Montserrat', sans-serif; }
    .lm h2 { margin: 0; font-size: 18px; font-weight: 700; line-height: 1.35; color: #0F172A; }
    .lm-sub { margin: 4px 0 0; font-size: 14px; color: #475569; }
    .lm-list { list-style: none; margin: 12px 0 0; padding: 0; }
    .lm-list > li { border-top: 1px solid #F1F5F9; }
    .lm-row { display: flex; align-items: center; gap: 12px; width: 100%; padding: 10px 4px; border: 0; background: none; text-align: left; font: inherit; color: inherit; cursor: pointer; }
    .lm-row:hover { background: #FAFAFA; }
    .lm-row:focus-visible { outline: 2px solid #7C3AED; outline-offset: -2px; border-radius: 8px; }
    .lm-dot { flex: none; width: 12px; height: 12px; border-radius: 50%; background: #7C3AED; border: 2px solid #fff; box-shadow: 0 0 0 1px #7C3AED; }
    .lm-name { flex: 1; min-width: 0; }
    .lm-name b { display: block; font-size: 14px; font-weight: 600; overflow-wrap: anywhere; }
    .lm-name small { font-size: 12px; color: #64748B; }
    .lm-count { flex: none; padding: 4px 10px; border-radius: 999px; background: #F1F5F9; color: #475569; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .lm-count.has { background: #DCFCE7; color: #166534; }
    .lm-media { margin: 0 0 12px 9px; padding: 2px 0 2px 18px; border-left: 2px solid #DDD6FE; }
    .lm-media div { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 12px; padding: 6px 0; font-size: 14px; }
    .lm-media a { font-weight: 600; color: #C2410C; }
    .lm-media .lm-far { margin-left: auto; font-weight: 600; white-space: nowrap; }
    .lm-media .lm-info { font-size: 13px; color: #64748B; }
    .lm-btn { padding: 8px 16px; border: 1px solid #CBD5E1; border-radius: 999px; background: #fff; font: 600 13px 'Montserrat', sans-serif; color: #0F172A; cursor: pointer; }
    .lm-btn:hover { background: #F8FAFC; }
    .lm-tomap { padding: 0; border: 0; background: none; font: 600 13px 'Montserrat', sans-serif; color: #6D28D9; text-decoration: underline; cursor: pointer; }
    .lm-credit { margin: 12px 0 0; font-size: 12px; text-align: right; }
    .lm-credit a { color: #64748B; }
    .lm [hidden] { display: none !important; }
    /* The map's colour key; vendor websites have their own (.vs-legend). */
    .lm-key { padding: 8px 12px; background: #fff; border-radius: 10px; box-shadow: 0 2px 8px rgba(15, 23, 42, .25); font: 600 13px/1.3 'Montserrat', sans-serif; color: #0F172A; }
    .lm-key span { display: flex; align-items: center; gap: 8px; padding: 3px 0; }
    .lm-key i { width: 12px; height: 12px; border-radius: 50%; }
    .lm-key svg { width: 12px; height: 16px; }
</style>
<section class="lm" id="landmarkResults" aria-label="Landmarks of this search">
    @if ($lmOne)
        <h2>{{ $lmRows[0]['name'] }}</h2>
        <p class="lm-sub">{{ $lmRows[0]['count'] ? $lmRows[0]['count'] . ' ' . Str::plural('hoarding', $lmRows[0]['count']) : 'No hoarding' }} within {{ $landmarks['distance'] }}{{ $lmRows[0]['count'] ? '' : '. Choose a larger distance in “Within”' }}.</p>
    @else
        <h2>“{{ $landmarks['term'] }}”: {{ number_format($landmarks['total']) }} {{ Str::plural('landmark', $landmarks['total']) }}</h2>
        <p class="lm-sub">
            @if (!$landmarks['total'])
                No saved landmark matches here. Try another word, or another district.
            @elseif ($landmarks['near'])
                {{ number_format($landmarks['near']) }} {{ $landmarks['near'] === 1 ? 'has' : 'have' }} hoardings within {{ $landmarks['distance'] }}.
            @else
                None has a hoarding within {{ $landmarks['distance'] }}. Choose a larger distance in “Within”.
            @endif
        </p>
    @endif
    @if ($lmRows)
        <ul class="lm-list">
            @foreach ($lmRows as $i => $l)
                <li data-lm="{{ $i }}" @if ($i >= $lmFirst) hidden @endif>
                    <button type="button" class="lm-row" aria-expanded="{{ $lmOne ? 'true' : 'false' }}">
                        <span class="lm-dot" aria-hidden="true"></span>
                        <span class="lm-name"><b>{{ $l['name'] }}</b>@if ($l['detail'])<small>{{ $l['detail'] }}</small>@endif</span>
                        <span class="lm-count {{ $l['count'] ? 'has' : '' }}">{{ $l['count'] ? $l['count'] . ' ' . Str::plural('hoarding', $l['count']) : 'None within ' . $landmarks['distance'] }}</span>
                    </button>
                    <div class="lm-media" @unless ($lmOne) hidden @endunless>
                        @foreach ($l['media'] as $m)
                            <div>
                                <a href="{{ $mediaUrl($m['id']) }}">{{ $m['title'] ?: $m['code'] }}</a>
                                <span class="lm-info">{{ $m['code'] }}{{ $m['code'] && $m['price'] ? ' · ' : '' }}{{ $m['price'] ? '₹ ' . number_format($m['price']) . ' / month' : '' }}</span>
                                <span class="lm-far">{{ \App\Http\Services\Insights\LandmarkResults::distance($m['m']) }} away</span>
                            </div>
                        @endforeach
                        @if ($l['count'] > count($l['media']))
                            <div class="lm-info">And {{ number_format($l['count'] - count($l['media'])) }} more within {{ $landmarks['distance'] }}.</div>
                        @endif
                        <div><button type="button" class="lm-tomap" hidden>Show on map</button></div>
                    </div>
                </li>
            @endforeach
        </ul>
        @if (count($lmRows) > $lmFirst)
            <button type="button" class="lm-btn" id="lmMore">Show all {{ number_format(count($lmRows)) }}</button>
        @endif
        @if ($landmarks['total'] > count($lmRows))
            <p class="lm-sub">The first {{ number_format(count($lmRows)) }} are listed. Choose a district or town to see the rest.</p>
        @endif
        {{-- Required by Geoapify's free plan wherever its places are shown: Geoapify and its data source. --}}
        @php $lmCredit = app(\App\Http\Services\Insights\GeoapifyPlacesService::class)->attribution(); @endphp
        <p class="lm-credit"><a href="{{ $lmCredit['url'] }}" target="_blank" rel="noopener">{{ $lmCredit['text'] }}</a> · <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap contributors</a></p>
    @endif
</section>
<script>
    window.LandmarkResults = (function () {
        const root = document.getElementById('landmarkResults');
        const places = @json($lmPins);
        const meters = {{ (int) $landmarks['meters'] }}, one = {{ $lmOne ? 'true' : 'false' }};
        let map = null, circle = null, key = null;

        const item = i => root.querySelector('[data-lm="' + i + '"]');

        function toggle(i, open) {
            const li = item(i), row = li.querySelector('.lm-row');
            li.hidden = false;
            row.setAttribute('aria-expanded', String(open));
            li.querySelector('.lm-media').hidden = !open;
        }

        // One line of the map's colour key.
        function explain(icon, text) {
            const line = document.createElement('span');
            line.innerHTML = icon;
            line.append(text);
            key.append(line);
        }
        // The landmark's distance circle; with `go` the map moves there too.
        function mark(i, go) {
            if (!map) return;
            const at = [places[i].lat, places[i].lng];
            if (!circle) {
                circle = L.circle(at, { radius: meters, color: '#7C3AED', weight: 2, dashArray: '6 5', fillOpacity: .07, interactive: false }).addTo(map);
                explain('<i style="border:1.5px dashed #7C3AED"></i>', @json('Within ' . $landmarks['distance']));
            }
            circle.setLatLng(at);
            if (go) map.fitBounds(circle.getBounds(), { padding: [20, 20] });
        }

        root.addEventListener('click', function (e) {
            const row = e.target.closest('.lm-row'), toMap = e.target.closest('.lm-tomap');
            if (row || toMap) {
                const i = +e.target.closest('[data-lm]').dataset.lm;
                const open = toMap || row.getAttribute('aria-expanded') !== 'true';
                if (row) toggle(i, open);
                if (open) mark(i, true);
                if (toMap && map) map.getContainer().scrollIntoView({ behavior: 'smooth', block: 'center' });
            } else if (e.target.id === 'lmMore') {
                root.querySelectorAll('[data-lm]').forEach(li => { li.hidden = false; });
                e.target.hidden = true;
            }
        });

        return {
            /** Put every landmark on the page's map: small purple dots, below the hoarding pins. */
            attach: function (m) {
                map = m;
                if (!places.length) return;
                key = map.getContainer().parentElement.querySelector('.vs-legend');
                if (!key) {
                    key = document.createElement('div');
                    key.className = 'lm-key';
                    const box = L.control({ position: 'topright' });
                    box.onAdd = () => key;
                    box.addTo(map);
                    explain('<svg viewBox="0 0 32 44" aria-hidden="true"><path d="M16 0C7.16 0 0 7.16 0 16c0 11.5 16 28 16 28s16-16.5 16-28C32 7.16 24.84 0 16 0z" fill="#F97316"/><circle cx="16" cy="16" r="6" fill="#fff"/></svg>', 'Hoarding');
                }
                explain('<i style="background:#7C3AED"></i>', 'Landmark');
                places.forEach(function (p, i) {
                    L.circleMarker([p.lat, p.lng], { radius: 7, color: '#fff', weight: 2, fillColor: '#7C3AED', fillOpacity: 1 })
                        .bindTooltip(p.name.replace(/[&<>"]/g, c => '&#' + c.charCodeAt(0) + ';'))
                        .on('click', function () { toggle(i, true); mark(i, true); item(i).scrollIntoView({ behavior: 'smooth', block: 'nearest' }); })
                        .addTo(map);
                });
                root.querySelectorAll('.lm-tomap').forEach(b => { b.hidden = false; });
                if (one) mark(0, false);
            }
        };
    })();
</script>
