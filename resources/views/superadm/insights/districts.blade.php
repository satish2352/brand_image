{{-- API Request Manager: landmarks of whole districts for the "Nearby Landmark" search.
     $districts  DistrictPlacesService::overview(), $districtsOnly  only the ticked ones, $geo  Geoapify's card --}}
@php
    $dlWhen = fn ($at) => $at ? \Carbon\Carbon::parse($at)->format('d M Y') : '—';
    $dlStates = $districts->sortBy('state_name', SORT_NATURAL)->groupBy('state_name');
    $dlCost = \App\Http\Services\Insights\GeoapifyPlacesService::DISTRICT_MAX_COST;
    $dlReady = $geo['configured'] && $geo['enabled'];
@endphp
<style>
    .dl-state td { background: #F8FAFC; font-weight: 700; color: #111827; }
    .dl-state .am-muted { font-weight: 400; }
    /* The admin theme hides checkboxes and radios to draw its own; these are the browser's. */
    .dl-check[type] { position: static !important; opacity: 1 !important; appearance: auto; width: 17px; height: 17px; margin: 0; flex: none; vertical-align: middle; accent-color: #00929c; }
    #dlTable b { font-weight: 600; color: #111827; } #dlTable [data-dl-fetch] { white-space: nowrap; }
    .dl-mode label { display: flex; align-items: center; gap: 8px; margin: 0 0 6px; font-size: 14px; color: #111827; cursor: pointer; }
    .dl-note { display: block; font-size: 12px; } .dl-note.ok { color: #166534; } .dl-note.bad { color: #991B1B; }
    .dl-num { text-align: right; font-variant-numeric: tabular-nums; }
</style>
<div class="am-card" id="amDistricts" style="scroll-margin-top:110px">
    <div class="am-head">District landmarks <span style="font-weight:400;font-size:13px">For the “Nearby Landmark” search</span></div>
    <form method="POST" action="{{ route('media.insights.usage.districts') }}" class="am-body">
        @csrf
        <p class="am-muted">Schools, hospitals, malls, temples, stations and more, for the whole district with all its towns. They are saved in the database, so searches cost nothing.
            Geoapify only. One district uses at most {{ number_format($dlCost) }} credits, most use far fewer, and is fetched again after {{ (int) config('services.geoapify.district_cache_days', 90) }} days.
            <b>{{ number_format($geo['remaining']) }}</b> credits left today.</p>
        @if (!$dlReady)
            <div class="am-status warn">{{ $geo['configured'] ? 'Geoapify is switched off, so no district can be fetched. Turn it on under Controls.' : 'The Geoapify API key is not set on the server.' }}</div>
        @elseif ($geo['limit'] < $dlCost)
            <div class="am-status warn">The Geoapify daily limit is {{ number_format($geo['limit']) }}. Districts need a limit of at least {{ number_format($dlCost) }}.</div>
        @elseif (!$settings['places_auto'])
            <div class="am-status warn">Automatic places updates are off, so districts are fetched only with “Fetch now”.</div>
        @endif
        @if ($districts->isEmpty())
            <p class="am-muted mb-0">No district has an active hoarding yet. Districts appear here by themselves.</p>
        @else
            <div class="dl-mode mb-3" role="radiogroup" aria-label="Districts fetched automatically">
                <label><input type="radio" name="mode" value="all" class="dl-check" @checked(!$districtsOnly)> Fetch every district with hoardings, new ones too</label>
                <label><input type="radio" name="mode" value="chosen" class="dl-check" @checked($districtsOnly)> Fetch only the districts I tick</label>
            </div>
            <div class="table-responsive">
                <table class="table am-table mb-0" id="dlTable">
                    <thead><tr><th style="width:36px"><span class="sr-only">Fetch</span></th><th>District</th><th class="dl-num">Hoardings</th><th class="dl-num">Landmarks</th><th>Last fetched</th><th>Next automatic fetch</th><th class="dl-num">Credits used</th><th></th></tr></thead>
                    @foreach ($dlStates as $state => $rows)
                        <tbody data-dl-state>
                            <tr class="dl-state">
                                <td><input type="checkbox" class="dl-check" data-dl-all aria-label="All districts of {{ $state }}"></td>
                                <td colspan="7">{{ $state }} <span class="am-muted">· {{ $rows->count() }} {{ Str::plural('district', $rows->count()) }}, {{ number_format($rows->sum('landmarks')) }} landmarks</span></td>
                            </tr>
                            @foreach ($rows as $d)
                                <tr data-dl-id="{{ $d->id }}" @if ($d->running) data-dl-running @endif>
                                    <td><input type="checkbox" class="dl-check" name="districts[]" value="{{ $d->id }}" aria-label="{{ $d->district_name }}" @checked($d->chosen)></td>
                                    <td><b>{{ $d->district_name }}</b>
                                        <span class="dl-note {{ $d->message ? ($d->ok ? 'ok' : 'bad') : '' }}" data-dl-note role="status">{{ $d->running ? 'Fetching…' : $d->message }}</span></td>
                                    <td class="dl-num">{{ number_format($d->hoardings) }}</td>
                                    <td class="dl-num">{{ $d->fetched_at ? number_format($d->landmarks) : '—' }}</td>
                                    <td>{{ $d->fetched_at ? $dlWhen($d->fetched_at) : 'Not yet' }}</td>
                                    <td>{{ !$d->chosen || !$settings['places_auto'] ? 'Not automatic' : ($d->due ? 'Next daily run' : $dlWhen($d->expires_at)) }}</td>
                                    <td class="dl-num">{{ $d->credits === null ? '—' : number_format($d->credits) }}</td>
                                    <td class="text-right"><button type="button" class="btn btn-sm btn-outline-secondary" data-dl-fetch data-url="{{ route('media.insights.usage.districts.fetch', $d->id) }}" @disabled(!$dlReady || $d->running)>Fetch now</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
            <div class="text-right mt-3"><button class="btn am-btn"><i class="mdi mdi-content-save"></i> Save Districts</button></div>
        @endif
    </form>
</div>
<script>
    (function () {
        const table = document.getElementById('dlTable');
        if (!table) return;
        const form = table.closest('form'), token = form.querySelector('[name=_token]').value;
        const rows = body => [...body.querySelectorAll('[name="districts[]"]')];

        // Ticks count only for "only the districts I tick"; a state's tick follows its districts.
        function show() {
            const chosen = form.elements.mode.value === 'chosen';
            table.querySelectorAll('[data-dl-state]').forEach(function (body) {
                const boxes = rows(body), all = body.querySelector('[data-dl-all]'), n = boxes.filter(b => b.checked).length;
                boxes.concat(all).forEach(b => { b.disabled = !chosen; });
                all.checked = n === boxes.length;
                all.indeterminate = n > 0 && n < boxes.length;
            });
        }
        form.addEventListener('change', function (e) {
            if (e.target.matches('[data-dl-all]')) rows(e.target.closest('tbody')).forEach(b => { b.checked = e.target.checked; });
            show();
        });
        show();

        function note(row, text, bad) {
            const el = row.querySelector('[data-dl-note]');
            el.textContent = text;
            el.className = 'dl-note' + (bad ? ' bad' : '');
        }
        const buttons = off => table.querySelectorAll('[data-dl-fetch]').forEach(b => { b.disabled = off; });

        // The fetch goes on in the background; the page is loaded again with the result.
        let timer = null;
        function watch() {
            buttons(true);
            clearTimeout(timer);
            timer = setTimeout(function () {
                fetch(@json(route('media.insights.usage.districts.status')), { headers: { Accept: 'application/json' } })
                    .then(r => r.ok ? r.json() : { running: true })
                    .then(d => d.running ? watch() : (location.hash = 'amDistricts', location.reload()))
                    .catch(watch);
            }, 3000);
        }
        table.addEventListener('click', function (e) {
            const button = e.target.closest('[data-dl-fetch]');
            if (!button) return;
            const row = button.closest('tr');
            note(row, 'Fetching… this can take a few minutes.');
            watch();
            fetch(button.dataset.url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } })
                .then(r => r.ok ? null : r.json().catch(() => ({})).then(function (d) {
                    clearTimeout(timer);
                    buttons(false);
                    note(row, d.message || 'Could not start. Reload the page and try again.', true);
                }))
                .catch(() => {});   // the page keeps watching the status
        });
        if (table.querySelector('[data-dl-running]')) watch();
    })();
</script>
