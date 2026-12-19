{{--
    AI Insights modal for the Super Admin media list.
    Include once per page with:
        $ivShowUrl / $ivSaveUrl  route URLs with __ID__ where the media id goes
    and put on each row:  <button type="button" class="iv-open" data-id="...">…</button>

    Shows the calculated Location Insights values, lets the user set manual ones
    (the website shows those instead; an empty box keeps the calculated value)
    and lists every change: previous → new, from Geoapify / TomTom refreshes
    and manual edits. Self-contained: its own CSS and plain JS, no framework.
--}}
<style>
    .iv-icon { border: 0; background: #FFF7ED; color: #EA580C; width: 34px; height: 34px; border-radius: 8px; cursor: pointer; font-size: 18px; line-height: 1; }
    .iv-icon:hover { background: #FFEDD5; }
    .iv-back { position: fixed; inset: 0; background: rgba(15, 23, 42, .55); z-index: 2000; display: none; align-items: flex-start; justify-content: center; padding: 30px 12px; overflow-y: auto; }
    .iv-back.on { display: flex; }
    .iv-box { background: #fff; border-radius: 14px; width: 100%; max-width: 920px; box-shadow: 0 24px 60px rgba(0,0,0,.25); font-size: 14px; color: #0F172A; }
    .iv-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 16px 20px; border-bottom: 1px solid #E2E8F0; }
    .iv-head h3 { margin: 0; font-size: 18px; font-weight: 700; }
    .iv-head small { color: #475569; font-weight: 400; display: block; margin-top: 2px; }
    .iv-acts { display: flex; gap: 8px; align-items: center; }
    .iv-how { border: 1px solid #FDBA74; background: #FFF7ED; color: #C2410C; height: 34px; padding: 0 12px; border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
    .iv-how:hover, .iv-how[aria-expanded="true"] { background: #FFEDD5; }
    .iv-how i { font-size: 15px; }
    .iv-steps { display: none; background: #FFFBF5; border: 1px solid #FED7AA; border-radius: 10px; padding: 12px 16px; margin-bottom: 14px; color: #1E293B; font-size: 13px; line-height: 1.55; }
    .iv-steps.on { display: block; }
    .iv-steps h5 { font-size: 14px; font-weight: 700; margin: 10px 0 4px; color: #9A3412; }
    .iv-steps h5:first-child { margin-top: 0; }
    .iv-steps ol { margin: 0; padding-left: 20px; }
    .iv-steps li { margin: 2px 0; }
    .iv-steps .iv-note { color: #475569; margin-top: 10px; }
    .iv-x { border: 0; background: #F1F5F9; width: 34px; height: 34px; border-radius: 8px; font-size: 20px; cursor: pointer; }
    .iv-body { padding: 16px 20px; }
    .iv-help { background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px; padding: 10px 12px; color: #334155; margin-bottom: 14px; }
    .iv-table { width: 100%; border-collapse: collapse; }
    .iv-table th, .iv-table td { border-bottom: 1px solid #EEF2F7; padding: 9px 8px; vertical-align: top; text-align: left; }
    .iv-table th { background: #F8FAFC; font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #475569; }
    .iv-calc { color: #334155; }
    .iv-in { width: 100%; padding: 7px 9px; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 14px; background: #fff; }
    .iv-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 6px 10px; }
    .iv-grid label { font-size: 12px; color: #475569; display: block; margin: 0 0 2px; }
    .iv-tag { display: inline-block; font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 10px; background: #DCFCE7; color: #166534; margin-left: 6px; }
    .iv-foot { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; padding: 14px 20px; border-top: 1px solid #E2E8F0; }
    .iv-btn { border: 0; border-radius: 8px; padding: 9px 16px; font-weight: 600; cursor: pointer; }
    .iv-save { background: #F97316; color: #fff; }
    .iv-clear { background: #F1F5F9; color: #0F172A; }
    .iv-msg { font-size: 13px; }
    .iv-msg.err { color: #B91C1C; } .iv-msg.ok { color: #15803D; }
    .iv-h4 { font-size: 15px; font-weight: 700; margin: 20px 0 8px; }
    .iv-hist { max-height: 300px; overflow: auto; border: 1px solid #EEF2F7; border-radius: 10px; }
    .iv-kind { font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 10px; white-space: nowrap; }
    .iv-kind.auto { background: #DBEAFE; color: #1E40AF; } .iv-kind.manual { background: #FFEDD5; color: #9A3412; }
    .iv-old { color: #64748B; text-decoration: line-through; }
    .iv-dates { display: block; margin-top: 6px; font-size: 12px; color: #475569; line-height: 1.5; }
    .iv-dates b { font-weight: 600; color: #334155; }
    .iv-dates .iv-exp { color: #B91C1C; font-weight: 600; }
    .iv-src { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 10px; margin-left: 6px; text-decoration: none; vertical-align: 1px; }
    .iv-src.api { background: #DBEAFE; color: #1E40AF; } .iv-src.man { background: #FFEDD5; color: #9A3412; } .iv-src.calc { background: #F1F5F9; color: #334155; }
    .iv-pn { font-size: 11px; color: #64748B; text-transform: uppercase; letter-spacing: .03em; margin-right: 4px; }
</style>

<div class="iv-back" id="ivModal" role="dialog" aria-modal="true" aria-labelledby="ivTitle">
    <div class="iv-box">
        <div class="iv-head">
            <h3 id="ivTitle">AI Insights<small id="ivSub"></small></h3>
            <div class="iv-acts">
                <button type="button" class="iv-how" id="ivHow" aria-expanded="false" aria-controls="ivSteps"
                    title="How each value is calculated"><i class="fa-solid fa-circle-info"></i> How values are calculated</button>
                <button type="button" class="iv-x" data-iv-close aria-label="Close">&times;</button>
            </div>
        </div>
        <form id="ivForm" autocomplete="off">
            <div class="iv-body">
                <div class="iv-steps" id="ivSteps">
                    <h5>Estimated Daily Traffic: from TomTom Traffic</h5>
                    <ol>
                        <li>Once a day, TomTom gives the current road speed and the free-flow (empty road) speed at the hoarding's location.</li>
                        <li>Current speed ÷ free-flow speed: 85% or more = <b>Free-flowing</b>, 65–84% = <b>Moderate</b>, 40–64% = <b>Heavy</b>, below 40% = <b>Very heavy traffic</b>. A closed road shows <b>Road closed</b>.</li>
                    </ol>
                    <h5>Visibility Score (out of 10): from the media's own details</h5>
                    <ol>
                        <li>Size (width × height): 600 sq ft or more = 4, 300+ = 3, 100+ = 2, smaller = 1.</li>
                        <li>Illumination: lit = 2, non-lit = 1, not recorded = 0.</li>
                        <li>Road exposure: highway = 3, urban = 3, rural = 2, not recorded = 0.</li>
                        <li>Facing recorded = 1.</li>
                        <li>Add the points (1 to 10).</li>
                    </ol>
                    <h5>Premium Location Rating (out of 10): from nearby places (Geoapify / TomTom)</h5>
                    @php
                        // The same steps as MediaScoringService::premiumLocation(): 75%, 40% and 10% of the places asked for.
                        $ivSource = config('services.insights.places_provider') === 'tomtom' ? 'tomtom' : 'geoapify';
                        $ivPlaces = max(1, (int) config("services.{$ivSource}.limit", 60));
                        $ivFrom = fn (int $percent) => intdiv($ivPlaces * $percent + 99, 100);
                    @endphp
                    <ol>
                        <li>Number of places within {{ config("services.{$ivSource}.radius", 1000) / 1000 }} km: {{ $ivFrom(75) }} or more = 3, {{ $ivFrom(40) }}+ = 2, {{ $ivFrom(10) }}+ = 1, fewer = 0.</li>
                        <li>Different kinds of place (hospitals, schools, offices…): 4 or more = 2, 2 or 3 = 1, only one = 0.</li>
                        <li>Premium places (malls, hotels, showrooms, banks, IT parks…): 3 or more = 2, 1 or 2 = 1, none = 0.</li>
                        <li>Add the points (7 at most), then ÷ 7 × 10. Example: 2 + 1 + 1 = 4 points, and 4 ÷ 7 × 10 = <b>5.7</b>.</li>
                        <li>At least 3 nearby places are needed. With fewer, no rating is shown.</li>
                    </ol>
                    <h5>Audience Type: from nearby places</h5>
                    <ol>
                        <li>Each nearby place is sorted by its kind: schools and colleges → <b>Students</b>; offices, banks, IT parks → <b>Corporate</b>; malls, markets, parks, hospitals, temples → <b>Family</b>; hotels, showrooms, jewellers → <b>Premium</b>.</li>
                        <li>The share is each group's count ÷ all matched places, as a %.</li>
                    </ol>
                    <h5>AI-Based Recommendations: from the values above</h5>
                    <ol>
                        <li>Each sector adds weighted points (0–100) from the audience shares, how busy the area is, road exposure and highway location.
                            For example, FMCG = Family 40% + Students 30% + busy surroundings 30%.</li>
                        <li>60 or more = <b>Strong fit</b>, 35–59 = <b>Moderate fit</b>, below 35 = <b>Low fit</b>.</li>
                    </ol>
                    <h5>Manual values</h5>
                    <ol>
                        <li>Enter a value in the Manual column and click <b>Save</b>: the website shows it instead of the calculated one, marked "Updated".</li>
                        <li>Leave a box empty (Calculated value) to keep the calculated value. <b>Reset to Calculated Values</b> removes all manual values.</li>
                        <li>Daily Geoapify / TomTom refreshes keep updating the calculated values; a manual value stays until you change or reset it.</li>
                    </ol>
                    <div class="iv-note">These are estimates and rule-based indicators, not measured audience counts.</div>
                </div>
                <div id="ivBody"><div class="iv-help">Loading…</div></div>
            </div>
            <div class="iv-foot">
                <span class="iv-msg" id="ivMsg" role="status"></span>
                <span>
                    <button type="button" class="iv-btn iv-clear" id="ivClear" title="Remove all manual values and show the calculated values on the website">Reset to Calculated Values</button>
                    <button type="submit" class="iv-btn iv-save" id="ivSave">Save</button>
                </span>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var SHOW = @json($ivShowUrl), SAVE = @json($ivSaveUrl), TOKEN = @json(csrf_token());
    var modal = document.getElementById('ivModal'), body = document.getElementById('ivBody'),
        form = document.getElementById('ivForm'), msg = document.getElementById('ivMsg'), currentId = null;

    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
    function num(v) { return v == null ? '—' : (Math.round(v * 10) / 10) + ' / 10'; }
    function map(o, pct) { if (!o) return '—'; return Object.keys(o).map(function (k) { return esc(k) + (o[k] == null ? '' : (pct ? ' ' + esc(o[k]) + '%' : ': ' + esc(o[k]))); }).join('<br>'); }
    function say(text, cls) { msg.textContent = text || ''; msg.className = 'iv-msg ' + (cls || ''); }
    function src(s) { if (!s) return ''; var c = s === 'Manual' ? 'man' : (s === 'Calculated' ? 'calc' : 'api'); return '<span class="iv-src ' + c + '">' + esc(s) + '</span>'; }

    function when(f) {
        var t = (d0.dates || {})[f];
        if (!t || !t.updated) return '<span class="iv-dates">Not fetched yet</span>';
        return '<span class="iv-dates"><b>Updated:</b> ' + esc(t.updated) + '<br>' +
            (t.expires ? '<b>Expires:</b> <span class="' + (t.expired ? 'iv-exp' : '') + '">' + esc(t.expires) + (t.expired ? ' (expired, refreshes in the next daily run)' : '') + '</span>'
                : '<b>Expires:</b> ' + esc(t.note || 'No expiry')) + '</span>';
    }
    var d0 = {};

    function render(d) {
        d0 = d;
        var c = d.calculated, m = d.manual, o = d.options, set = function (v) { return v != null ? '<span class="iv-tag">Manual</span>' : ''; };
        var trafficOpts = '<option value="">Calculated value (default)</option>' + o.traffic_levels.map(function (l) {
            return '<option' + (m.traffic === l ? ' selected' : '') + '>' + esc(l) + '</option>'; }).join('');
        var audience = o.audience_types.map(function (t) {
            var v = m.audience && m.audience[t] != null ? m.audience[t] : '';
            return '<div><label for="iv-a-' + t + '">' + esc(t) + ' %</label><input class="iv-in" id="iv-a-' + t + '" name="audience[' + t + ']" type="number" min="0" max="100" step="1" value="' + esc(v) + '"></div>'; }).join('');
        var recs = Object.keys(o.sectors).map(function (s) {
            var cur = m.recommendations && m.recommendations[s] ? m.recommendations[s] : '';
            return '<div><label for="iv-r-' + s.replace(/\W/g, '') + '">' + esc(o.sectors[s].replace('Best for ', '')) + '</label><select class="iv-in" id="iv-r-' + s.replace(/\W/g, '') + '" name="recommendations[' + s + ']"><option value="">Calculated value (default)</option>' +
                o.fits.map(function (f) { return '<option' + (cur === f ? ' selected' : '') + '>' + f + '</option>'; }).join('') + '</select></div>'; }).join('');
        var score = function (k) { return '<input class="iv-in" name="' + k + '" type="number" min="0" max="10" step="0.1" placeholder="Calculated value (default)" value="' + (m[k] != null ? esc(m[k]) : '') + '">'; };

        var hist = d.history.length ? d.history.map(function (h) {
            return '<tr><td style="white-space:nowrap">' + esc(h.at) + '</td><td>' + esc(h.field) + '</td><td><span class="iv-pn">Previous</span><span class="iv-old">' + esc(h.old) + '</span>' + src(h.old_src) +
                '<br><span class="iv-pn">New</span>' + esc(h.new) + src(h.new_src) +
                '</td><td><span class="iv-kind ' + h.kind + '">' + (h.kind === 'auto' ? 'API' : 'Manual') + '</span> ' + esc(h.by) + (h.name ? ' · ' + esc(h.name) : '') + '</td></tr>'; }).join('')
            : '<tr><td colspan="4" style="color:#475569">No changes recorded yet. Every Geoapify / TomTom refresh and manual edit is listed here.</td></tr>';

        body.innerHTML =
            '<div class="iv-help">The <b>calculated</b> value comes from Geoapify / TomTom data and the scoring rules. Enter a <b>manual</b> value to show it on the website instead; leave it empty to keep the calculated one.' +
            (d.updated ? '<br>Last manual change: ' + esc(d.updated.at) + ' by ' + esc(d.updated.by) + '.' : '') + '</div>' +
            '<table class="iv-table"><thead><tr><th style="width:24%">Value</th><th style="width:26%">Calculated</th><th>Manual (shown on website)</th></tr></thead><tbody>' +
            '<tr><td>Estimated Daily Traffic' + set(m.traffic) + '</td><td class="iv-calc">' + esc(c.traffic || '—') + when('traffic') + '</td><td><select class="iv-in" name="traffic">' + trafficOpts + '</select></td></tr>' +
            '<tr><td>Visibility Score' + set(m.visibility) + '</td><td class="iv-calc">' + num(c.visibility) + when('visibility') + '</td><td>' + score('visibility') + '</td></tr>' +
            '<tr><td>Premium Location Rating' + set(m.premium) + '</td><td class="iv-calc">' + num(c.premium) + when('premium') + '</td><td>' + score('premium') + '</td></tr>' +
            '<tr><td>Audience Type' + set(m.audience) + '<br><small style="color:#475569">Shares must add up to 100%</small></td><td class="iv-calc">' + map(c.audience, true) + when('audience') + '</td><td><div class="iv-grid">' + audience + '</div></td></tr>' +
            '<tr><td>AI-Based Recommendations' + set(m.recommendations) + '</td><td class="iv-calc">' + map(c.recommendations, false) + when('recommendations') + '</td><td><div class="iv-grid">' + recs + '</div></td></tr>' +
            '</tbody></table>' +
            '<div class="iv-h4">Value history <small style="font-weight:400;color:#475569">previous → new, from each API refresh and manual edit</small></div>' +
            '<div class="iv-hist"><table class="iv-table"><thead><tr><th>When</th><th>Value</th><th>Previous → New</th><th>Changed by</th></tr></thead><tbody>' + hist + '</tbody></table></div>';
    }

    function load(id) {
        currentId = id; say(''); body.innerHTML = '<div class="iv-help">Loading…</div>';
        modal.classList.add('on');
        fetch(SHOW.replace('__ID__', encodeURIComponent(id)), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) { body.innerHTML = '<div class="iv-help">' + esc(d.message || 'Not available.') + '</div>'; return; }
                document.getElementById('ivSub').textContent = (d.media.code || '') + ' · ' + (d.media.title || '');
                render(d);
            })
            .catch(function () { body.innerHTML = '<div class="iv-help">Could not load. Please try again.</div>'; });
    }

    function save(clearAll) {
        var data = new FormData(clearAll ? document.createElement('form') : form);
        data.append('_token', TOKEN);
        say('Saving…');
        fetch(SAVE.replace('__ID__', encodeURIComponent(currentId)), { method: 'POST', body: data,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) { say(d.message || 'Could not save.', 'err'); return; }
                render(d); say(d.message, 'ok');
            })
            .catch(function () { say('Could not save. Please try again.', 'err'); });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.iv-open');
        if (btn) { e.preventDefault(); e.stopPropagation(); load(btn.getAttribute('data-id')); return; }
        if (e.target === modal || e.target.closest('[data-iv-close]')) { modal.classList.remove('on'); }
    }, true);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') modal.classList.remove('on'); });
    form.addEventListener('submit', function (e) { e.preventDefault(); save(false); });
    var how = document.getElementById('ivHow'), steps = document.getElementById('ivSteps');
    how.addEventListener('click', function () {
        var on = steps.classList.toggle('on');
        how.setAttribute('aria-expanded', on ? 'true' : 'false');
        if (on) steps.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
    document.getElementById('ivClear').addEventListener('click', function () {
        if (confirm('Reset to calculated values? All manual values for this media are removed and the website shows the calculated values again.')) save(true);
    });
})();
</script>
