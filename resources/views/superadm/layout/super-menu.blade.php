<style>
    /* Make POST form button behave like sidebar <a> */
    .sidebar-form {
        width: 100%;
    }

    .sidebar-link {
        width: 100%;
        background: transparent;
        border: none;
        padding: 12px 20px;
        text-align: left;
        color: inherit;
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 14px;
        cursor: pointer;
    }

    /* Hover effect */
    .sidebar-link:hover {
        background-color: rgba(255, 255, 255, 0.1);
    }

    /* Active state */
    .nav-item.active .sidebar-link {
        background-color: #008f97;
        /* same as active menu */
        color: #fff;
    }

    /* Remove button outline */
    .sidebar-link:focus {
        outline: none;
        box-shadow: none;
    }



    /* Long menu names ("Vendor Inventory & Access", "API Request Manager") wrap
       beside their icon instead of being cut off: satish.css sets every menu
       label to white-space: nowrap. */
    .sidebar-nav #sidebarnav > li > a {
        display: flex;
        align-items: center;
        white-space: normal;
        line-height: 1.3;
    }

    .sidebar-nav #sidebarnav > li > a > i {
        flex: 0 0 auto;
    }

    /* The theme keeps 35px on the right of every link for a dropdown arrow;
       only menus with a submenu (Master, Reports) need it. */
    .sidebar-nav #sidebarnav > li:not(.has-sub) > a {
        padding-left: 12px;
        padding-right: 6px;
    }

    .sidebar-nav #sidebarnav > li > a > i {
        width: 26px;
    }

    /* The theme (colors/blue.css) paints a hovered link teal and its icon teal too, so the
       icon disappeared on hover: keep it white, like the selected item. */
    .sidebar-nav #sidebarnav li > a:hover i,
    .sidebar-nav #sidebarnav li > a:focus-visible i,
    .sidebar-nav #sidebarnav > li.active > a > i {
        color: #fff !important;
    }

    .sidebar-nav #sidebarnav > li > a > span {
        white-space: normal;
        min-width: 0;
    }

    .sidebar-nav #sidebarnav > li > a > span.badge {
        white-space: nowrap;
        flex: 0 0 auto;
    }

    /* Submenu entries (Master, Vendors, Reports): icon, then a label that wraps instead of being cut off. */
    .sidebar-nav #sidebarnav .submenu li > a {
        display: flex;
        align-items: center;
        gap: 8px;
        white-space: normal;
        line-height: 1.3;
    }

    .sidebar-nav #sidebarnav .submenu li > a > i {
        flex: 0 0 auto;
    }

    .sidebar-nav #sidebarnav .submenu li > a > span {
        white-space: normal;
        min-width: 0;
    }

    .nav-item.has-sub .submenu {
        display: none;
    }

    .nav-item.has-sub.open .submenu {
        display: block;
    }

    /* An open group (Master, Vendors, Reports): its links sit on a light teal panel. */
    .sidebar-nav #sidebarnav .nav-item.has-sub.open > .submenu {
        background-color: #E6F4F5;
        border-radius: 0 0 10px 10px;
        margin: 0 4px 8px;
        padding: 6px 0;
    }
