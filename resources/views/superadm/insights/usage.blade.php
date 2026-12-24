@extends('superadm.layout.master')

@section('content')
    @php
        $svcColour = ['geoapify' => '#7C3AED', 'tomtom' => '#00929c', 'tomtom_traffic' => '#F97316'];
        $outcomeStyle = [
            'success' => ['#DCFCE7', '#166534'], 'cache_hit' => ['#E0F2FE', '#075985'], 'failed' => ['#FEE2E2', '#991B1B'],
            'quota_blocked' => ['#FEF3C7', '#92400E'], 'quota_exceeded' => ['#FEE2E2', '#991B1B'], 'disabled' => ['#F1F5F9', '#334155'],
            'not_configured' => ['#F1F5F9', '#334155'], 'missing_location' => ['#F1F5F9', '#334155'],
        ];
        $sourceLabel = ['scheduler' => 'Daily run', 'viewer' => 'Page view', 'admin' => 'Super Admin', 'admin_batch' => 'Run now', 'job' => 'Daily run', 'district' => 'District landmarks'];
        $on = fn ($k) => $settings[$k] ? 'checked' : '';
    @endphp
    <style>
        .am-card { background: #fff; border-radius: 12px; box-shadow: 0 8px 20px rgba(0, 0, 0, .06); margin-bottom: 24px; overflow: hidden; }
        .am-head { background: #00929c; color: #fff; padding: 12px 20px; font-weight: 600; font-size: 16px; display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; align-items: center; }
        .am-body { padding: 20px; }
        .am-muted { color: #6b7280; font-size: 13px; }
        .am-svc { background: #fff; border-radius: 12px; box-shadow: 0 8px 20px rgba(0, 0, 0, .06); padding: 18px 20px; height: 100%; border-top: 4px solid var(--c); display: flex; flex-direction: column; gap: 10px; }
        .am-svc h5 { margin: 0; font-size: 16px; font-weight: 700; color: #111827; }
        .am-pill { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .am-big { font-size: 30px; font-weight: 700; line-height: 1; color: #111827; }
        .am-big small { font-size: 14px; color: #6b7280; font-weight: 500; }
        .am-bar { height: 8px; border-radius: 999px; background: #EEF2F7; overflow: hidden; }
        .am-bar i { display: block; height: 100%; border-radius: 999px; }
        .am-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; text-align: center; }
        .am-stats div { background: #F8FAFC; border-radius: 8px; padding: 6px 2px; font-size: 11px; color: #6b7280; }
        .am-stats b { display: block; font-size: 16px; color: #111827; }
        .am-label { font-size: 12px; font-weight: 600; color: #374151; margin-bottom: 4px; display: block; }
        .am-row { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 12px 0; border-top: 1px solid #F1F5F9; }
        .am-row:first-child { border-top: 0; padding-top: 0; }
        .am-row strong { font-size: 14px; color: #111827; } .am-row .am-muted { font-size: 12px; }
        .am-switch { position: relative; width: 46px; height: 26px; flex: none; }
        .am-switch input { opacity: 0; width: 0; height: 0; position: absolute; }
        .am-switch span { position: absolute; inset: 0; border-radius: 999px; background: #CBD5E1; cursor: pointer; transition: background .15s; }
        .am-switch span::before { content: ''; position: absolute; width: 20px; height: 20px; left: 3px; top: 3px; border-radius: 50%; background: #fff; transition: transform .15s; box-shadow: 0 1px 3px rgba(0,0,0,.25); }
        .am-switch input:checked + span { background: #00929c; }
        .am-switch input:checked + span::before { transform: translateX(20px); }
        .am-switch input:focus-visible + span { outline: 3px solid #F97316; outline-offset: 2px; }
        .am-limit { display: grid; grid-template-columns: 1fr 120px; gap: 10px; align-items: center; padding: 8px 0; }
        .am-btn { background: #00929c; border: 1px solid #00929c; color: #fff !important; font-weight: 600; }
        .am-btn:hover { background: #007a82; border-color: #007a82; }
        .am-table thead th { background: #f8fafc; color: #374151; font-weight: 600; font-size: 13px; border-bottom: 1px solid #e5e7eb; border-top: 0; white-space: nowrap; }
        .am-table td { vertical-align: middle; border-top: 1px solid #f1f5f9; font-size: 13px; }
        .am-pager .page-item.active .page-link { background: #00929c; border-color: #00929c; color: #fff; }
        .am-pager .page-link { color: #00929c; }
        .am-reset { display: inline-flex !important; width: auto !important; align-items: center; gap: 4px; padding: 4px 12px; border: 1px solid #CBD5E1; border-radius: 4px; color: #475569 !important; background: #fff; font-size: 13px; font-weight: 600; text-decoration: none !important; }
        .am-reset:hover { background: #F1F5F9; }
        .am-run { display: grid; grid-template-columns: 1fr 90px auto; gap: 8px; align-items: end; padding: 12px 0; border-top: 1px solid #F1F5F9; }
        .am-run:first-of-type { border-top: 0; padding-top: 0; }
        .am-plbox { background: #F8FAFC; border: 1px solid #E5E7EB; border-radius: 10px; padding: 12px 14px; height: 100%; }
        .am-plbox > span { display: block; font-size: 12px; color: #6b7280; } .am-plbox b { display: block; font-size: 26px; color: #111827; line-height: 1.2; } .am-plbox small { color: #6b7280; }
        .am-plbox.bad { background: #FEF2F2; border-color: #FECACA; } .am-plbox.bad b { color: #B91C1C; }
        /* Today at a glance */
        .am-glance { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
        .am-tile { border: 1px solid #E5E7EB; border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 8px; }
        .am-tile h6 { margin: 0; font-size: 15px; font-weight: 700; color: #111827; display: flex; align-items: center; gap: 8px; }
        .am-tile h6 i { font-size: 20px; }
        .am-tile p { margin: 0; font-size: 14px; color: #334155; line-height: 1.5; }
        .am-tile .am-bar { height: 10px; }
        .am-status { border-radius: 10px; padding: 12px 16px; font-size: 14px; margin-bottom: 16px; }
        .am-status.ok { background: #ECFDF5; color: #065F46; border: 1px solid #A7F3D0; }
        .am-status.warn { background: #FFFBEB; color: #92400E; border: 1px solid #FDE68A; }
        .am-status ul { margin: 6px 0 0; padding-left: 18px; }
        .am-status li { margin-top: 3px; }
        /* Folded sections */
        details.am-more { background: #fff; border-radius: 12px; box-shadow: 0 8px 20px rgba(0, 0, 0, .06); margin-bottom: 24px; }
        details.am-more > summary { list-style: none; cursor: pointer; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; gap: 10px; font-weight: 600; font-size: 15px; color: #111827; }
        details.am-more > summary::-webkit-details-marker { display: none; }
        details.am-more > summary small { font-weight: 400; color: #6b7280; font-size: 13px; }
        details.am-more > summary .am-chev { color: #00929c; font-size: 13px; white-space: nowrap; }
        details.am-more > summary .am-chev::after { content: ' ▾'; }
        details.am-more[open] > summary .am-chev::after { content: ' ▴'; }
        details.am-more[open] > summary .am-chev .am-show { display: none; }
        details.am-more:not([open]) > summary .am-chev .am-hide { display: none; }
        details.am-more > .am-more-body { padding: 0 20px 20px; }
        details.am-sub { border: 1px solid #E5E7EB; border-radius: 10px; margin-top: 12px; }
        details.am-sub > summary { cursor: pointer; padding: 10px 14px; font-weight: 600; font-size: 14px; color: #111827; }
        details.am-sub > div { padding: 0 14px 12px; }
        @media (max-width: 991px) { .am-glance { grid-template-columns: 1fr; } }
        @media (max-width: 767px) { .am-stats { grid-template-columns: repeat(2, 1fr); } .am-run { grid-template-columns: 1fr 1fr; } .am-run > :first-child { grid-column: 1 / -1; } }
    </style>

    <div class="container-fluid">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-3" style="gap:10px">
            <div>
                <h4 class="mb-1" style="font-weight:600">API Request Manager</h4>
                <div class="am-muted">Geoapify and TomTom requests for Location Insights: what was used today, the limits and switches, and every request.</div>
            </div>
            @if ($updated)<div class="am-muted">Settings last saved {{ \Carbon\Carbon::parse($updated)->format('d M Y, h:i A') }}</div>@endif
        </div>

        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        {{-- ================= TODAY AT A GLANCE (plain language) ================= --}}
        @php
            $byKey = collect($cards)->keyBy('key');
            $pc = $byKey[$active];            // the service that gives nearby places
            $tc = $byKey['tomtom_traffic'];
            // The days entered under Limits & advanced settings decide the cycle and the hoardings per day.
            $placesDays  = $settings['places_cache_days'];
            $trafficDays = $settings['traffic_refresh_days'];
            $placesPer   = \App\Support\ApiControl::perDay('places') ?? \App\Support\ApiControl::autoPerDay('places');
            $trafficPer  = \App\Support\ApiControl::perDay('traffic') ?? \App\Support\ApiControl::autoPerDay('traffic');
            $placesCost  = $settings['places_provider'] === 'geoapify' ? max(1, (int) ceil($settings['geoapify_places'] / 20)) : 1;
            // A day's room: Geoapify's daily limit, or TomTom's monthly one spread over a 31-day month.
            $monthDays   = \App\Support\ApiControl::MONTH_DAYS;
            $placesLimit = $settings['places_provider'] === 'geoapify' ? $settings['geoapify_daily_limit'] : intdiv($settings['tomtom_monthly_limit'], $monthDays);
            $lastHourly = \App\Models\ApiUsageLog::whereIn('source', ['scheduler', 'job'])->max('requested_at');
            $lastHourly = $lastHourly ? \Carbon\Carbon::parse($lastHourly) : null;
            $hourlyWanted = $settings['places_auto'] || $settings['traffic_auto'];
            // The server scheduler (cron) touches a heartbeat every minute.
            $beat = \App\Support\ApiControl::heartbeat();
            $cronOk = $beat && $beat->gt(now()->subMinutes(5));
            $hourlyOk = !$hourlyWanted || $cronOk;
            $cronLine = '* * * * * cd ' . base_path() . ' && php artisan schedule:run >> /dev/null 2>&1';
            $runLabel = fn ($k) => \App\Support\ApiControl::RUN_EVERY[$settings['run_' . $k . '_every']][0];
            $hourLabel = fn ($h) => $h === 24 || $h === 0 ? '12 AM' : ($h < 12 ? $h . ' AM' : ($h === 12 ? '12 PM' : ($h - 12) . ' PM'));
            $anyTime = ($settings['run_from_hour'] === 0 && $settings['run_to_hour'] === 24) || $settings['run_from_hour'] === $settings['run_to_hour'];
            $pctOf = fn ($c) => $c['limit'] ? min(100, (int) round($c['used'] / $c['limit'] * 100)) : 100;
            $issues = [];
            if ($hourlyWanted && !$hourlyOk) {
                $issues[] = 'Automatic updates are not running: the server scheduler (cron) has ' . ($beat ? 'not run since ' . $beat->format('d M Y, h:i A') : 'never run') . '. Add the cron line shown under <b>Automatic updates</b> on the server, once.';
            }
            foreach ([$pc, $tc] as $c) {
                if (!$c['configured']) { $issues[] = e($c['name']) . ': the API key is not set.'; }
                elseif (!$c['enabled']) { $issues[] = e($c['name']) . ' is switched off.'; }
                elseif ($pctOf($c) >= 90) { $issues[] = e($c['name']) . ': ' . $pctOf($c) . '% of today\'s limit is used.'; }
            }
            if ($trafficPer * $monthDays > $settings['tomtom_traffic_monthly_limit']) {
                $issues[] = 'Traffic needs about <b>' . number_format($trafficPer * $monthDays) . '</b> requests a month (' . number_format($trafficPer) . ' hoardings a day), but the TomTom Traffic monthly limit is ' . number_format($settings['tomtom_traffic_monthly_limit']) . '. Raise the limit or the traffic days in <b>Controls → Limits &amp; advanced settings</b>.';
            }
            if ($placesPer * $placesCost > $placesLimit) {
                $issues[] = 'Places need <b>' . number_format($placesPer * $placesCost) . '</b> ' . ($placesCost > 1 || $settings['places_provider'] === 'geoapify' ? 'credits' : 'requests') . ' a day, but the limit allows ' . number_format($placesLimit) . ' a day.' . ($settings['places_provider'] === 'tomtom' ? ' TomTom gives 2,500 place requests a month; Geoapify gives 3,000 credits a day.' : '') . ' Raise the limit or the places days, or ask for fewer places per hoarding.';
            }
        @endphp
        <div class="am-card">
            <div class="am-head">Today at a glance <span style="font-weight:400;font-size:13px">{{ now()->format('d M Y') }}</span></div>
            <div class="am-body">
                @if ($issues)
                    <div class="am-status warn" role="status"><b><i class="mdi mdi-alert-outline"></i> Needs attention</b>
                        <ul>@foreach ($issues as $i)<li>{!! $i !!}</li>@endforeach</ul></div>
                @else
                    <div class="am-status ok" role="status"><b><i class="mdi mdi-check-circle-outline"></i> All good.</b> Requests are within the free plans and the hourly updates are running.</div>
                @endif
                <div class="am-glance">
                    <div class="am-tile">
                        <h6><i class="mdi mdi-map-marker-radius" style="color:{{ $svcColour[$active] }}"></i> Nearby places</h6>
                        <p><b>{{ number_format($pc['used']) }}</b> of {{ number_format($pc['limit']) }} {{ $active === 'geoapify' ? 'credits' : 'requests' }} used {{ $pc['period'] === 'month' ? 'this month' : 'today' }} ({{ $pc['name'] }}).@if ($pc['period'] === 'month') Today's share: {{ number_format($pc['today'] ?? 0) }}, {{ number_format($pc['remaining']) }} left.@endif</p>
                        <div class="am-bar"><i style="width:{{ $pctOf($pc) }}%;background:{{ $pctOf($pc) >= 90 ? '#DC2626' : $svcColour[$active] }}"></i></div>
                        <p class="am-muted"><b style="color:#111827">{{ number_format($coverage['places']) }}</b> of {{ number_format($coverage['media']) }} hoardings have places. Each is refreshed every <b style="color:#111827">{{ $placesDays }} {{ \Illuminate\Support\Str::plural('day', $placesDays) }}</b>.</p>
                    </div>
                    <div class="am-tile">
                        <h6><i class="mdi mdi-car" style="color:{{ $svcColour['tomtom_traffic'] }}"></i> Traffic</h6>
                        <p><b>{{ number_format($tc['used']) }}</b> of {{ number_format($tc['limit']) }} requests used this month (TomTom). Today's share: {{ number_format($tc['today']) }}, {{ number_format($tc['remaining']) }} left.</p>
                        <div class="am-bar"><i style="width:{{ $pctOf($tc) }}%;background:{{ $pctOf($tc) >= 90 ? '#DC2626' : $svcColour['tomtom_traffic'] }}"></i></div>
                        <p class="am-muted"><b style="color:#111827">{{ number_format($coverage['traffic']) }}</b> of {{ number_format($coverage['media']) }} hoardings have traffic. Each is refreshed every <b style="color:#111827">{{ $trafficDays }} {{ \Illuminate\Support\Str::plural('day', $trafficDays) }}</b>.</p>
                    </div>
                    <div class="am-tile">
                        <h6><i class="mdi mdi-clock-outline" style="color:#0F766E"></i> Automatic updates</h6>
                        @if (!$hourlyWanted)
                            <p>Switched off. No automatic runs: data is fetched only from <b>Run now</b>. The website shows stored data only.</p>
                        @elseif ($cronOk)
                            <p><b style="color:#166534">Server scheduler running</b> (checked {{ $beat->diffForHumans() }}).
                                Places {{ strtolower($runLabel('places')) }}, traffic {{ strtolower($runLabel('traffic')) }}, {{ $anyTime ? 'any time of day' : 'between ' . $hourLabel($settings['run_from_hour']) . ' and ' . $hourLabel($settings['run_to_hour']) }}.
                                @if ($lastHourly)<br>Last fetch {{ $lastHourly->diffForHumans() }}.@endif</p>
                        @else
                            <p><b style="color:#B45309">Server scheduler not running.</b> Add this line to the server's crontab once (as the web user):</p>
                            <div style="display:flex;gap:6px;align-items:center">
                                <code id="amCron" style="flex:1;min-width:0;overflow-x:auto;white-space:nowrap;background:#0F172A;color:#E2E8F0;padding:6px 8px;border-radius:6px;font-size:11px">{{ $cronLine }}</code>
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('amCron').innerText);this.innerText='Copied'">Copy</button>
                            </div>
                        @endif
                        <p class="am-muted">Each day it fetches about <b style="color:#111827">{{ number_format($placesPer) }}</b> hoardings for places and <b style="color:#111827">{{ number_format($trafficPer) }}</b> for traffic, so each hoarding is refreshed about every {{ $placesDays }} / {{ $trafficDays }} days.</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ================= TODAY, PER SERVICE (details) ================= --}}
        <details class="am-more">
            <summary>
                <span>Usage by service <small>· limits, success / saved / failed counts, last request</small></span>
                <span class="am-chev"><span class="am-show">Show details</span><span class="am-hide">Hide details</span></span>
            </summary>
            <div class="am-more-body">
        <div class="row">
            @foreach ($cards as $c)
                @php
                    $pct = $c['limit'] ? min(100, round($c['used'] / $c['limit'] * 100)) : 100;
                    $barColour = $pct >= 90 ? '#DC2626' : ($pct >= 70 ? '#D97706' : $svcColour[$c['key']]);
                    $isPlaces = $c['key'] !== 'tomtom_traffic';
                @endphp
                <div class="col-lg-4 mb-4">
                    <div class="am-svc" style="--c: {{ $svcColour[$c['key']] }}">
                        <div class="d-flex justify-content-between align-items-start" style="gap:8px">
                            <div>
                                <h5>{{ $c['name'] }}</h5>
                                <div class="am-muted" style="font-size:12px">
                                    {{ $c['key'] === 'tomtom_traffic' ? 'Road speed and congestion' : 'Nearby places and landmarks' }}
                                    @if ($isPlaces && $active === $c['key']) · <b style="color:#111827">used for places</b>@endif
                                </div>
                            </div>
                            @if (!$c['configured'])
                                <span class="am-pill" style="background:#FEE2E2;color:#991B1B">Key not set</span>
                            @elseif (!$c['enabled'])
                                <span class="am-pill" style="background:#F1F5F9;color:#334155">Off</span>
                            @elseif ($isPlaces && $active !== $c['key'])
                                <span class="am-pill" style="background:#F1F5F9;color:#334155">Standby</span>
                            @else
                                <span class="am-pill" style="background:#DCFCE7;color:#166534">On</span>
                            @endif
                        </div>
                        @php $free = \App\Support\ApiControl::FREE_LIMITS[$c['key']]; @endphp
                        <div style="background:#F0FDFA;border:1px solid #CCFBF1;border-radius:8px;padding:6px 10px;font-size:13px;color:#0F766E">
                            <b>Free plan:</b> {{ number_format($free['limit']) }} {{ $free['unit'] }} a {{ $free['period'] }}
                            <div class="am-muted" style="font-size:11px">{{ ucfirst($free['note']) }}</div>
                        </div>
                        @if ($c['limit'] > $free['limit'])
                            <div style="font-size:12px;color:#B45309">Your limit ({{ number_format($c['limit']) }}) is above the free plan. Requests past {{ number_format($free['limit']) }} may be billed or refused.</div>
                        @endif
                        @php $amWhen = $c['period'] === 'month' ? 'this month' : 'today'; @endphp
                        <div class="am-big">{{ number_format($c['used']) }} <small>/ {{ number_format($c['limit']) }} {{ $c['key'] === 'geoapify' ? 'credits' : 'requests' }} {{ $amWhen }}</small></div>
                        <div class="am-bar" role="img" aria-label="{{ $pct }}% of the limit used {{ $amWhen }}"><i style="width:{{ $pct }}%;background:{{ $barColour }}"></i></div>
                        <div class="d-flex justify-content-between am-muted" style="font-size:12px">
                            <span>{{ $c['period'] === 'month' ? 'Left today' : 'Remaining' }} <b style="color:#111827">{{ number_format($c['remaining']) }}</b>@if ($c['period'] === 'month') <span title="What is left of the month ÷ the days left">of today's {{ number_format($c['today'] ?? 0) }}</span>@endif</span>
                            <span>Due {{ $isPlaces && $active !== $c['key'] ? '—' : number_format($c['due']) }}</span>
                        </div>
                        <div class="am-stats">
                            <div><b>{{ $c['success'] }}</b>Success</div>
                            <div><b>{{ $c['saved'] }}</b>Saved data</div>
                            <div><b style="{{ $c['failed'] ? 'color:#B91C1C' : '' }}">{{ $c['failed'] }}</b>Failed</div>
                            <div><b>{{ $c['blocked'] }}</b>Stopped</div>
                        </div>
                        <div class="am-muted" style="font-size:12px">Last request: {{ $c['last_at'] ? $c['last_at']->format('d M Y, h:i A') . ' · ' . $c['last_at']->diffForHumans() : 'none yet' }}</div>
                        @if ($c['paused'])
                            <form method="POST" action="{{ route('media.insights.usage.clear-pause') }}" class="d-flex align-items-center justify-content-between" style="gap:8px;background:#FEF3C7;border-radius:8px;padding:8px 10px">
                                @csrf <input type="hidden" name="service" value="{{ $c['key'] }}">
                                <span style="font-size:12px;color:#92400E">Paused for a few minutes: the provider refused a request (429).</span>
                                <button class="btn btn-sm btn-outline-dark">Lift pause</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

            </div>
        </details>

        {{-- ================= PLANNER ================= --}}
        @php $pn = $plan['now']; @endphp
        <details class="am-more" id="amPlanner">
            <summary>
                <span>Free plan planner <small>· try other hoarding counts (Auto already does this for today's count)</small></span>
                <span class="am-chev"><span class="am-show">Show</span><span class="am-hide">Hide</span></span>
            </summary>
            <div class="am-more-body">
                <div class="row">
                    <div class="col-lg-5 mb-3">
                        <div class="am-muted mb-2">Try a number of hoardings and a refresh cycle. Each hoarding is fetched once per cycle, about the same number every day.</div>
                        <div class="d-flex flex-wrap mb-2" style="gap:6px">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-n="{{ $located }}">Today: {{ number_format($located) }}</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-n="7000">7,000</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-n="10000">10,000</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-n="15000">15,000</button>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-2"><label class="am-label" for="plN">Hoardings</label><input id="plN" type="number" min="1" class="form-control" value="{{ $located }}"></div>
                            <div class="col-6 mb-2"><label class="am-label" for="plD">Refresh every (days)</label><input id="plD" type="number" min="1" max="365" class="form-control" value="{{ $settings['traffic_refresh_days'] }}"></div>
                            <div class="col-6 mb-2"><label class="am-label" for="plP">Places per hoarding</label><select id="plP" class="form-control">
                                @foreach ($plan['choices'] as $c)<option value="{{ $c }}" @selected($settings['geoapify_places'] === $c)>{{ $c }} ({{ (int) ceil($c / 20) }} credit{{ $c > 20 ? 's' : '' }})</option>@endforeach</select></div>
                            <div class="col-6 mb-2"><label class="am-label" for="plF">Places come from</label><select id="plF" class="form-control">
                                <option value="geoapify" @selected($settings['places_provider'] === 'geoapify')>Geoapify</option>
                                <option value="tomtom" @selected($settings['places_provider'] === 'tomtom')>TomTom</option></select></div>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <div class="row" style="row-gap:12px">
                            <div class="col-sm-4"><div class="am-plbox"><span>Hoardings per day</span><b id="plPer">{{ number_format($pn['per_day']) }}</b><small>each one once in <span id="plDd">{{ $settings['traffic_refresh_days'] }}</span> days</small></div></div>
                            <div class="col-sm-4"><div class="am-plbox" id="plGeoBox"><span>Geoapify per day</span><b id="plGeo">{{ number_format($pn['geoapify_credits']) }}</b><small>credits of {{ number_format($plan['free']['geoapify']['limit']) }} free</small></div></div>
                            <div class="col-sm-4"><div class="am-plbox" id="plTtBox"><span>TomTom Traffic per month</span><b id="plTt">{{ number_format($pn['tomtom_requests']) }}</b><small>requests of {{ number_format($plan['free']['tomtom_traffic']['limit']) }} free</small></div></div>
                        </div>
                        <div id="plVerdict" class="mt-3" style="border-radius:10px;padding:12px 14px;font-size:14px"></div>
                        <div class="am-muted mt-2" style="font-size:12px">
                            Worst case: every Geoapify answer is full. Keep some room for pages opened by visitors and for Super Admin runs.
                            @if ($plan['room']['places'] !== null)
                                Today the daily runs may still fetch <b>{{ number_format($plan['room']['places']) }}</b> for places and <b>{{ number_format($plan['room']['traffic']) }}</b> for traffic.
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </details>

        <div class="row">
            {{-- ================= CONTROLS ================= --}}
            <div class="col-xl-7">
                <form method="POST" action="{{ route('media.insights.usage.save') }}" class="am-card">
                    @csrf
                    <div class="am-head">Controls <span style="font-weight:400;font-size:13px">Saved settings apply to the next request</span></div>
                    <div class="am-body">
                        <div class="row">
                            <div class="col-md-6">
                                <span class="am-label">Switches</span>
                                @foreach ([
                                    ['geoapify_enabled', 'Geoapify Places', 'Off: no Geoapify requests; saved places are shown.'],
                                    ['tomtom_enabled', 'TomTom Places', 'Off: no TomTom place requests.'],
                                    ['tomtom_traffic_enabled', 'TomTom Traffic', 'Off: no traffic requests; saved traffic is shown.'],
                                    ['places_auto', 'Daily places run', 'Fetches places for due hoardings once a day.'],
                                    ['traffic_auto', 'Daily traffic run', 'Fetches traffic for due hoardings once a day.'],
                                    ['spread_evenly', 'Spread evenly over the cycle', 'Each daily run fetches about hoardings ÷ refresh days, not everything at once.'],
                                ] as [$k, $t, $help])
                                    <div class="am-row">
                                        <div><strong>{{ $t }}</strong><div class="am-muted">{{ $help }}</div></div>
                                        <label class="am-switch"><input type="checkbox" name="{{ $k }}" value="1" {{ $on($k) }} aria-label="{{ $t }}"><span></span></label>
                                    </div>
                                @endforeach

                                {{-- When the automatic runs start; the server cron only has to call schedule:run every minute. --}}
                                <span class="am-label mt-3">Automatic run times</span>
                                @foreach (['places' => 'Places run', 'traffic' => 'Traffic run'] as $rk => $rl)
                                    <div class="am-limit" style="grid-template-columns:1fr 170px"><label for="run_{{ $rk }}" style="margin:0;font-size:13px;color:#111827">{{ $rl }}</label>
                                        <select id="run_{{ $rk }}" name="run_{{ $rk }}_every" class="form-control">
                                            {{-- Places and traffic: once a day only. --}}
                                            @foreach (['daily' => \App\Support\ApiControl::RUN_EVERY['daily']] as $ek => [$el])<option value="{{ $ek }}" @selected($settings['run_' . $rk . '_every'] === $ek)>{{ $el }}</option>@endforeach
                                        </select></div>
                                @endforeach
                                <div style="padding:8px 0">
                                    <label style="margin:0 0 6px;font-size:13px;color:#111827;display:block">Run only between
                                        <span class="am-muted" style="font-size:11px;display:block">12 AM → 12 AM = any time. e.g. 10 PM → 6 AM = nights only.</span></label>
                                    <div style="display:flex;gap:8px;align-items:center">
                                        <select name="run_from_hour" class="form-control" aria-label="From hour" style="flex:1">
                                            @for ($h = 0; $h <= 23; $h++)<option value="{{ $h }}" @selected($settings['run_from_hour'] === $h)>{{ $hourLabel($h) }}</option>@endfor
                                        </select>
                                        <span class="am-muted">to</span>
                                        <select name="run_to_hour" class="form-control" aria-label="To hour" style="flex:1">
                                            @for ($h = 1; $h <= 24; $h++)<option value="{{ $h }}" @selected($settings['run_to_hour'] === $h)>{{ $hourLabel($h) }}</option>@endfor
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="am-muted" style="font-size:13px">Places come from <b style="color:#111827">{{ $settings['places_provider'] === 'geoapify' ? 'Geoapify' : 'TomTom' }}</b>
                                    ({{ $settings['geoapify_places'] }} places per hoarding). Limits: places {{ $settings['places_provider'] === 'geoapify' ? number_format($settings['geoapify_daily_limit']) . ' credits a day' : number_format($settings['tomtom_monthly_limit']) . ' requests a month' }},
                                    traffic {{ number_format($settings['tomtom_traffic_monthly_limit']) }} requests a month.
                                    Hoardings per day: places {{ number_format(\App\Support\ApiControl::perDay('places') ?? 0) }}, traffic {{ number_format(\App\Support\ApiControl::perDay('traffic') ?? 0) }}.</div>
                                <div class="am-perday" style="margin:12px 0 4px;padding:12px;border:1px solid #FED7AA;background:#FFF7ED;border-radius:10px">
                                    @php $amActive = \App\Support\ApiControl::activeHoardings(); @endphp
                                    <span class="am-label" style="margin-top:0">Hoardings updated per day</span>
                                    <div class="am-muted" style="font-size:12px;margin-bottom:8px">
                                        The box shows the number each daily run uses. Change it and save to set your own (e.g. 250).
                                        Automatic = active hoardings ({{ number_format($amActive) }} now) ÷ the days entered under Limits &amp; advanced settings (Places, for / Traffic, refresh every); clear the box to go back to it.
                                        Changes apply from the next daily run; the daily API limits still apply.</div>
                                    @foreach ([['places', 'Nearby places (' . ($settings['places_provider'] === 'geoapify' ? 'Geoapify' : 'TomTom') . ')', 3000], ['traffic', 'Traffic (TomTom Traffic)', 2500]] as [$k, $t, $cap])
                                        @php
                                            $amAuto = \App\Support\ApiControl::autoPerDay($k);
                                            $amSet = (int) $settings[$k . '_per_day'];
                                        @endphp
                                        <div class="am-limit">
                                            <label for="{{ $k }}_pd" style="margin:0;font-size:13px;color:#111827">{{ $t }}
                                                <div class="am-muted" style="font-size:11px">{{ $amSet ? 'Set by you · automatic would be ' . number_format($amAuto) : 'Automatic today' }}</div></label>
                                            <input id="{{ $k }}_pd" name="{{ $k }}_per_day" type="number" min="0" max="{{ $cap }}" class="form-control"
                                                value="{{ old($k . '_per_day', $amSet ?: $amAuto) }}" placeholder="{{ $amAuto }}">
                                            <input type="hidden" name="{{ $k }}_per_day_auto" value="{{ $amSet ? -1 : $amAuto }}">
                                        </div>
                                        @error($k . '_per_day')<div class="text-danger" style="font-size:12px">{{ $message }}</div>@enderror
                                    @endforeach
                                </div>
                                <details class="am-sub" id="amAdvanced" @if ($errors->any()) open @endif>
                                    <summary>Limits &amp; advanced settings</summary>
                                    <div>
                                <label class="am-label" for="pp">Places come from</label>
                                <select id="pp" name="places_provider" class="form-control mb-3">
                                    <option value="geoapify" @selected($settings['places_provider'] === 'geoapify')>Geoapify</option>
                                    <option value="tomtom" @selected($settings['places_provider'] === 'tomtom')>TomTom</option>
                                </select>
                                <label class="am-label" for="gp">Geoapify places per hoarding</label>
                                <select id="gp" name="geoapify_places" class="form-control mb-3">
                                    @foreach ($plan['choices'] as $c)<option value="{{ $c }}" @selected($settings['geoapify_places'] === $c)>{{ $c }} places · up to {{ (int) ceil($c / 20) }} credit{{ $c > 20 ? 's' : '' }}</option>@endforeach
                                </select>
                                <span class="am-label">Limits</span>
                                <div class="am-muted" style="font-size:12px;margin-bottom:6px">TomTom's limits are per month; each day may use what is left of the month ÷ the days left.</div>
                                @foreach ([
                                    ['geoapify_daily_limit', 'Geoapify, credits a day', 'Free plan: 3,000 a day'],
                                    ['tomtom_monthly_limit', 'TomTom Places, requests a month', 'Free plan: 2,500 a month'],
                                    ['tomtom_traffic_monthly_limit', 'TomTom Traffic, requests a month', 'Free plan: 20,000 a month'],
                                ] as [$k, $t, $help])
                                    @if ($k === 'tomtom_monthly_limit' && $settings['places_provider'] === 'geoapify')
                                        {{-- Not used while places come from Geoapify; kept as is. --}}
                                        <input type="hidden" name="{{ $k }}" value="{{ old($k, $settings[$k]) }}">
                                        @continue
                                    @endif
                                    <div class="am-limit">
                                        <label for="{{ $k }}" style="margin:0;font-size:13px;color:#111827">{{ $t }}@if ($help)<div class="am-muted" style="font-size:11px">{{ $help }}</div>@endif</label>
                                        <input id="{{ $k }}" name="{{ $k }}" type="number" min="0" class="form-control" value="{{ old($k, $settings[$k]) }}" required>
                                    </div>
                                @endforeach
                                <span class="am-label mt-2">Refresh cycle</span>
                                <div class="am-muted" style="font-size:12px;margin-bottom:6px">Each hoarding is refreshed once in these days; hoardings per day = active hoardings ÷ days.</div>
                                <div class="am-limit"><label for="pcd" style="margin:0;font-size:13px;color:#111827">Places, for (days)</label>
                                    <input id="pcd" name="places_cache_days" type="number" min="1" max="365" class="form-control" value="{{ old('places_cache_days', $settings['places_cache_days']) }}" required></div>
                                <div class="am-limit"><label for="trd" style="margin:0;font-size:13px;color:#111827">Traffic, refresh every (days)</label>
                                    <input id="trd" name="traffic_refresh_days" type="number" min="1" max="365" class="form-control" value="{{ old('traffic_refresh_days', $settings['traffic_refresh_days']) }}" required></div>
                                    </div>
                                </details>
                            </div>
                        </div>
                        <div class="text-right mt-3"><button class="btn am-btn"><i class="mdi mdi-content-save"></i> Save Settings</button></div>
                    </div>
                </form>
            </div>

            {{-- ================= RUN NOW ================= --}}
            <div class="col-xl-5">
                <div class="am-card">
                    <div class="am-head">Run now</div>
                    <div class="am-body">
                        @php
                            // The last background batch of each kind: still going, or its result.
                            $amRunState = function (?array $r) {
                                if (!$r) return null;
                                $at = fn ($t) => \Carbon\Carbon::parse($t)->format('d M, h:i A');
                                return $r['running'] ?? false
                                    ? ['busy', 'Running in the background: ' . number_format($r['count']) . ' hoardings, started ' . $at($r['started_at']) . '. Reload to see when it is done.']
                                    : ['done', 'Last run (' . number_format($r['count']) . ', finished ' . $at($r['finished_at']) . '): ' . $r['result'] . '.'];
                            };
                        @endphp
                        <form method="POST" action="{{ route('media.insights.usage.run-places') }}" class="am-run">
                            @csrf
                            <div><strong style="font-size:14px">Places for due hoardings</strong><div class="am-muted" style="font-size:12px">{{ number_format(collect($cards)->firstWhere('key', $active)['due']) }} due · uses {{ ucfirst($active) }}</div></div>
                            <div><label class="am-label" for="np">How many</label><input id="np" name="count" type="number" min="1" max="{{ $runMax }}" value="50" class="form-control"></div>
                            @php $amState = $amRunState($runNow['places']); @endphp
                            <button class="btn am-btn" @disabled($amState && $amState[0] === 'busy') onclick="this.disabled=true;this.innerText='Starting…';this.form.submit()">{{ $amState && $amState[0] === 'busy' ? 'Running…' : 'Run' }}</button>
                            @if ($amState)<div class="am-muted" style="grid-column:1 / -1;font-size:12px;{{ $amState[0] === 'busy' ? 'color:#1E40AF' : '' }}" role="status">{{ $amState[1] }}</div>@endif
                        </form>
                        <form method="POST" action="{{ route('media.insights.usage.run-traffic') }}" class="am-run">
                            @csrf
                            <div><strong style="font-size:14px">Traffic for due hoardings</strong><div class="am-muted" style="font-size:12px">{{ number_format($cards[2]['due']) }} due · TomTom Traffic</div></div>
                            <div><label class="am-label" for="nt">How many</label><input id="nt" name="count" type="number" min="1" max="{{ $runMax }}" value="50" class="form-control"></div>
                            @php $amState = $amRunState($runNow['traffic']); @endphp
                            <button class="btn am-btn" @disabled($amState && $amState[0] === 'busy') onclick="this.disabled=true;this.innerText='Starting…';this.form.submit()">{{ $amState && $amState[0] === 'busy' ? 'Running…' : 'Run' }}</button>
                            @if ($amState)<div class="am-muted" style="grid-column:1 / -1;font-size:12px;{{ $amState[0] === 'busy' ? 'color:#1E40AF' : '' }}" role="status">{{ $amState[1] }}</div>@endif
                        </form>
                        <form method="POST" action="{{ route('media.insights.usage.run-one') }}" class="am-run" style="grid-template-columns:1fr 1fr auto">
                            @csrf
                            <div><label class="am-label" for="om">One hoarding</label><input id="om" name="media" class="form-control" placeholder="Code or ID, e.g. HD000034" value="{{ old('media') }}" required></div>
                            <div><label class="am-label" for="ow">Refresh</label><select id="ow" name="what" class="form-control">
                                <option value="both">Places and traffic</option><option value="places">Places only</option><option value="traffic">Traffic only</option></select></div>
                            <button class="btn am-btn" onclick="this.disabled=true;this.innerText='Running…';this.form.submit()">Run</button>
                        </form>
                        <p class="am-muted mb-0 mt-2" style="font-size:12px">Up to {{ $runMax }} hoardings per run, fetched in the background. The daily and monthly limits and the switches still apply, so a run stops early when the free amount for today is used; a fresh saved result costs nothing.</p>
                    </div>
                </div>
                {{-- Coverage now shows in Today at a glance. --}}
            </div>
        </div>

        {{-- ================= DISTRICT LANDMARKS ================= --}}
        @include('superadm.insights.districts', ['geo' => $byKey['geoapify']])

        {{-- ================= LAST 14 DAYS ================= --}}
        <div class="am-card">
            <div class="am-head">Requests, last 14 days <span style="font-weight:400;font-size:13px">Billed requests (Geoapify: credits)</span></div>
            <div class="am-body"><div style="height:260px"><canvas id="amChart" aria-label="Requests per day for each service" role="img"></canvas></div></div>
        </div>

        {{-- ================= AUTOMATIC RUN LOG (cron) ================= --}}
        @php
            $runBadge = ['success' => ['#DCFCE7', '#166534', 'Success'], 'stopped' => ['#FEF3C7', '#92400E', 'Stopped early'],
                         'failed' => ['#FEE2E2', '#991B1B', 'Failed'], 'running' => ['#DBEAFE', '#1E40AF', 'Running']];
            $runTime = fn ($ms) => $ms === null ? '—' : ($ms < 1000 ? $ms . ' ms' : ($ms < 60000 ? round($ms / 1000, 1) . ' s' : floor($ms / 60000) . ' min ' . round(($ms % 60000) / 1000) . ' s'));
        @endphp
        <div class="am-card" id="amRuns" style="scroll-margin-top:110px">
            <div class="am-head">Automatic run log
                <span style="font-weight:400;font-size:13px">Every cron run, newest first. Failed or stopped runs alert the admin bell and email {{ config('mail.admin_email') ?: '(ADMIN_EMAIL not set)' }}, at most every {{ \App\Support\CronLog::ALERT_EVERY_HOURS }} hours per run type.</span></div>
            <div class="am-body" style="padding:0">
                @if ($cronRuns->isEmpty())
                    <div style="padding:16px 20px" class="am-muted">No automatic runs recorded yet. They appear here after the server cron runs <code>php artisan schedule:run</code>.</div>
                @else
                    <div class="table-responsive"><table class="table mb-0" style="font-size:13px">
                        <thead><tr><th>Run</th><th>Started</th><th>Took</th><th>Status</th><th>Result</th><th>Email alert</th></tr></thead>
                        <tbody>
                        @foreach ($cronRuns as $run)
                            @php [$bg, $fg, $txt] = $runBadge[$run->status] ?? ['#F1F5F9', '#334155', ucfirst($run->status)]; @endphp
                            <tr>
                                <td style="white-space:nowrap">{{ $run->label() }}</td>
                                <td style="white-space:nowrap">{{ $run->started_at?->format('d M Y, h:i A') }}</td>
                                <td style="white-space:nowrap">{{ $runTime($run->duration_ms) }}</td>
                                <td><span style="background:{{ $bg }};color:{{ $fg }};padding:2px 8px;border-radius:10px;font-weight:600;white-space:nowrap">{{ $txt }}</span></td>
                                <td style="max-width:460px">
                                    {{ \Illuminate\Support\Str::limit($run->summary(), 140) ?: '—' }}
                                    @if ($run->output)
                                        <details><summary style="cursor:pointer;color:#00929c">Full output</summary>
                                            <pre style="white-space:pre-wrap;font-size:12px;max-height:260px;overflow:auto;background:#F8FAFC;padding:8px;border-radius:6px;margin:6px 0 0">{{ $run->output }}</pre></details>
                                    @endif
                                </td>
                                <td style="white-space:nowrap">
                                    @if ($run->alerted_at) Sent {{ $run->alerted_at->format('h:i A') }}
                                    @elseif ($run->alert_error) <span title="{{ $run->alert_error }}" style="color:#991B1B">Not sent</span>
                                    @else — @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @endif
            </div>
        </div>

        {{-- ================= REQUEST LOG ================= --}}
        <div class="am-card" id="amLog" style="scroll-margin-top:110px">
            <div class="am-head">Request log <span style="font-weight:400;font-size:13px">{{ number_format($logs->total()) }} {{ $logs->total() === 1 ? 'entry' : 'entries' }}{{ array_filter($filters) ? ' (filtered)' : '' }}</span></div>
            <form method="GET" action="{{ route('media.insights.usage') }}#amLog" class="am-body row" style="padding-bottom:6px">
                <div class="col-md-4 col-xl-2 mb-2"><label class="am-label" for="fs">Service</label>
                    <select id="fs" name="service" class="form-control"><option value="">All services</option>
                        @foreach (\App\Support\ApiControl::SERVICES as $k => $t)<option value="{{ $k }}" @selected(($filters['service'] ?? '') === $k)>{{ $t }}</option>@endforeach</select></div>
                <div class="col-md-4 col-xl-2 mb-2"><label class="am-label" for="fo">Outcome</label>
                    <select id="fo" name="outcome" class="form-control"><option value="">All outcomes</option>
                        @foreach ($outcomes as $k => $t)<option value="{{ $k }}" @selected(($filters['outcome'] ?? '') === $k)>{{ $t }}</option>@endforeach</select></div>
                <div class="col-md-4 col-xl-2 mb-2"><label class="am-label" for="fsrc">Started by</label>
                    <select id="fsrc" name="source" class="form-control"><option value="">All</option>
                        @foreach ($sources as $s)<option value="{{ $s }}" @selected(($filters['source'] ?? '') === $s)>{{ $sourceLabel[$s] ?? ucfirst($s) }}</option>@endforeach</select></div>
                <div class="col-md-4 col-xl-2 mb-2"><label class="am-label" for="ff">From date</label><input id="ff" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control"></div>
                <div class="col-md-4 col-xl-2 mb-2"><label class="am-label" for="ft">To date</label><input id="ft" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control"></div>
                <div class="col-md-4 col-xl-2 mb-2"><label class="am-label" for="fm">Media code</label><input id="fm" name="media" value="{{ $filters['media'] ?? '' }}" class="form-control" placeholder="e.g. HD000034"></div>
                <div class="col-12 mb-2 d-flex justify-content-end align-items-center" style="gap:8px">
                    @if (array_filter($filters))<a href="{{ route('media.insights.usage') }}#amLog" class="am-reset"><i class="mdi mdi-close"></i> Reset</a>@endif
                    <button class="btn am-btn btn-sm"><i class="mdi mdi-filter-variant"></i> Apply Filters</button>
                </div>
            </form>
            <div class="table-responsive">
                <table class="table am-table mb-0">
                    <thead>
                        <tr><th style="width:60px">Sr. No.</th><th>Date / Time</th><th>Service</th><th>Media</th><th>Started by</th><th>Outcome</th><th>HTTP</th><th>Results</th><th>Hits</th><th>Time</th><th>Note</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            @php [$obg, $ofg] = $outcomeStyle[$log->status] ?? ['#F1F5F9', '#334155']; @endphp
                            <tr>
                                <td class="am-muted">{{ $logs->firstItem() + $loop->index }}</td>
                                <td class="text-nowrap">{{ $log->requested_at?->format('d M Y') }}<div class="am-muted" style="font-size:12px">{{ $log->requested_at?->format('h:i:s A') }}</div></td>
                                <td class="text-nowrap"><span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:{{ $svcColour[$log->provider] ?? '#94A3B8' }};margin-right:6px"></span>{{ \App\Support\ApiControl::SERVICES[$log->provider] ?? ucfirst($log->provider) }}</td>
                                <td class="text-nowrap">
                                    @if ($log->media_id)
                                        <a href="{{ route('website.media-details', base64_encode($log->media_id)) }}" target="_blank" rel="noopener" style="color:#00929c;font-weight:600">{{ $codes[$log->media_id] ?? '#' . $log->media_id }}</a>
                                    @else<span class="am-muted">—</span>@endif
                                </td>
                                <td class="text-nowrap">{{ $sourceLabel[$log->source] ?? ucfirst((string) $log->source) }}</td>
                                <td class="text-nowrap"><span class="am-pill" style="background:{{ $obg }};color:{{ $ofg }}">{{ $outcomes[$log->status] ?? str_replace('_', ' ', ucfirst($log->status)) }}</span></td>
                                <td>{{ $log->http_status ?? '—' }}</td>
                                <td>{{ $log->result_count ?? '—' }}</td>
                                <td><b>{{ $log->credits_consumed }}</b></td>
                                <td class="text-nowrap">{{ $log->duration_ms !== null ? number_format($log->duration_ms) . ' ms' : '—' }}</td>
                                <td style="min-width:200px;max-width:340px;font-size:12px;color:#475569">{{ $log->error_message ?: '' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="11" class="text-center am-muted" style="padding:40px">No requests match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center am-pager" style="gap:12px;padding:14px 20px">
                <form method="GET" action="{{ route('media.insights.usage') }}#amLog" class="d-flex align-items-center am-muted" style="gap:6px">
                    @foreach ($filters as $k => $v)@if ($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
                    Show <select name="per_page" class="form-control form-control-sm" style="width:auto" onchange="this.form.submit()">
                        @foreach ([10, 25, 50, 100] as $p)<option value="{{ $p }}" @selected($perPage === $p)>{{ $p }}</option>@endforeach</select> per page
                </form>
                <span class="am-muted">@if ($logs->total())Showing {{ $logs->firstItem() }}–{{ $logs->lastItem() }} of {{ number_format($logs->total()) }}@endif</span>
                {{ $logs->fragment('amLog')->onEachSide(1)->links('pagination::bootstrap-4') }}
            </div>
        </div>
    </div>

    <script>
        (function () {
            // Geoapify per day; TomTom per month (31 days): Traffic 20,000, Search 2,500 when places come from TomTom.
            const GEO = {{ $plan['free']['geoapify']['limit'] }}, TTF = {{ $plan['free']['tomtom_traffic']['limit'] }}, TTS = {{ $plan['free']['tomtom']['limit'] }}, MD = {{ \App\Support\ApiControl::MONTH_DAYS }};
            const $ = id => document.getElementById(id), fmt = n => n.toLocaleString('en-IN');
            function calc() {
                const n = Math.max(1, +$('plN').value || 1), d = Math.max(1, +$('plD').value || 1), cost = Math.ceil(+$('plP').value / 20), from = $('plF').value;
                const per = Math.ceil(n / d), geo = from === 'geoapify' ? per * cost : 0, tt = per * MD, ts = from === 'tomtom' ? per * MD : 0;
                const maxPer = Math.min(from === 'geoapify' ? Math.floor(GEO / cost) : Infinity, Math.floor(TTF / MD), from === 'tomtom' ? Math.floor(TTS / MD) : Infinity);
                const minDays = Math.max(1, Math.ceil(n / maxPer)), geoOk = geo <= GEO, ttOk = tt <= TTF && ts <= TTS;
                $('plPer').textContent = fmt(per); $('plDd').textContent = d; $('plGeo').textContent = fmt(geo); $('plTt').textContent = fmt(tt);
                $('plGeoBox').classList.toggle('bad', !geoOk); $('plTtBox').classList.toggle('bad', !ttOk);
                const v = $('plVerdict');
                // Room left per day: Geoapify credits, or TomTom requests per day of the month.
                const head = Math.min(from === 'geoapify' ? GEO - geo : Infinity, Math.floor((TTF - tt) / MD), from === 'tomtom' ? Math.floor((TTS - ts) / MD) : Infinity);
                if (geoOk && ttOk && head >= Math.min(from === 'geoapify' ? GEO : Infinity, TTF / MD) * 0.1) {
                    v.style.cssText += ';background:#ECFDF5;color:#065F46';
                    v.innerHTML = '<b>Fits the free plans.</b> ' + fmt(n) + ' hoardings, each refreshed every ' + d + ' days. Room left per day: about ' + fmt(head) + '.';
                } else if (geoOk && ttOk) {
                    v.style.cssText += ';background:#FFFBEB;color:#92400E';
                    v.innerHTML = '<b>Fits, but only just.</b> Only about ' + fmt(head) + ' requests a day are left for visitors and retries.'
                        + (from === 'tomtom' ? ' Taking places from <b>Geoapify</b> leaves TomTom for traffic only.' : ' Try ' + (minDays + 1) + ' days, or fewer places per hoarding.');
                } else {
                    const tips = [];
                    tips.push('refresh every <b>' + minDays + ' days</b> or more');
                    if (from === 'geoapify' && !geoOk) {
                        const fitCost = Math.floor(GEO / per);
                        if (fitCost >= 1) tips.push('ask for <b>' + (fitCost * 20) + ' places</b> per hoarding');
                    }
                    if (from === 'tomtom' && ts > TTS) tips.push('take places from <b>Geoapify</b> (TomTom gives only ' + fmt(TTS) + ' place requests a month)');
                    v.style.cssText += ';background:#FEF2F2;color:#991B1B';
                    v.innerHTML = '<b>Over the free plan.</b> To stay free: ' + tips.join(', or ') + '.';
                }
            }
            ['plN', 'plD', 'plP', 'plF'].forEach(id => $(id).addEventListener('input', calc));
            document.querySelectorAll('#amPlanner [data-n]').forEach(b => b.addEventListener('click', () => { $('plN').value = b.dataset.n; calc(); }));
            calc();
        })();
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            if (!window.Chart) return;
            const d = @json($chart), names = @json(\App\Support\ApiControl::SERVICES), colours = @json($svcColour);
            new Chart(document.getElementById('amChart'), {
                type: 'bar',
                data: { labels: d.labels, datasets: Object.keys(names).map(function (k) { return { label: names[k], data: d[k], backgroundColor: colours[k], borderRadius: 4, maxBarThickness: 26 }; }) },
                options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } },
                    scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } } }
            });
        })();
    </script>
@endsection
