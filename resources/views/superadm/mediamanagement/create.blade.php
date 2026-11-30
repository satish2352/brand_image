@extends($formLayout ?? 'superadm.layout.master')
@section('styles')
    <style>
        #billboardsId,
        #mallMedia,
        #airportBranding,
        #transmitMedia,
        #officeBranding,
        #wallWrapSection,
        #hoardingExtra,
        #illuminationField,
        #busShelterSection,
        #radiusSection {
            display: none;
        }

        /* Inputs and textarea get red border on error */
        input.error,
        textarea.error {
            border-color: #dc3545 !important;
        }

        /* Keep dropdown normal - NO red color */
        select.error {
            border-color: #ced4da !important;
            /* default Bootstrap border */
            background-color: #fff !important;
        }

        /* Error text styling */
        label.error {
            color: #dc3545;
            font-size: 13px;
            margin-top: 2px;
        }

        .form-control .text-danger {
            min-height: 38px;
            display: initial;
            color: black !important;
        }

        #imagePreview {
            display: flex;
            flex-wrap: nowrap;
            /* stay in one line */
            gap: 10px;
            overflow-x: auto;
            /* horizontal scroll */
            overflow-y: hidden;
            max-width: 100%;
            padding-bottom: 8px;
            scrollbar-width: thin;
            /* Firefox */
        }

        .preview-img-box {
            width: 120px;
            height: 120px;
            border-radius: 6px;
            overflow: hidden;
            border: 1px solid #ccc;
            flex-shrink: 0;
            /* <<< THIS IS IMPORTANT */
        }


        /* Chosen photos: size under each, × to remove, red when over 600 KB. */
        .pick-tile { position: relative; width: 104px; flex-shrink: 0; }
        .pick-tile img { width: 104px; height: 88px; object-fit: cover; border-radius: 6px; border: 2px solid #E2E8F0; display: block; }
        .pick-tile.too-big img { border-color: #DC2626; }
        .pick-tile .pick-size { font-size: 11px; color: #475569; margin-top: 2px; line-height: 1.2; }
        .pick-tile.too-big .pick-size { color: #B91C1C; font-weight: 600; }
        .pick-tile .pick-remove { position: absolute; top: -7px; right: -7px; width: 24px; height: 24px; border-radius: 50%;
            border: 0; background: #DC2626; color: #fff; font-size: 15px; line-height: 24px; text-align: center; cursor: pointer; padding: 0;
            box-shadow: 0 1px 3px rgba(0,0,0,.3); }
        .pick-tile .pick-remove:focus-visible { outline: 2px solid #F97316; outline-offset: 2px; }

        .preview-img-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* ===== REMOVE RED BORDER FROM SELECT & FILE INPUT ===== */

        /* Select dropdown - never red */
        select.error,
        select.is-invalid {
            border-color: #ced4da !important;
            background-image: none !important;
        }

        /* File input - never red */
        input[type="file"].error,
        input[type="file"].is-invalid {
            border-color: #ced4da !important;
            box-shadow: none !important;
        }

        /* Keep error text RED */
        label.error,
        .invalid-feedback {
            color: #dc3545 !important;
            font-size: 13px;
        }

        /* Normal inputs keep red border */
        input.error:not([type="file"]),
        textarea.error {
            border-color: #dc3545 !important;
        }

        /*  */
    </style>
@endsection
@section('content')
    <div class="card shadow-sm">
        <div class="card-body">
            <h4 class="mb-4">{{ $formTitle ?? 'Add Media' }}</h4>
            @if (!empty($formIntro))
                @include($formIntro)
            @endif
            <form id="mediaForm" method="POST" action="{{ $formAction ?? route('media.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="row">
                    {{-- ================= BASIC INFO ================= --}}
                    <div class="col-md-4 mb-3">
                        <label>Category <span class="text-danger">*</span></label>
                        @php use Illuminate\Support\Str; @endphp
                        <select name="category_id" id="category_id"
                            class="form-control @error('category_id') is-invalid @enderror">
                            <option value="">Select Category</option>
                            @foreach ($categories as $cat)
                                @php
                                    $slug = \Illuminate\Support\Str::slug($cat->slug ?? $cat->category_name);
                                @endphp
                                <option value="{{ $cat->id }}" data-category="{{ $slug }}"
                                    {{ old('category_id') == $cat->id ? 'selected' : '' }}>
                                    {{ $cat->category_name }}
                                </option>
                            @endforeach
                        </select>
                        @error('category_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    @if (!empty($lockedVendor))
                        {{-- Vendor panel: the signed-in vendor, fixed. The server
                             ignores any posted vendor_id there anyway. --}}
                        <input type="hidden" name="vendor_id" id="vendor_id" value="{{ $lockedVendor->id }}">
                    @else
                    <div class="col-md-4 mb-3">
                        <label>Vendor <span class="text-danger">*</span></label>
                        <select name="vendor_id" id="vendor_id"
                            class="form-control @error('vendor_id') is-invalid @enderror">

                            <option value="">Select Vendor</option>

                            @foreach ($vendors as $vendor)
                                <option value="{{ $vendor->id }}" data-vendor-code="{{ $vendor->vendor_code }}"
                                    {{ old('vendor_id', $media->vendor_id ?? '') == $vendor->id ? 'selected' : '' }}>
                                    {{ $vendor->vendor_name }} - {{ $vendor->vendor_code }}
                                </option>
                            @endforeach
                        </select>

                        @error('vendor_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    @endif
                    @include('superadm.mediamanagement.partials.location-fields', ['fields' => ['state_id']])
                </div>

                <div class="row">
                    @include('superadm.mediamanagement.partials.location-fields', [
                        'fields' => ['district_id', 'city_id', 'area_id'],
                    ])
                </div>

                {{-- ============ HIGHWAY & LANDMARKS (Hoardings only) ============ --}}
                <div class="row" id="hoardingExtra">
                    <div class="col-md-6 mb-3">
                        <label>Highway</label>
                        <select name="highway_id" id="highway_id"
                            class="form-control @error('highway_id') is-invalid @enderror">
                            <option value="">Select Highway</option>
                            @foreach ($highways as $hw)
                                <option value="{{ $hw->id }}"
                                    {{ old('highway_id') == $hw->id ? 'selected' : '' }}>
                                    {{ $hw->highway_name }}
                                </option>
                            @endforeach
                        </select>
                        @error('highway_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>Landmarks <small class="text-muted">(select one or more)</small></label>
                        <select name="landmark_ids[]" id="landmark_ids" multiple
                            class="form-control landmark-select @error('landmark_ids') is-invalid @enderror">
                            @foreach ($landmarks as $lm)
                                <option value="{{ $lm->id }}"
                                    {{ collect(old('landmark_ids', []))->contains($lm->id) ? 'selected' : '' }}>
                                    {{ $lm->landmark_name }}
                                </option>
                            @endforeach
                        </select>
                        @error('landmark_ids')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                {{-- ============ MEDIA TITLE (every category) ============ --}}
                {{-- Outside #billboardsId on purpose: the website shows
                     "Media Title + Area" as a site's name, so every category
                     needs one, not just Hoardings. --}}
                {{-- Latitude / Longitude sit here rather than down with Width and
                     Height: they follow on from State → District → City → Area,
                     and they fill this line for every category so Media Title is
                     never left on a line of its own. --}}
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label>Media Title <span class="text-danger">*</span></label>
                        <input type="text" name="media_title" value="{{ old('media_title') }}"
                            class="form-control @error('media_title') is-invalid @enderror">
                        @error('media_title')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label>Latitude <span class="text-danger">*</span></label>
                        <input type="text" name="latitude" value="{{ old('latitude') }}"
                            class="form-control @error('latitude') is-invalid @enderror">
                        @error('latitude')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label>Longitude <span class="text-danger">*</span></label>
                        <input type="text" name="longitude" value="{{ old('longitude') }}"
                            class="form-control @error('longitude') is-invalid @enderror">
                        @error('longitude')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="row" id="billboardsId">
                    <div class="col-md-4 mb-3">
                        <label>Media Code</label>
                        <input type="text" id="media_code" class="form-control"
                            value="{{ old('media_code', $media->media_code ?? '') }}" disabled>

                        {{-- hidden field (ACTUAL value submit होईल) --}}
                        <input type="hidden" name="media_code" id="media_code_hidden">
                    </div>

                    <div class="col-md-4 mb-3">
                        <label>Facing <span class="text-danger">*</span></label>
                        <input type="text" name="facing" class="form-control @error('facing') is-invalid @enderror"
                            value="{{ old('facing') }}" placeholder="Enter facing">

                        @error('facing')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>




                    <div class="col-md-4 mb-3">
                        <label>Area Type <span class="text-danger">*</span></label>
                        <select name="areatype_id" class="form-control @error('areatype_id') is-invalid @enderror">
                            <option value="">Select</option>
                            @foreach ($areatype as $ill)
                                <option value="{{ $ill->id }}"
                                    {{ old('areatype_id') == $ill->id ? 'selected' : '' }}>
                                    {{ $ill->areatype_name }}
                                </option>
                            @endforeach
                        </select>
                        @error('areatype_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-12 mb-3">
                        <label>Address <span class="text-danger">*</span></label>
                        <textarea name="address" class="form-control @error('address') is-invalid @enderror" rows="2">{{ old('address') }}</textarea>
                        @error('address')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                {{-- ================= BUS SHELTER ================= --}}
                {{-- A shelter advertises on separate panels instead of one face,
                     so it replaces Width/Height with a size per panel. --}}
                <div class="row" id="busShelterSection">
                    <div class="col-12 mb-2">
                        <label class="fw-bold mb-0">Location Size (ft)</label>
                        <div class="text-muted small">
                            Enter the panels this shelter carries — width × height, then how many
                            boards of that size. Leave a panel blank if it has none.
                        </div>
                    </div>

                    @foreach (\App\Models\MediaLocationSize::POSITIONS as $position => $label)
                        <div class="col-md-4 mb-3">
                            <label>{{ $label }}</label>
                            <div class="d-flex align-items-center">
                                <input type="number" step="0.01" min="0"
                                    name="location_sizes[{{ $position }}][width]"
                                    value="{{ old('location_sizes.' . $position . '.width') }}"
                                    placeholder="Width"
                                    class="form-control location-size-input @error('location_sizes.' . $position . '.width') is-invalid @enderror">
                                <span class="mx-2 text-muted">&times;</span>
                                <input type="number" step="0.01" min="0"
                                    name="location_sizes[{{ $position }}][height]"
                                    value="{{ old('location_sizes.' . $position . '.height') }}"
                                    placeholder="Height"
                                    class="form-control location-size-input @error('location_sizes.' . $position . '.height') is-invalid @enderror">
                                <span class="mx-2 text-muted">—</span>
                                {{-- How many boards of this size sit at this
                                     position. Blank means one. --}}
                                <input type="number" step="1" min="1" max="99"
                                    name="location_sizes[{{ $position }}][quantity]"
                                    value="{{ old('location_sizes.' . $position . '.quantity') }}"
                                    placeholder="Qty" style="max-width:78px"
                                    class="form-control location-size-input @error('location_sizes.' . $position . '.quantity') is-invalid @enderror">
                            </div>
                            @error('location_sizes.' . $position . '.width')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                            @error('location_sizes.' . $position . '.height')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>
                    @endforeach

                    @error('location_sizes')
                        <div class="col-12"><div class="text-danger small">{{ $message }}</div></div>
                    @enderror
                </div>
                <div class="row" id="mallMedia">
                    <div class="col-md-6 mb-3">
                        <label>Mall Name <span class="text-danger">*</span></label>
                        <input type="text" name="mall_name" value="{{ old('mall_name') }}"
                            class="form-control @error('mall_name') is-invalid @enderror">
                        @error('mall_name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>Media Format <span class="text-danger">*</span></label>
                        <select name="media_format" class="form-control @error('media_format') is-invalid @enderror">
                            <option value="">Select Media Format</option>
                            <option value="Standee" {{ old('media_format') == 'Standee' ? 'selected' : '' }}>Standee
                            </option>
                            <option value="Backlit Panel" {{ old('media_format') == 'Backlit Panel' ? 'selected' : '' }}>
                                Backlit Panel</option>
                            <option value="LED" {{ old('media_format') == 'LED' ? 'selected' : '' }}>LED</option>
                            <option value="Banner" {{ old('media_format') == 'Banner' ? 'selected' : '' }}>Banner</option>
                        </select>

                        @error('media_format')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="row" id="airportBranding">
                    {{-- Airport Name --}}
                    <div class="col-md-4 mb-3">
                        <label>Airport Name <span class="text-danger">*</span></label>
                        <input type="text" name="airport_name" value="{{ old('airport_name') }}"
                            class="form-control @error('airport_name') is-invalid @enderror">
                        @error('airport_name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Zone Type --}}
                    <div class="col-md-4 mb-3">
                        <label>Zone <span class="text-danger">*</span></label>
                        <select name="zone_type" class="form-control @error('zone_type') is-invalid @enderror">
                            <option value="">Select Zone</option>
                            <option value="Arrival" {{ old('zone_type') == 'Arrival' ? 'selected' : '' }}>Arrival</option>
                            <option value="Departure" {{ old('zone_type') == 'Departure' ? 'selected' : '' }}>Departure
                            </option>
                        </select>
                        @error('zone_type')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Media Type --}}
                    <div class="col-md-4 mb-3">
                        <label>Media Type <span class="text-danger">*</span></label>
                        <select name="media_type" class="form-control @error('media_type') is-invalid @enderror">
                            <option value="">Select Media Type</option>
                            <option value="Backlit" {{ old('media_type') == 'Backlit' ? 'selected' : '' }}>Backlit
                            </option>
                            <option value="LED" {{ old('media_type') == 'LED' ? 'selected' : '' }}>LED</option>
                            <option value="Standee" {{ old('media_type') == 'Standee' ? 'selected' : '' }}>Standee
                            </option>
                        </select>
                        @error('media_type')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="row" id="transmitMedia">
                    {{-- Transit Type --}}
                    <div class="col-md-4 mb-3">
                        <label>Transit Type <span class="text-danger">*</span></label>
                        <select name="transit_type" class="form-control @error('transit_type') is-invalid @enderror">
                            <option value="">Select Transit Type</option>
                            <option value="Auto" {{ old('transit_type') == 'Auto' ? 'selected' : '' }}>Auto</option>
                            <option value="Bus" {{ old('transit_type') == 'Bus' ? 'selected' : '' }}>Bus</option>
                            <option value="Cab" {{ old('transit_type') == 'Cab' ? 'selected' : '' }}>Cab</option>
                            <option value="Metro" {{ old('transit_type') == 'Metro' ? 'selected' : '' }}>Metro</option>
                        </select>
                        @error('transit_type')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Branding Type --}}
                    <div class="col-md-4 mb-3">
                        <label>Branding Type <span class="text-danger">*</span></label>
                        <select name="branding_type" class="form-control @error('branding_type') is-invalid @enderror">
                            <option value="">Select Branding Type</option>
                            <option value="Full Wrap" {{ old('branding_type') == 'Full Wrap' ? 'selected' : '' }}>Full
                                Wrap</option>
                            <option value="Partial Wrap" {{ old('branding_type') == 'Partial Wrap' ? 'selected' : '' }}>
                                Partial Wrap</option>
                            <option value="Back Panel" {{ old('branding_type') == 'Back Panel' ? 'selected' : '' }}>Back
                                Panel</option>
                        </select>
                        @error('branding_type')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Vehicle Count --}}
                    <div class="col-md-4 mb-3">
                        <label>Vehicle Count <span class="text-danger">*</span></label>
                        <input type="number" name="vehicle_count" min="1" value="{{ old('vehicle_count') }}"
                            class="form-control @error('vehicle_count') is-invalid @enderror">
                        @error('vehicle_count')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="row" id="officeBranding">
                    {{-- Building Name --}}
                    <div class="col-md-6 mb-3">
                        <label>Building Name <span class="text-danger">*</span></label>
                        <input type="text" name="building_name" value="{{ old('building_name') }}"
                            class="form-control @error('building_name') is-invalid @enderror">
                        @error('building_name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Branding Type --}}
                    <div class="col-md-6 mb-3">
                        <label>Branding Type <span class="text-danger">*</span></label>
                        <select name="wall_length" class="form-control @error('wall_length') is-invalid @enderror">
                            <option value="">Select Branding Type</option>
                            <option value="Wall Wrap" {{ old('wall_length') == 'Wall Wrap' ? 'selected' : '' }}>Wall Wrap
                            </option>
                            <option value="Standee" {{ old('wall_length') == 'Standee' ? 'selected' : '' }}>Standee
                            </option>
                            <option value="LED" {{ old('wall_length') == 'LED' ? 'selected' : '' }}>LED</option>
                        </select>
                        @error('wall_length')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="row">
                    {{-- Hidden for Bus Shelter, which sizes each panel separately
                         in #busShelterSection instead of having one face. --}}
                    <div class="col-md-4 mb-3 dimension-field">
                        <label>Width (ft) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" name="width" id="width" value="{{ old('width') }}"
                            class="form-control @error('width') is-invalid @enderror">
                        @error('width')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-4 mb-3 dimension-field">
                        <label>Height (ft) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" name="height" id="height" value="{{ old('height') }}"
                            class="form-control @error('height') is-invalid @enderror">
                        @error('height')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    {{-- Illumination is shared by more than one category (Hoardings
                         and Bus Shelter), so it is its own toggleable column rather
                         than part of a single category's section — two selects with
                         the same name would both post and fight over the value.
                         It sits in this line so it is never left on one of its own. --}}
                    <div class="col-md-4 mb-3" id="illuminationField">
                        <label>Illumination <span class="text-danger">*</span></label>
                        <select name="illumination_id" id="illumination_id"
                            class="form-control @error('illumination_id') is-invalid @enderror">
                            <option value="">Select</option>
                            @foreach ($illuminations as $ill)
                                <option value="{{ $ill->id }}"
                                    {{ old('illumination_id') == $ill->id ? 'selected' : '' }}>
                                    {{ $ill->illumination_name }}
                                </option>
                            @endforeach
                        </select>
                        @error('illumination_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label>Monthly Price <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" name="price" value="{{ old('price') }}"
                            class="form-control @error('price') is-invalid @enderror">
                        @error('price')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-4 mb-3">
                        <label>Images <small>(image size must be less then 600kb)</small><span
                                class="text-danger">*</span></label>

                        <input type="file" name="images[]" id="images" multiple accept="image/jpeg,image/png,image/webp"
                            class="form-control @error('images') is-invalid @enderror @error('images.*') is-invalid @enderror">
                        <small class="text-muted d-block mt-1">Up to 10 photos. Remove one with × and pick again to replace it.</small>
                        {{-- <small>
                            Upload Images (500×600 px)
                        </small> --}}

                        {{-- TOO MANY FILES --}}
                        @error('images')
                            <div class="invalid-feedback d-block">
                                {{ $message }}
                            </div>
                        @enderror

                        {{-- INDIVIDUAL FILE ERROR --}}
                        @error('images.*')
                            <div class="invalid-feedback d-block">
                                {{ $message }}
                            </div>
                        @enderror

                        <div id="imagePreview" class="d-flex flex-wrap mt-2"
                            style="
                            display: -webkit-inline-box !important;
                            gap: 8px;
                            overflow-x: auto;
                            overflow-y: hidden;
                            width: 100%;
                            max-width: 100%;
                            height: 90px;             
                            padding: 5px;
                            border: 1px dashed #ddd;
                            border-radius: 6px;
                            background: #fafafa;
                        ">
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label>360 Image <small>(image size must be less then 5MB)</small></label>
                        <input type="file" name="panorama_image"
                            class="form-control @error('panorama_image') is-invalid @enderror">

                        @error('panorama_image')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                </div>
                <div class="row" id="wallWrapSection">
                    <div class="col-md-4 mb-3">
                        <label>Area (sq.ft)</label>
                        <input type="text" name="area_auto" id="area_auto" value="{{ old('area_auto') }}"
                            class="form-control @error('area_auto') is-invalid @enderror" readonly>
                        @error('area_auto')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>


                </div>
                <div class="text-end d-flex justify-content-end">
                    <a href="{{ $cancelUrl ?? route('media.list') }}" class="btn btn-secondary mr-2">Cancel</a>
                    <button class="btn btn-success">{{ $submitLabel ?? 'Save Media' }}</button>
                </div>

            </form>
        </div>
    </div>
@endsection

{{-- ================= SCRIPTS ================= --}}
@section('scripts')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    {{-- Select2 for landmark multi-select --}}
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <style>
        /* Make Select2 match the existing Bootstrap form-control dropdowns */
        .select2-container {
            width: 100% !important;
        }
        .select2-container--default .select2-selection--multiple {
            position: relative;
            /* match the height + rounding of the sibling .form-control inputs */
            min-height: calc(1.5em + 0.75rem + 2px);
            border: 1px solid #d9d9d9;
            border-radius: 0.25rem;
            padding: 2px 30px 2px 12px;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 4px;
            background-color: #fff;
        }
        /* placeholder / typed text — same size + vertical centring as the other fields */
        .select2-container--default .select2-selection--multiple .select2-search__field {
            font-size: 1rem;
            height: calc(1.5em + 0.75rem - 2px);
            line-height: calc(1.5em + 0.75rem - 2px);
            margin: 0 !important;
            padding: 0 !important;
        }
        /* native-style dropdown caret on the right */
        .select2-container--default .select2-selection--multiple::after {
            content: "";
            position: absolute;
            right: 14px;
            top: 50%;
            width: 7px;
            height: 7px;
            border: solid #6c757d;
            border-width: 0 2px 2px 0;
            transform: translateY(-70%) rotate(45deg);
            pointer-events: none;
        }
        .select2-container--default .select2-selection--multiple .select2-search--inline .select2-search__field::placeholder {
            color: #6c757d;
        }
        .select2-container--default.select2-container--focus .select2-selection--multiple {
            border-color: #86b7fe;
            box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .15);
            outline: 0;
        }
        /* selected value "chips" — clean rounded pills (label first, × after) */
        .select2-container--default .select2-selection--multiple .select2-selection__choice {
            display: inline-flex !important;
            align-items: center;
            background-color: #f28123 !important;
            border: none !important;
            color: #fff !important;
            border-radius: 16px !important;
            padding: 4px 6px 4px 14px !important;
            margin: 3px 3px !important;
            font-size: 13px !important;
            line-height: 1.5 !important;
            font-weight: 600 !important;
            white-space: nowrap;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .15);
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice__display {
            order: 1;
            padding: 0 !important;
            color: #fff !important;
        }
        /* the × remove button — a clean white cross in a soft circle, AFTER the label */
        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
            order: 2;
            position: static !important;
            /* override select2's absolute positioning that overlaps the text */
            top: auto !important;
            left: auto !important;
            right: auto !important;
            transform: none !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            width: 18px;
            height: 18px;
            margin: 0 0 0 7px !important;
            padding: 0 !important;
            border: none !important;
            border-radius: 50%;
            background: rgba(255, 255, 255, .25) !important;
            color: #fff !important;
            font-size: 13px;
            font-weight: 700;
            line-height: 1;
            cursor: pointer;
            transition: background .15s;
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove span {
            color: #fff !important;
        }
        .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
            background: rgba(255, 255, 255, .45) !important;
            color: #fff !important;
        }
        /* dropdown option highlight in theme colour */
        .select2-container--default .select2-results__option--highlighted[aria-selected] {
            background-color: #f28123;
        }
        .select2-container--default .select2-results__option[aria-selected=true] {
            background-color: #fde3cf;
            color: #b95e16;
            font-weight: 600;
        }
        /* clear ✓ marker so the user can tell what's already selected,
           and that clicking it again will remove it */
        .select2-container--default .select2-results__option[aria-selected=true]::after {
            content: "\2713";
            float: right;
            color: #f28123;
            font-weight: 700;
        }
        .select2-container--default .select2-results__option[aria-selected=true]:hover::after {
            content: "\2715";
            font-size: 12px;
            color: #d96f15;
        }
        .select2-container--default .select2-search--inline .select2-search__field {
            margin-top: 0;
        }
        .select2-container .select2-selection--multiple .select2-selection__rendered {
            padding: 0;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
        }
    </style>
    <script>
        $(function() {
            $('.landmark-select').select2({
                placeholder: 'Select landmarks',
                // no allowClear: its "clear all" × overlapped the dropdown caret;
                // each chip has its own × to deselect individually instead.
                allowClear: false,
                width: '100%'
            });

            /* Location and Vendor are long lists — every area in a city,
               every vendor on the platform — so all get a type-ahead.
               Select2 fires a native change, so the cascade handlers in
               partials/location-script keep working untouched. */
            $('.location-select, select#vendor_id').select2({
                width: '100%',
                placeholder: function () { return $(this).find('option:first').text(); },
                // Always show the search box, however short the list is.
                // Select2 hides it below a threshold by default, which meant
                // Vendor — three active ones today — had no way to type into
                // it while Area did. Same control, same behaviour, and the
                // vendor list only grows.
                minimumResultsForSearch: 0
            });

        });
    </script>

    @include('superadm.mediamanagement.partials.location-script', [
        'selected' => [
            'state'    => old('state_id'),
            'district' => old('district_id'),
            'city'     => old('city_id'),
            'area'     => old('area_id'),
        ],
    ])
    <script>
        $(document).ready(function() {

            // Chosen photos are kept in a list (not replaced on each pick), shown with their size
            // and an × to remove one, so a photo over 600 KB can be swapped without starting again.
            const MAX_FILES = 10, MAX_BYTES = 600 * 1024;
            const input = document.getElementById('images');
            let picked = [];

            function sizeLabel(b) { return b >= 1024 * 1024 ? (b / 1024 / 1024).toFixed(1) + ' MB' : Math.round(b / 1024) + ' KB'; }

            function sync() {
                const dt = new DataTransfer();
                picked.forEach(f => dt.items.add(f));
                input.files = dt.files;                                   // what the form sends
                const box = document.getElementById('imagePreview');
                box.innerHTML = '';
                picked.forEach(function (file, i) {
                    const big = file.size > MAX_BYTES;
                    const tile = document.createElement('div');
                    tile.className = 'pick-tile' + (big ? ' too-big' : '');
                    const img = document.createElement('img');
                    img.alt = file.name;
                    img.src = URL.createObjectURL(file);
                    img.onload = () => URL.revokeObjectURL(img.src);
                    const size = document.createElement('div');
                    size.className = 'pick-size';
                    size.textContent = big ? sizeLabel(file.size) + ' · too large – remove' : sizeLabel(file.size);
                    const x = document.createElement('button');
                    x.type = 'button';
                    x.className = 'pick-remove';
                    x.setAttribute('aria-label', 'Remove ' + file.name);
                    x.innerHTML = '&times;';
                    x.addEventListener('click', function () { picked.splice(i, 1); sync(); });
                    tile.append(img, size, x);
                    box.appendChild(tile);
                });
                // Re-check the field so its message (too large / required) matches what is left.
                if (window.jQuery && $('#mediaForm').data('validator')) $('#images').valid();
            }

            input.addEventListener('change', function () {
                const added = Array.from(this.files).filter(f => f.type.startsWith('image/'));
                added.forEach(function (f) {
                    const dup = picked.some(p => p.name === f.name && p.size === f.size && p.lastModified === f.lastModified);
                    if (!dup && picked.length < MAX_FILES) picked.push(f);
                });
                sync();
            });

        });
    </script>

    <script>
        $(document).ready(function() {

            function hideAllSections() {
                $('#billboardsId, #mallMedia, #airportBranding, #transmitMedia, #officeBranding, #wallWrapSection, #hoardingExtra, #illuminationField, #busShelterSection')
                    .hide();

                // Width/Height are the default for every category, so they come
                // back on unless a category explicitly replaces them.
                $('.dimension-field').show();
            }

            function showSection(category) {
                hideAllSections();
                // $('#radiusSection').hide(); // default hidden
                if (!category) return;

                //  BUS SHELTER — panels instead of one Width x Height
                if (category.includes('bus-shelter')) {
                    $('#illuminationField').show();
                    $('#busShelterSection').show();
                    $('.dimension-field').hide();
                }

                // if (category.includes('hoardings')) $('#billboardsId').show();
                //  HOARDINGS
                if (category.includes('hoardings')) {
                    $('#billboardsId').show();
                    $('#hoardingExtra').show();
                    $('#illuminationField').show();

                }

                //  DIGITAL WALL / WALL PAINTING
                if (category.includes('wall')) {
                    $('#wallWrapSection').show();

                }
                if (category.includes('mall')) $('#mallMedia').show();
                if (category.includes('airport')) $('#airportBranding').show();
                if (category.includes('transit') || category.includes('transmit')) $('#transmitMedia').show();
                if (category.includes('office')) $('#officeBranding').show();
                if (category.includes('wall')) $('#wallWrapSection').show();
            }

            let selectedCategory = $('#category_id').find(':selected').data('category');
            showSection(selectedCategory);

            $('#category_id').on('change', function() {

                let categorySlug = $(this).find(':selected').data('category');

                showSection(categorySlug);

                // Reset media code + highway/landmark if not hoardings
                if (!categorySlug || !categorySlug.includes('hoardings')) {
                    $('#media_code').val('');
                    $('#media_code_hidden').val('');
                    $('#highway_id').val('');
                    $('#landmark_ids').val(null).trigger('change');
                }
            });

            //  FORCE OPEN SECTION IF VALIDATION ERROR EXISTS
            @if ($errors->any())
                showSection(selectedCategory);
            @else
                showSection(selectedCategory);
            @endif
        });
    </script>

    <script>
        $(document).ready(function() {

            function calculateArea() {
                let width = parseFloat($('#width').val()) || 0;
                let height = parseFloat($('#height').val()) || 0;

                if (width > 0 && height > 0) {
                    $('#area_auto').val((width * height).toFixed(2));
                } else {
                    $('#area_auto').val('');
                }
            }

            $('#width, #height').on('input', calculateArea);
            calculateArea();
        });
    </script>
    <script>
        function generateMediaCode() {

            let vendorId = $('#vendor_id').val();
            let stateId = $('#state_id').val();
            let cityId = $('#city_id').val();

            let categorySlug = $('#category_id')
                .find(':selected')
                .data('category');

            // reset
            $('#media_code').val('');
            $('#media_code_hidden').val('');

            // REQUIRED VALUES CHECK
            if (!vendorId || !stateId || !cityId) {
                console.log("Missing values", {
                    vendorId,
                    stateId,
                    cityId
                });
                return;
            }

            // ONLY HOARDINGS
            if (!(categorySlug && categorySlug.includes('hoardings'))) {
                return;
            }

            $.get("{{ $nextCodeUrl ?? route('media.next.code') }}", {
                vendor_id: vendorId,
                state_id: stateId,
                city_id: cityId
            }, function(res) {

                $('#media_code').val(res.media_code);
                $('#media_code_hidden').val(res.media_code);

            }).fail(function(err) {
                console.log("Media code error:", err.responseText);
            });
        }
    </script>
    <script>
        $(document).ready(function() {

            // when vendor changes
            $('#vendor_id').on('change', generateMediaCode);

            // when state / city changes (fired by partials/location-script)
            $(document).on('media:location-changed', generateMediaCode);

        });
    </script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-validate/1.19.5/jquery.validate.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-validate/1.19.5/additional-methods.min.js"></script>
    <script>
        $(document).ready(function() {

            $("#mediaForm").validate({
                ignore: [], // validate hidden fields too (vendor, geo from dropdown)
                errorElement: "label",
                errorClass: "error text-danger",

                highlight: function(element) {
                    // Only input & textarea should turn red
                    if ($(element).is("input") && element.type !== "file" || $(element).is(
                            "textarea")) {
                        $(element).addClass("error");
                    }
                },

                unhighlight: function(element) {
                    $(element).removeClass("error is-invalid");
                },
                rules: {
                    state_id: {
                        required: true
                    },
                    district_id: {
                        required: true
                    },
                    city_id: {
                        required: true
                    },
                    area_id: {
                        required: true
                    },
                    category_id: {
                        required: true
                    },

                    // Not for Bus Shelter: it hides Width/Height and sizes each panel
                    // instead. (ignore: [] checks hidden fields too, so an unconditional
                    // rule here silently blocked the Submit for a shelter.)
                    width: {
                        required: function() {
                            return $('.dimension-field').first().is(':visible');
                        },
                        number: true,
                        min: 0.1
                    },
                    height: {
                        required: function() {
                            return $('.dimension-field').first().is(':visible');
                        },
                        number: true,
                        min: 0.1
                    },

                    latitude: {
                        required: true,
                        number: true,
                        range: [-90, 90]
                    },
                    longitude: {
                        required: true,
                        number: true,
                        range: [-180, 180]
                    },

                    price: {
                        required: true,
                        number: true,
                        min: 1
                    },
                    vendor_id: {
                        required: true
                    },

                    "images[]": {
                        required: true,
                        extension: "jpg|jpeg|png|webp",
                        filesize: 600 * 1024 // ✅ 600KB
                    },
                    panorama_image: {
                        extension: "jpg|jpeg|png|webp",
                        filesize: 5 * 1024 * 1024, // 5MB
                        minfilesize: 1024 // 1KB
                    },
                    // Every category carries a title — it is the site's name on
                    // the website, so it is not tied to the Hoardings section.
                    media_title: {
                        required: true
                    },
                    // HOARDINGS
                    facing: {
                        required: function() {
                            return $('#billboardsId').is(':visible');
                        }
                    },
                    illumination_id: {
                        required: function() {
                            return $('#billboardsId').is(':visible');
                        }
                    },
                    areatype_id: {
                        required: function() {
                            return $('#billboardsId').is(':visible');
                        }
                    },
                    address: {
                        required: function() {
                            return $('#billboardsId').is(':visible');
                        }
                    },

                    // MALL
                    mall_name: {
                        required: function() {
                            return $('#mallMedia').is(':visible');
                        }
                    },
                    media_format: {
                        required: function() {
                            return $('#mallMedia').is(':visible');
                        }
                    },

                    // AIRPORT
                    airport_name: {
                        required: function() {
                            return $('#airportBranding').is(':visible');
                        }
                    },
                    zone_type: {
                        required: function() {
                            return $('#airportBranding').is(':visible');
                        }
                    },
                    media_type: {
                        required: function() {
                            return $('#airportBranding').is(':visible');
                        }
                    },

                    // TRANSIT
                    transit_type: {
                        required: function() {
                            return $('#transmitMedia').is(':visible');
                        }
                    },
                    branding_type: {
                        required: function() {
                            return $('#transmitMedia').is(':visible');
                        }
                    },
                    vehicle_count: {
                        required: function() {
                            return $('#transmitMedia').is(':visible');
                        },
                        number: true,
                        min: 1
                    },

                    // OFFICE BRANDING
                    building_name: {
                        required: function() {
                            return $('#officeBranding').is(':visible');
                        }
                    },
                    wall_length: {
                        required: function() {
                            return $('#officeBranding').is(':visible');
                        }
                    }
                },
                messages: {
                    state_id: "Please select a state",
                    district_id: "Please select a district",
                    city_id: "Please select a city",
                    area_id: "Please select an area",
                    category_id: "Please select a category",
                    vendor_id: "Please select a vendor",

                    "images[]": {
                        required: "Please upload at least 1 image",
                        extension: "Only JPG, JPEG, PNG, WEBP allowed",
                        filesize: "Max image size is 600KB"
                    },
                    panorama_image: {
                        extension: "Only JPG, JPEG, PNG, WEBP allowed",
                        filesize: "Max 360 image size is 5MB",
                        minfilesize: "Minimum size is 1KB"
                    }
                },
                errorClass: "text-danger",
                submitHandler: function(form) {
                    form.submit();
                }
            });


            // Custom size validator
            $.validator.addMethod('filesize', function(value, element, limit) {
                let valid = true;
                $.each($(element)[0].files, function(idx, file) {
                    if (file.size > limit) {
                        valid = false;
                    }
                });
                return valid;
            }, 'File size is too large');

            // The rules above use minfilesize too; without this method jQuery Validate
            // throws on every check and the form posted with no browser-side validation.
            $.validator.addMethod('minfilesize', function(value, element, limit) {
                let valid = true;
                $.each($(element)[0].files, function(idx, file) {
                    if (file.size < limit) {
                        valid = false;
                    }
                });
                return valid;
            }, 'File size is too small');


        });
    </script>
@endsection
