@extends('vendor.layout')
@section('title', 'Operations')
@section('crumb', 'Vendor Panel / Operations')
@section('heading', 'Operations')


@section('content')
    <div class="vp-alert vp-alert-info" style="margin:0">
        <i class="fa-solid fa-circle-info"></i> Upload the installation, monitoring and end-date photos, share them with the user, mark the media removed and export the photos as PPT. Brand Adda sees every photo and can help too.
    </div>

    {{-- The same workflow as Super Admin (admin.vendor.operations), for this vendor's own bookings. --}}
    @include('operations._board', [
        'routes'     => ['index' => 'vendor.operations', 'photo' => 'vendor.operations.photo', 'share' => 'vendor.operations.share', 'complete' => 'vendor.operations.complete', 'ppt' => 'vendor.operations.ppt', 'pptList' => 'vendor.operations.ppt-list'],
        'canShare'   => true,
        'baseQuery'  => [],
        'canEdit'    => true,
        'showVendor' => false,
        'mediaUrl'   => fn ($id) => route('vendor.media.show', $id),
    ])
@endsection
