{{--
    AI Insights modal for the media lists (Super Admin and vendor panel).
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
</style>

<div class="iv-back" id="ivModal" role="dialog" aria-modal="true" aria-labelledby="ivTitle">
    <div class="iv-box">
        <div class="iv-head">
            <h3 id="ivTitle">AI Insights<small id="ivSub"></small></h3>
            <button type="button" class="iv-x" data-iv-close aria-label="Close">&times;</button>
        </div>
        <form id="ivForm" autocomplete="off">
            <div class="iv-body" id="ivBody"><div class="iv-help">Loading…</div></div>
            <div class="iv-foot">
                <span class="iv-msg" id="ivMsg" role="status"></span>
                <span>
                    <button type="button" class="iv-btn iv-clear" id="ivClear">Use calculated values</button>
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

    function render(d) {
        var c = d.calculated, m = d.manual, o = d.options, set = function (v) { return v != null ? '<span class="iv-tag">Manual</span>' : ''; };
        var trafficOpts = '<option value="">Use calculated</option>' + o.traffic_levels.map(function (l) {
            return '<option' + (m.traffic === l ? ' selected' : '') + '>' + esc(l) + '</option>'; }).join('');
        var audience = o.audience_types.map(function (t) {
            var v = m.audience && m.audience[t] != null ? m.audience[t] : '';
            return '<div><label for="iv-a-' + t + '">' + esc(t) + ' %</label><input class="iv-in" id="iv-a-' + t + '" name="audience[' + t + ']" type="number" min="0" max="100" step="1" value="' + esc(v) + '"></div>'; }).join('');
        var recs = Object.keys(o.sectors).map(function (s) {
            var cur = m.recommendations && m.recommendations[s] ? m.recommendations[s] : '';
            return '<div><label for="iv-r-' + s.replace(/\W/g, '') + '">' + esc(o.sectors[s].replace('Best for ', '')) + '</label><select class="iv-in" id="iv-r-' + s.replace(/\W/g, '') + '" name="recommendations[' + s + ']"><option value="">Use calculated</option>' +
                o.fits.map(function (f) { return '<option' + (cur === f ? ' selected' : '') + '>' + f + '</option>'; }).join('') + '</select></div>'; }).join('');
        var score = function (k) { return '<input class="iv-in" name="' + k + '" type="number" min="0" max="10" step="0.1" placeholder="Use calculated" value="' + (m[k] != null ? esc(m[k]) : '') + '">'; };

        var hist = d.history.length ? d.history.map(function (h) {
            return '<tr><td style="white-space:nowrap">' + esc(h.at) + '</td><td>' + esc(h.field) + '</td><td><span class="iv-old">' + esc(h.old) + '</span><br>' + esc(h.new) +
                '</td><td><span class="iv-kind ' + h.kind + '">' + (h.kind === 'auto' ? 'API' : 'Manual') + '</span> ' + esc(h.by) + (h.name ? ' · ' + esc(h.name) : '') + '</td></tr>'; }).join('')
            : '<tr><td colspan="4" style="color:#475569">No changes recorded yet. Every Geoapify / TomTom refresh and manual edit is listed here.</td></tr>';

        body.innerHTML =
            '<div class="iv-help">The <b>calculated</b> value comes from Geoapify / TomTom data and the scoring rules. Enter a <b>manual</b> value to show it on the website instead; leave it empty to keep the calculated one.' +
            (d.updated ? '<br>Last manual change: ' + esc(d.updated.at) + ' by ' + esc(d.updated.by) + '.' : '') + '</div>' +
            '<table class="iv-table"><thead><tr><th style="width:24%">Value</th><th style="width:26%">Calculated</th><th>Manual (shown on website)</th></tr></thead><tbody>' +
            '<tr><td>Estimated Daily Traffic' + set(m.traffic) + '</td><td class="iv-calc">' + esc(c.traffic || '—') + '</td><td><select class="iv-in" name="traffic">' + trafficOpts + '</select></td></tr>' +
            '<tr><td>Visibility Score' + set(m.visibility) + '</td><td class="iv-calc">' + num(c.visibility) + '</td><td>' + score('visibility') + '</td></tr>' +
            '<tr><td>Premium Location Rating' + set(m.premium) + '</td><td class="iv-calc">' + num(c.premium) + '</td><td>' + score('premium') + '</td></tr>' +
            '<tr><td>Audience Type' + set(m.audience) + '<br><small style="color:#475569">Shares must add up to 100%</small></td><td class="iv-calc">' + map(c.audience, true) + '</td><td><div class="iv-grid">' + audience + '</div></td></tr>' +
            '<tr><td>AI-Based Recommendations' + set(m.recommendations) + '</td><td class="iv-calc">' + map(c.recommendations, false) + '</td><td><div class="iv-grid">' + recs + '</div></td></tr>' +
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
    document.getElementById('ivClear').addEventListener('click', function () {
        if (confirm('Remove all manual values? The website will show the calculated values again.')) save(true);
    });
})();
</script>
