@extends('superadm.layout.master')

@section('content')
    @if (!empty($apiFailures))
        <div class="alert alert-danger d-flex justify-content-between align-items-start flex-wrap" role="alert"
             style="border-left:5px solid #DC2626;border-radius:10px;gap:10px">
            <div>
                <div style="font-weight:700;font-size:15px;margin-bottom:4px">
                    <i class="fa-solid fa-triangle-exclamation"></i> Location Insights API problem in the last 24 hours
                </div>
                @foreach ($apiFailures as $f)
                    <div style="margin-top:4px">
                        <b>{{ $f['label'] }}:</b> {{ $f['reason'] }}
                        <span class="text-muted">· {{ $f['count'] }} failed {{ \Illuminate\Support\Str::plural('request', $f['count']) }}, last at {{ $f['last_at'] }}</span>
                        <div style="font-size:13px">{{ $f['todo'] }}</div>
                    </div>
                @endforeach
            </div>
            <a href="{{ route('media.insights.usage') }}" class="btn btn-sm btn-danger" style="white-space:nowrap">Open API Request Manager</a>
        </div>
    @endif
    <!-- ============================================================== -->
    <!-- Start Page Content -->
    <!-- ============================================================== -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    <div class="row">
                        <!-- Roles Card -->
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('area.list') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-role">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white d-inline-block text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-account-key mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h3 class="mb-0 font-weight-light-new new-font-size">
                                                    Area <strong>{{ $allArea }}</strong>
                                                </h3>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('city.list') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-role">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white d-inline-block text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-account-key mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h3 class="mb-0 font-weight-light-new new-font-size">
                                                    City <strong>{{ $allcity }}</strong>
                                                </h3>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                        <!-- Designations Card -->
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('media.list') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-designation">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white d-inline-block text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-id-card mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h3 class="mb-0 font-weight-light-new new-font-size">
                                                    Media <strong>{{ $allMediaManagement }}</strong>
                                                </h3>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('vendor.list') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-role">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white d-inline-block text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-account-key mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h3 class="mb-0 font-weight-light-new new-font-size">
                                                    Vendor <strong>{{ $allvendor }}</strong>
                                                </h3>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                        <!-- Plants Card -->
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('category.list') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-plants ">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white d-inline-block text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-factory mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h3 class="mb-0 font-weight-light-new new-font-size">
                                                    Category <strong>{{ $allCategory }}</strong>
                                                </h3>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                        <!-- Plants Card -->
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('illumination.list') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-department">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white d-inline-block text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-domain mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h3 class="mb-0 font-weight-light-new new-font-size">
                                                    Illumination <strong>{{ $allIllumination }}</strong>
                                                </h3>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>

                        <!-- Contact us Card -->
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('contact-us.list') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-department">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white d-inline-block text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-email-outline mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h3 class="mb-0 font-weight-light-new new-font-size">
                                                    Contact Enquiry
                                                    <strong>{{ $latestContactCount }}</strong>
                                                </h3>
                                                <small>Last 15 Days</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>

                        <!-- Booking count Card -->
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('admin.booking.list-booking') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-projects">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white d-inline-block text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-calendar-check mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h3 class="mb-0 font-weight-light-new new-font-size">
                                                    Bookings
                                                    <strong>{{ $latestBookingCount }}</strong>
                                                </h3>
                                                <small>Last 15 Days</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>

                        {{-- Monthly booking Revenue count --}}
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('reports.revenue.index') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-department">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-cash mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h4 class="mb-0">
                                                    ₹ {{ formatAmountShort($monthlyRevenue) }}  (Online)
                                                </h4>
                                                <small>This Month Revenue</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>

                        {{-- Yearly booking Revenue count --}}
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('reports.revenue.index') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-department">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-chart-line mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h4 class="mb-0">
                                                    ₹ {{ formatAmountShort($yearlyRevenue) }} (Online)
                                                </h4>
                                                <small>This Year Revenue</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>

                        {{-- ONGOING CAMPAIGNS --}}
                        <div class="col-lg-3 col-md-6 mb-4">
                            <a href="{{ route('admin-campaing.list') }}" class="text-decoration-none text-dark">
                                <div class="card shadow-sm card-radius h-80">
                                    <div class="card-body bg-department">
                                        <div class="d-flex flex-row">
                                            <div
                                                class="round round-lg text-white text-center rounded-circle bg-dashboard-info">
                                                <i class="mdi mdi-bullhorn mdi-36px icon-padding"></i>
                                            </div>
                                            <div class="ml-2 align-self-center">
                                                <h3 class="mb-0 font-weight-bold">
                                                    {{ $ongoingCampaignCount }}
                                                </h3>
                                                <small>Ongoing Campaigns</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>


                        {{-- CATEGORY WISE MEDIA COUNT --}}
                        <div class="col-12 mt-4">
                            <h4 class="mb-3">Media Count by Category</h4>
                        </div>

                        @foreach ($categoryMediaCounts as $cat)
                            <div class="col-lg-3 col-md-6 mb-4">
                                <a href="{{ route('media.list') }}" class="text-decoration-none text-dark">
                                    <div class="card shadow-sm card-radius h-100 w-100">
                                        <div class="card-body bg-department d-flex align-items-center">
                                            <div class="d-flex flex-row">
                                                <div
                                                    class="round round-lg text-white text-center rounded-circle bg-dashboard-info">
                                                    <i class="mdi mdi-monitor-multiple mdi-36px icon-padding"></i>
                                                </div>
                                                <div class="ml-2 align-self-center">
                                                    <h3 class="mb-0 font-weight-light-new new-font-size">
                                                    {{ $cat->category_name }}
                                                    <strong>{{ $cat->media_count }}</strong>
                                                    </h3>
                                                    {{-- <h4 class="mb-0 font-weight-bold">
                                                        {{ $cat->media_count }}
                                                    </h4>
                                                    <small>{{ $cat->category_name }}</small> --}}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                            </div>
                        @endforeach
                    </div>

                </div>
            </div>
        </div>
    </div>
    <!-- ============================================================== -->
    <!-- End of Page Content -->
    <!-- ============================================================== -->
@endsection
