@php
    /** @var \App\Models\Vendor $vendor */
    $vendor = auth('vendor')->user();
    $vpUnread = \App\Models\PanelNotification::forVendor($vendor->id)->where('is_read', false)->count();
    $vpNewEnquiries = \App\Models\VendorEnquiry::forVendor($vendor->id)->whereNull('read_at')->count();
    $vpMediaCount = \Illuminate\Support\Facades\DB::table('media_management')
        ->where('vendor_id', $vendor->id)->where('is_deleted', 0)->count();
    $vpNav = [
        ['Dashboard', 'vendor.dashboard', 'fa-solid fa-table-cells-large', ['vendor.dashboard']],
        // Add Media is reached from the Media Management page and the dashboard, so it has no menu item of its own.
        ['Media Management', 'vendor.inventory', 'fa-solid fa-list', ['vendor.inventory', 'vendor.media.show', 'vendor.media.edit', 'vendor.media.create'], $vpMediaCount, 'total'],
        ['Availability', 'vendor.availability', 'fa-regular fa-calendar', ['vendor.availability']],
        ['Operations', 'vendor.operations', 'fa-solid fa-list-check', ['vendor.operations']],
        // Hidden for now (requirement unclear); the page still works at /vendor-panel/installation-photos.
        // ['Share Data to User', 'vendor.installation-photos', 'fa-solid fa-share-nodes', ['vendor.installation-photos']],
        ['Bookings', 'vendor.bookings', 'fa-regular fa-clipboard', ['vendor.bookings']],
        ['Reports', 'vendor.reports.utilisation', 'fa-solid fa-chart-column', ['vendor.reports.utilisation']],
        ['Enquiries', 'vendor.enquiries', 'fa-regular fa-envelope', ['vendor.enquiries'], $vpNewEnquiries],
        ['Website & Slider', 'vendor.website', 'fa-solid fa-globe', ['vendor.website']],
        ['Notifications', 'vendor.notifications', 'fa-regular fa-bell', ['vendor.notifications'], $vpUnread],
        ['Activity Log', 'vendor.activity', 'fa-solid fa-clock-rotate-left', ['vendor.activity']],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Vendor Panel') · Brand Adda</title>
    <link rel="icon" type="image/webp" href="{{ asset('assets/img/logo/brand_adda_browser.webp') }}">
    {{-- The admin theme is loaded because the shared Media Management form is
         built on it (Bootstrap 4 grid, form-control, modals). --}}
    <link href="{{ asset('asset/css/style.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('asset/css/vendor-panel.css') }}?v={{ @filemtime(public_path('asset/css/vendor-panel.css')) }}" rel="stylesheet">
    <script src="{{ asset('asset/plugins/jquery/jquery-3.6.0.min.js') }}"></script>
    @yield('styles')
    @stack('vendor-head')
</head>

<body class="vp-body">
    {{-- Restore the collapsed sidebar before first paint (no flicker). --}}
    <script>
        if (window.innerWidth > 820 && localStorage.getItem('vpSidebar') === 'collapsed') {
            document.body.classList.add('vp-collapsed');
        }
    </script>
    <div class="vp-backdrop" id="vpBackdrop" hidden></div>
    <div class="vp-shell">
        <aside class="vp-side" id="vpSide">
            {{-- The vendor's own logo, shown once on top (the card below then shows only the name and ID).
                 Without a logo, the card's initials tile stands in for it. Brand Adda is a small "Powered by" in the footer. --}}
            @if ($vendor->logo_url)
                <a href="{{ route('vendor.dashboard') }}" class="vp-side-logo vp-side-logo-vendor" title="Go to Dashboard"><img src="{{ $vendor->logo_url }}" alt="{{ $vendor->display_name }} – Dashboard"></a>
            @endif
            <div class="vp-vendor-chip {{ $vendor->logo_url ? 'has-logo' : '' }}">
                <div class="vp-mono">
                    @if ($vendor->logo_url)
                        <img src="{{ $vendor->logo_url }}" alt="">
                    @else
                        {{ $vendor->initials }}
                    @endif
                </div>
                {{-- Company name, the vendor's own full name (when different) and the Vendor ID,
                     each wrapping inside the sidebar instead of running past its edge. --}}
                <div class="vp-vendor-text">
                    <div class="vp-vendor-name" title="{{ $vendor->display_name }}">{{ $vendor->display_name }}</div>
                    @if (trim((string) $vendor->vendor_name) !== '' && mb_strtolower(trim((string) $vendor->vendor_name)) !== mb_strtolower($vendor->display_name))
                        <div class="vp-vendor-person" title="{{ $vendor->vendor_name }}">{{ $vendor->vendor_name }}</div>
                    @endif
                    <div class="vp-vendor-id"><span>Vendor ID</span>{{ $vendor->vendor_code }}</div>
                </div>
            </div>
            <nav class="vp-nav" aria-label="Vendor panel">
                @foreach ($vpNav as $item)
                    <a href="{{ route($item[1]) }}" class="{{ request()->routeIs(...$item[3]) ? 'active' : '' }}" title="{{ $item[0] }}">
                        <i class="{{ $item[2] }}" aria-hidden="true"></i>
                        <span>{{ $item[0] }}</span>
                        @if (!empty($item[4]))
                            {{-- A total (how many media) is grey; new items (enquiries, notifications) are orange. --}}
                            <span class="vp-count{{ ($item[5] ?? '') === 'total' ? ' vp-count-total' : '' }}"
                                @if (($item[5] ?? '') === 'total') title="{{ $item[4] }} media" @endif>{{ $item[4] }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>
            <a href="{{ url('/') }}" class="vp-side-foot" target="_blank" rel="noopener" title="Brand Adda – Maharashtra’s Outdoor Media Platform">
                <span>Powered by</span>
                <img src="{{ asset('assets/img/logo/brand_adda_light.png') }}" alt="Brand Adda">
            </a>
        </aside>

        <main class="vp-main">
            <header class="vp-top">
                <div style="display:flex;align-items:center;gap:14px;min-width:0">
                    <button type="button" class="vp-toggle" id="vpToggle" aria-controls="vpSide" aria-expanded="true" aria-label="Collapse menu" title="Collapse menu">
                        <i class="fa-solid fa-bars" aria-hidden="true"></i>
                    </button>
                    <div style="min-width:0">
                        <div class="vp-crumb">@yield('crumb', 'Vendor Panel')</div>
                        <h1 class="vp-title">@yield('heading', 'Dashboard')</h1>
                    </div>
                </div>
                <div class="vp-top-actions">
                    @yield('actions')
                    <a href="{{ route('vendor.notifications') }}" class="vp-bell"
                        aria-label="Notifications{{ $vpUnread ? ', ' . $vpUnread . ' unread' : '' }}">
                        <i class="fa-regular fa-bell" aria-hidden="true"></i>
                        @if ($vpUnread)
                            <span class="vp-dot">{{ $vpUnread }}</span>
                        @endif
                    </a>
                    {{-- Account menu: profile, password, logout. --}}
                    <div class="vp-user vp-user-menu" id="vpUserMenu">
                        <button type="button" class="vp-user-btn" aria-haspopup="true" aria-expanded="false" aria-controls="vpUserDrop">
                            <span class="vp-avatar">{{ $vendor->initials }}</span>
                            <span class="vp-user-text">
                                <span style="display:block;font-size:14px;font-weight:700">{{ $vendor->display_name }}</span>
                                <span class="vp-muted" style="display:block;font-size:12px">Vendor Admin</span>
                            </span>
                            <i class="fa-solid fa-chevron-down vp-user-caret" aria-hidden="true"></i>
                        </button>
                        <div class="vp-user-drop" id="vpUserDrop" role="menu" hidden>
                            <div class="vp-user-head">
                                <strong>{{ $vendor->display_name }}</strong>
                                <span>{{ $vendor->email }}</span>
                            </div>
                            <a href="{{ route('vendor.profile') }}" role="menuitem" class="{{ request()->routeIs('vendor.profile') ? 'is-on' : '' }}"><i class="fa-regular fa-user"></i>My Profile</a>
                            <a href="{{ route('vendor.password') }}" role="menuitem" class="{{ request()->routeIs('vendor.password') ? 'is-on' : '' }}"><i class="fa-solid fa-key"></i>Change Password</a>
                            <form method="POST" action="{{ route('vendor.logout') }}" style="margin:0">
                                @csrf
                                <button type="submit" role="menuitem"><i class="fa-solid fa-right-from-bracket"></i>Logout</button>
                            </form>
                        </div>
                    </div>
                    {{-- Logout lives in the account menu above (no separate button). --}}
                </div>
            </header>

            <div class="vp-content">
                @if (session('success') && !session('ops_focus'))
                    <div class="vp-alert vp-alert-success" role="status">{{ session('success') }}</div>
                @endif
                @if (session('info'))
                    <div class="vp-alert vp-alert-info" role="status">{{ session('info') }}</div>
                @endif
                @if (session('error') && !session('ops_focus'))
                    <div class="vp-alert vp-alert-error" role="alert">{{ session('error') }}</div>
                @endif
                @if ($errors->any() && !View::hasSection('form_errors_inline'))
                    <div class="vp-alert vp-alert-error" role="alert">
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                @yield('content')
            </div>
        </main>
    </div>

    <script src="{{ asset('asset/plugins/popper/popper.min.js') }}"></script>
    <script src="{{ asset('asset/plugins/bootstrap/js/bootstrap.min.js') }}"></script>
    <script src="{{ asset('asset/plugins/sweetalert/sweetalert2@11.js') }}"></script>
    <script>
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

        // Sidebar toggle: collapse to icons on desktop (remembered), slide-in menu on phones.
        (function () {
            const body = document.body, btn = document.getElementById('vpToggle'), backdrop = document.getElementById('vpBackdrop');
            const mobile = () => window.innerWidth <= 820;

            function sync() {
                const open = mobile() ? body.classList.contains('vp-menu-open') : !body.classList.contains('vp-collapsed');
                const label = mobile() ? (open ? 'Close menu' : 'Open menu') : (open ? 'Collapse menu' : 'Expand menu');
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                btn.setAttribute('aria-label', label);
                btn.title = label;
                backdrop.hidden = !(mobile() && open);
            }

            btn.addEventListener('click', function () {
                if (mobile()) {
                    body.classList.toggle('vp-menu-open');
                } else {
                    body.classList.toggle('vp-collapsed');
                    localStorage.setItem('vpSidebar', body.classList.contains('vp-collapsed') ? 'collapsed' : 'expanded');
                }
                sync();
            });
            backdrop.addEventListener('click', function () { body.classList.remove('vp-menu-open'); sync(); });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && body.classList.contains('vp-menu-open')) { body.classList.remove('vp-menu-open'); sync(); btn.focus(); }
            });
            window.addEventListener('resize', function () {
                if (mobile()) {
                    body.classList.remove('vp-collapsed');
                } else {
                    body.classList.remove('vp-menu-open');
                    body.classList.toggle('vp-collapsed', localStorage.getItem('vpSidebar') === 'collapsed');
                }
                sync();
            });
            sync();
        })();

        // Account menu (name in the header): open / close on click, close on outside click or Escape.
        (function () {
            const menu = document.getElementById('vpUserMenu');
            if (!menu) return;
            const btn = menu.querySelector('.vp-user-btn'), drop = document.getElementById('vpUserDrop');
            function set(open) {
                drop.hidden = !open;
                menu.classList.toggle('is-open', open);
                btn.setAttribute('aria-expanded', String(open));
            }
            btn.addEventListener('click', function (e) { e.stopPropagation(); set(drop.hidden); });
            document.addEventListener('click', function (e) { if (!menu.contains(e.target)) set(false); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !drop.hidden) { set(false); btn.focus(); } });
        })();

        // Confirm before any form marked data-confirm is submitted.
        $(document).on('submit', 'form[data-confirm]', function (e) {
            const form = this;
            if (form.dataset.confirmed) return;
            e.preventDefault();
            // data-confirm-text adds an explanation under the title; data-confirm-danger (deletes)
            // gives a red button and puts the focus on Cancel, so Enter does not delete by accident.
            const danger = 'confirmDanger' in form.dataset;
            Swal.fire({
                title: form.dataset.confirm,
                text: form.dataset.confirmText || undefined,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: danger ? '#DC2626' : '#F97316',
                cancelButtonColor: '#64748B',
                confirmButtonText: form.dataset.confirmButton || 'Yes, continue',
                cancelButtonText: 'Cancel',
                focusCancel: danger,
                customClass: { popup: 'ops-swal' }   // compact size on the Operations board
            }).then(function (r) {
                if (r.isConfirmed) {
                    form.dataset.confirmed = '1';
                    form.submit();
                }
            });
        });
    </script>
    @yield('scripts')
    @stack('vendor-scripts')
</body>

</html>