</style>
<nav class="sidebar-nav">
    <ul id="sidebarnav">

        <li class="nav-item {{ request()->is('dashboard') ? 'active' : '' }}">
            <a href="{{ route('dashboard') }}">
                <i class="mdi mdi-view-dashboard"></i>
                <span>Dashboard</span>
            </a>
        </li>

        {{-- <li
            class="nav-item has-sub
            {{ request()->is('area/list*') || request()->is('illumination/list*') ? 'active open' : '' }}"> --}}
        @php
            $masterRoutes =
                request()->is('home-slider/*') ||
                request()->is('city/*') ||
                request()->is('area/*') ||
                request()->is('illumination/*') ||
                request()->is('category/*') ||
                request()->is('radius/*') ||
                request()->is('areatype/*') ||
                request()->is('landmark/*') ||
                request()->is('highway/*');
        @endphp

        <li class="nav-item has-sub {{ $masterRoutes ? 'active open' : '' }}">
            <a href="javascript:void(0)" class="has-sub-toggle">
                <i class="mdi mdi-file-chart"></i>
                <span>Master</span>
                <i class="mdi mdi-chevron-down float-end"></i>
            </a>

            <ul class="submenu">
                <li class="{{ request()->is('home-slider/list') || request()->is('home-slider/add') ? 'active' : '' }}">
                    <a href="{{ route('homeslider.list') }}">
                        <i class="mdi mdi-image-multiple"></i>
                        <span>Home Slider</span>
                    </a>
                </li>
                <li
                    class="{{ request()->is('city/list') || request()->is('city/add') || request()->is('city/edit/*') ? 'active' : '' }}">
                    <a href="{{ route('city.list') }}">
                        <i class="mdi mdi-domain"></i>
                        <span>City</span>
                    </a>
                </li>
                <li
                    class="{{ request()->is('area/list') || request()->is('area/add') || request()->is('area/edit/*') ? 'active' : '' }}">
                    <a href="{{ route('area.list') }}">
                        <i class="mdi mdi-domain"></i>
                        <span>Area</span>
                    </a>
                </li>
                <li
                    class="{{ request()->is('illumination/list') || request()->is('illumination/add') || request()->is('illumination/edit/*') ? 'active' : '' }}">
                    <a href="{{ route('illumination.list') }}">
                        <i class="mdi mdi-store"></i>
                        <span>Illumination</span>
                    </a>
                </li>
                <li
                    class="{{ request()->is('areatype/list') || request()->is('areatype/add') || request()->is('areatype/edit/*') ? 'active' : '' }}">
                    <a href="{{ route('areatype.list') }}">
                        <i class="mdi mdi-store"></i>
                        <span>Area Type</span>
                    </a>
                </li>
                <li
                    class="{{ request()->is('highway/list') || request()->is('highway/add') || request()->is('highway/edit/*') ? 'active' : '' }}">
                    <a href="{{ route('highway.list') }}">
                        <i class="mdi mdi-road-variant"></i>
                        <span>Highway</span>
                    </a>
                </li>
                <li
                    class="{{ request()->is('landmark/list') || request()->is('landmark/add') || request()->is('landmark/edit/*') ? 'active' : '' }}">
                    <a href="{{ route('landmark.list') }}">
                        <i class="mdi mdi-map-marker"></i>
                        <span>Landmark</span>
                    </a>
                </li>
                <li
                    class="{{ request()->is('category/list') || request()->is('category/add') || request()->is('category/edit/*') ? 'active' : '' }}">
                    <a href="{{ route('category.list') }}">
                        <i class="mdi mdi-domain"></i>
                        <span>Category</span>
                    </a>
                </li>
                <li
                    class="{{ request()->is('radius/list') || request()->is('radius/add') || request()->is('radius/edit/*') ? 'active' : '' }}">
                    <a href="{{ route('radius.list') }}">
                        <i class="mdi mdi-radius"></i>
                        <span>Radius</span>
                    </a>
                </li>
            </ul>
        </li>
        <li
            class="nav-item {{ request()->is('media/list') || request()->is('media/add') || request()->is('media/edit/*') ? 'active' : '' }}">
            <a href="{{ route('media.list') }}">
                <i class="mdi mdi-domain"></i>
                <span>Media Management</span>
            </a>
        </li>
        <li class="nav-item {{ request()->is('media/import-export') ? 'active' : '' }}">
            <a href="{{ route('media.import-export') }}">
                <i class="mdi mdi-swap-vertical"></i>
                <span>Import &amp; Export</span>
            </a>
        </li>
        {{-- ================= VENDORS: everything about vendors in one group ================= --}}
        @php
            $vpPending = \Illuminate\Support\Facades\DB::table('media_management')
                ->where('is_deleted', 0)->where('approval_status', 'pending')->count();
            $vpNewEnquiries = \App\Models\VendorEnquiry::where('status', 'new')->count();
            $vendorRoutes = request()->is('vendor/*') || request()->routeIs('admin.vendor.*');
            // Vendor notifications are shown on the top bell (layout/master), not here.
        @endphp
        <li class="nav-item has-sub {{ $vendorRoutes ? 'active open' : '' }}">
            <a href="javascript:void(0)" class="has-sub-toggle">
                <i class="mdi mdi-store"></i>
                <span>Vendors</span>
                @if ($vpPending + $vpNewEnquiries)<span class="badge badge-warning ml-1" title="Waiting: approvals and new enquiries">{{ $vpPending + $vpNewEnquiries }}</span>@endif
                <i class="mdi mdi-chevron-down float-end"></i>
            </a>
            <ul class="submenu">
                <li class="{{ request()->is('vendor/list') || request()->is('vendor/add') || request()->is('vendor/edit/*') ? 'active' : '' }}">
                    <a href="{{ route('vendor.list') }}"><i class="mdi mdi-store"></i><span>Vendor List</span></a>
                </li>
                <li class="{{ request()->routeIs('admin.vendor.inventory') ? 'active' : '' }}">
                    <a href="{{ route('admin.vendor.inventory') }}"><i class="mdi mdi-account-key"></i><span>Vendor Inventory &amp; Access</span></a>
                </li>
                <li class="{{ request()->routeIs('admin.vendor.approvals*') ? 'active' : '' }}">
                    <a href="{{ route('admin.vendor.approvals') }}"><i class="mdi mdi-check-decagram"></i><span>Vendor Approvals</span>
                        @if ($vpPending)<span class="badge badge-warning ml-1">{{ $vpPending }}</span>@endif</a>
                </li>
                <li class="{{ request()->routeIs('admin.vendor.activity') ? 'active' : '' }}">
                    <a href="{{ route('admin.vendor.activity') }}"><i class="mdi mdi-history"></i><span>Vendor Activity Log</span></a>
                </li>
                <li class="{{ request()->routeIs('admin.vendor.operations*') ? 'active' : '' }}">
                    <a href="{{ route('admin.vendor.operations') }}"><i class="mdi mdi-camera-outline"></i><span>Operations</span></a>
                </li>
                <li class="{{ request()->routeIs('admin.vendor.enquiries') ? 'active' : '' }}">
                    <a href="{{ route('admin.vendor.enquiries') }}"><i class="mdi mdi-email-multiple-outline"></i><span>Vendor Enquiries</span>
                        @if ($vpNewEnquiries)<span class="badge badge-warning ml-1">{{ $vpNewEnquiries }}</span>@endif</a>
                </li>
            </ul>
        </li>
        <li class="nav-item {{ request()->routeIs('media.insights.usage') ? 'active' : '' }}">
            <a href="{{ route('media.insights.usage') }}">
                <i class="mdi mdi-chart-donut"></i>
                <span>API Request Manager</span>
            </a>
        </li>
        <li class="nav-item {{ request()->routeIs('admin-booking.index') ? 'active' : '' }}">
            <a href="{{ route('admin-booking.index') }}">
                <i class="mdi mdi-calendar-check"></i>
                <span>Admin Booking</span>
            </a>
        </li>

        <li class="nav-item {{ request()->routeIs('admin.booking.list-booking') ? 'active' : '' }}">
            <form action="{{ route('admin.booking.list-booking') }}" method="POST" class="sidebar-form">
                @csrf
                <button type="submit" class="sidebar-link">
                    <i class="mdi mdi-calendar-check"></i>
                    <span> Booking List</span>
                </button>
            </form>
        </li>
        <li class="nav-item {{ request()->is('admin-campaing/list') ? 'active' : '' }}">
            <a href="{{ route('admin-campaing.list') }}">
                <i class="mdi mdi-account-key"></i>
                <span>Campaign List</span>
            </a>
        </li>
        <li
            class="nav-item {{ request()->is('website-user/list') || request()->is('website-user/add') || request()->is('website-user/edit/*') ? 'active' : '' }}">
            <a href="{{ route('website-user.list') }}">
                <i class="mdi mdi-account-key"></i>
                <span>Website User</span>
            </a>
        </li>

        <li class="nav-item {{ request()->is('contact-us/list') }}">
            <a href="{{ route('contact-us.list') }}">
                <i class="mdi mdi-account-key"></i>
                <span>Contact Us</span>
            </a>
        </li>

        <li class="nav-item {{ request()->is('requirements/*') ? 'active' : '' }}">
            <a href="{{ route('requirements.list') }}">
                <i class="mdi mdi-clipboard-text"></i>
                <span>Client Requirements</span>
            </a>
        </li>

        <li class="nav-item {{ request()->is('settings/portal-access') ? 'active' : '' }}">
            <a href="{{ route('settings.portal-access') }}">
                <i class="mdi mdi-timer-sand"></i>
                <span>Search Access</span>
            </a>
        </li>

        <!-- <li class="nav-item {{ request()->is('search-access/*') ? 'active' : '' }}">
            <a href="{{ route('search-access.users') }}">
                <i class="mdi mdi-account-clock"></i>
                <span>User Search Access</span>
            </a>
        </li> -->
        <li
            class="nav-item {{ request()->is('user-payment/list') || request()->is('user-payment/details/*') ? 'active' : '' }}">
            <a href="{{ route('user-payment.list') }}">
                <i class="mdi mdi-account-key"></i>
                <span>User Payment</span>
            </a>
        </li>
        <li
            class="nav-item has-sub {{ request()->is('reports/revenue*') || request()->is('reports/media*') ? 'active open' : '' }}">
            <a href="javascript:void(0)" class="has-sub-toggle">
                <i class="mdi mdi-file-chart"></i>
                <span>Reports</span>
                <i class="mdi mdi-chevron-down float-end"></i>
            </a>


            <ul class="submenu">
                <li class="{{ request()->is('reports/media*') ? 'active' : '' }}">
                    <a href="{{ route('reports.media.utilisation') }}">
                        <i class="mdi mdi-monitor-dashboard"></i>
                        Media Utilisation
                    </a>
                </li>

                <li class="{{ request()->is('reports/revenue*') ? 'active' : '' }}">
                    <a href="{{ route('reports.revenue.index') }}">
                        <i class="mdi mdi-currency-inr"></i>
                        Revenue Report
                    </a>
                </li>

                <li class="{{ request()->is('reports/revenue-graph') ? 'active' : '' }}">
                    <a href="{{ route('reports.revenue.graph') }}">
                        <i class="mdi mdi-chart-line"></i>
                        Revenue Graph
                    </a>
                </li>
            </ul>
        </li>
        <li class="nav-item">
            <a href="javascript:void(0)" class="logout-btn">
                <i class="mdi mdi-logout"></i>
                <span>Logout</span>
            </a>
        </li>
    </ul>
</nav>
<script>
    $(document).on('click', '.logout-btn', function(e) {
        e.preventDefault();

        Swal.fire({
            title: 'Are you sure?',
            text: 'Are you sure you want to logout?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#b0302a',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Yes, Logout',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = "{{ route('admin.logout') }}";
            }
        });
    });
</script>

<script>
    $(document).on('click', '.has-sub-toggle', function(e) {
        e.preventDefault();

        let parent = $(this).closest('.has-sub');

        // close other open submenus (optional)
        $('.nav-item.has-sub').not(parent).removeClass('open');

        parent.toggleClass('open');
    });
</script>
