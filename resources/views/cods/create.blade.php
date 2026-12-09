@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')

@php
    $editing = isset($cod) && $cod !== null;
    $imageConfig = (array) config('cod.images', []);
    $imageMaxMo = (int) (((int) ($imageConfig['max_upload_bytes'] ?? 20 * 1024 * 1024)) / 1048576);
    $siteOptions = $sites->mapWithKeys(fn ($site) => [$site->id => $site->displayName()])->all();
    $departmentOptions = $departments->mapWithKeys(fn ($department) => [$department->id => $department->displayName()])->all();
    $selectedType = old('cod_type_id', $cod->cod_type_id ?? null);
    $selectedSite = old('site_id', $cod->site_id ?? null);
    $selectedLocation = old('location_id', $cod->location_id ?? null);
    $hseInformed = old('hse_informed', $editing ? (string) (int) $cod->hse_informed : null);
    $isOther = $selectedSite !== null && (string) $selectedSite === (string) $otherSiteId;
    $pageTitle = $editing
        ? __('cod.edit_form', ['number' => $cod->number])
        : ($isAnonymous ? __('cod.anonymous_new') : __('cod.new'));
@endphp

@section('title', $pageTitle)

@section('content')
    <div class="hse-form-page @guest hse-form-page--guest @endguest">
        <header class="hse-form-page__header">
            <h1 class="hse-page-title">
                @if ($isAnonymous)<i class="bi bi-incognito" aria-hidden="true"></i>@endif
                {{ $pageTitle }}
            </h1>
            <p class="hse-page-subtitle mb-0">{{ __('cod.form.intro') }}</p>
        </header>

        @guest
            <x-flash />
        @endguest

        @if ($isAnonymous)
            <div class="alert alert-warning d-flex gap-2 align-items-start" role="note">
                <i class="bi bi-shield-lock mt-1" aria-hidden="true"></i>
                <div>
                    {{ __('cod.form.anonymous_notice') }}
                    @auth
                        <a class="d-block mt-1" href="{{ route('cods.create') }}">{{ __('cod.form.report_identified') }}</a>
                    @endauth
                </div>
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger" role="alert" tabindex="-1" data-error-summary>
                <p class="hse-alert-title">
                    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    {{ __('ui.flash.error') }}
                </p>
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ $editing ? route('cods.update', $cod) : route('cods.store') }}" enctype="multipart/form-data" novalidate
            data-submit-once data-cod-form
            data-other-site="{{ $otherSiteId }}"
            data-max-photos="{{ $maxPhotos }}"
            data-max-photo-bytes="{{ (int) ($imageConfig['max_upload_bytes'] ?? 20 * 1024 * 1024) }}"
            data-image-resize-over-bytes="{{ (int) ($imageConfig['resize_if_over_bytes'] ?? 2 * 1024 * 1024) }}"
            data-image-target-bytes="{{ (int) ($imageConfig['target_bytes'] ?? 300 * 1024) }}"
            data-image-max-long-side="{{ (int) ($imageConfig['max_long_side'] ?? 1600) }}"
            data-image-min-long-side="{{ (int) ($imageConfig['min_long_side'] ?? 800) }}"
            data-image-min-short-side="{{ (int) ($imageConfig['min_short_side'] ?? 600) }}"
            data-image-quality="{{ (int) ($imageConfig['quality'] ?? 80) }}"
            data-image-quality-step="{{ (int) ($imageConfig['quality_step'] ?? 5) }}"
            data-image-min-quality="{{ (int) ($imageConfig['min_quality'] ?? 70) }}"
            data-msg-too-many="{{ __('cod.form.photos_too_many', ['max' => $maxPhotos]) }}"
            data-msg-too-big="{{ __('cod.form.photos_too_big', ['size' => $imageMaxMo]) }}"
            data-msg-selected="{{ __('cod.form.photos_selected', ['count' => ':count']) }}"
            data-msg-remove="{{ __('cod.form.photos_remove') }}"
            data-msg-placeholder="{{ __('cod.form.select_placeholder') }}"
            data-msg-site-first="{{ __('cod.form.select_site_first') }}"
            data-msg-processing="{{ __('cod.form.photos_processing') }}"
            data-msg-process-failed="{{ __('cod.form.photos_process_failed') }}"
            data-msg-photo-invalid="{{ __('cod.messages.photo_invalid') }}">
            @csrf
            @if ($editing)
                @method('put')
            @endif
            @if ($isAnonymous)
                <input type="hidden" name="anonymous" value="1">
            @endif

            <section class="hse-card mb-3" aria-labelledby="section-card">
                <h2 class="hse-card__title" id="section-card">{{ __('cod.form.section_card') }}</h2>

                <fieldset class="mb-3">
                    <legend class="form-label">{{ __('cod.fields.type') }} <span class="hse-required" aria-hidden="true">*</span></legend>
                    <div class="hse-choice-grid">
                        @foreach ($types as $type)
                            <div class="hse-choice">
                                <input class="hse-choice__input" type="radio" name="cod_type_id" id="type-{{ $type->id }}" value="{{ $type->id }}"
                                    @checked((string) $selectedType === (string) $type->id) required
                                    @error('cod_type_id') aria-describedby="type-error" @enderror>
                                <label class="hse-choice__label" for="type-{{ $type->id }}">{{ $type->displayName() }}</label>
                            </div>
                        @endforeach
                    </div>
                    @error('cod_type_id')
                        <div id="type-error" class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </fieldset>

                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <x-form.input name="observed_date" type="date" :label="__('cod.fields.observed_date')"
                            :value="$defaults['observed_date']" :required="true" />
                    </div>
                    <div class="col-6 col-md-3">
                        <x-form.input name="observed_time" type="time" :label="__('cod.fields.observed_time')"
                            :value="$defaults['observed_time']" :required="true" />
                    </div>
                    <div class="col-12 col-md-3">
                        <x-form.select name="site_id" :label="__('cod.fields.site')" :options="$siteOptions"
                            :selected="$selectedSite" :placeholder="__('cod.form.select_placeholder')" :required="true" data-site-select />
                    </div>
                    <div class="col-12 col-md-3" data-location-select-wrapper @if ($isOther) hidden @endif>
                        <div class="mb-3">
                            <x-form.label for="field-location_id" :required="true">{{ __('cod.fields.location') }}</x-form.label>
                            <select name="location_id" id="field-location_id" data-location-select
                                data-selected="{{ $selectedLocation }}"
                                data-locations='@json($locationsBySite)'
                                @error('location_id') aria-describedby="field-location_id-error" @enderror
                                class="form-select @error('location_id') is-invalid @enderror" aria-required="true">
                                <option value="">{{ $selectedSite ? __('cod.form.select_placeholder') : __('cod.form.select_site_first') }}</option>
                                @if ($selectedSite && isset($locationsBySite[$selectedSite]))
                                    @foreach ($locationsBySite[$selectedSite] as $location)
                                        <option value="{{ $location['id'] }}" @selected((string) $selectedLocation === (string) $location['id'])>{{ $location['label'] }}</option>
                                    @endforeach
                                @endif
                            </select>
                            @error('location_id')
                                <div id="field-location_id-error" class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-12 col-md-3" data-location-text-wrapper @if (! $isOther) hidden @endif>
                        <x-form.input name="location_free_text" :label="__('cod.fields.location_free_text')" maxlength="150" :required="true"
                            :value="$editing ? $cod->location_free_text : null" />
                    </div>
                </div>
            </section>

            <section class="hse-card mb-3" aria-labelledby="section-observation">
                <h2 class="hse-card__title" id="section-observation">{{ __('cod.form.section_observation') }}</h2>

                <x-form.textarea name="observation" :label="__('cod.fields.observation')" :maxlength="$maxLength" :required="true" rows="4"
                    :value="$editing ? $cod->observation : null" />

                <x-form.textarea name="immediate_corrective_actions" :label="__('cod.fields.immediate_corrective_actions')" :maxlength="$maxLength" rows="3"
                    :value="$editing ? $cod->immediate_corrective_actions : null" />

                <fieldset class="mb-3">
                    <legend class="form-label">{{ __('cod.fields.hse_informed') }} <span class="hse-required" aria-hidden="true">*</span></legend>
                    <div class="d-flex gap-4">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="hse_informed" id="hse-informed-yes" value="1" @checked($hseInformed === '1') required>
                            <label class="form-check-label" for="hse-informed-yes">{{ __('ui.common.yes') }}</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="hse_informed" id="hse-informed-no" value="0" @checked($hseInformed === '0')>
                            <label class="form-check-label" for="hse-informed-no">{{ __('ui.common.no') }}</label>
                        </div>
                    </div>
                    @error('hse_informed')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </fieldset>

                <x-form.textarea name="improvement_proposal" :label="__('cod.fields.improvement_proposal')" :maxlength="$maxLength" rows="3"
                    :value="$editing ? $cod->improvement_proposal : null" />
            </section>

            @unless ($isAnonymous)
                <section class="hse-card mb-3" aria-labelledby="section-observer">
                    <h2 class="hse-card__title" id="section-observer">{{ __('cod.form.section_observer') }}</h2>
                    <div class="row g-3">
                        <div class="col-12 col-md-5">
                            <x-form.input name="observer_name" :label="__('cod.fields.observer_name')" :value="$defaults['observer_name']"
                                maxlength="150" autocomplete="name" :required="true" />
                        </div>
                        <div class="col-12 col-md-3">
                            <x-form.select name="observer_department_id" :label="__('cod.fields.observer_department')" :options="$departmentOptions"
                                :selected="$defaults['observer_department_id']" :placeholder="__('cod.form.select_placeholder')" :required="true" />
                        </div>
                        <div class="col-12 col-md-4">
                            <x-form.input name="observer_service" :label="__('cod.fields.observer_service')" :value="$defaults['observer_service']" maxlength="150" />
                        </div>
                    </div>
                </section>
            @endunless

            @unless ($editing)
                <section class="hse-card mb-3" aria-labelledby="section-photos">
                    <h2 class="hse-card__title" id="section-photos">{{ __('cod.form.section_photos') }}</h2>
                    <p class="form-label mb-2" id="label-photos">{{ __('cod.fields.photos') }} <span class="text-body-secondary">({{ __('ui.common.optional') }})</span></p>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <input class="visually-hidden @if ($errors->has('photos') || $errors->has('photos.*')) is-invalid @endif" type="file" id="field-photos" name="photos[]"
                            accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.heic,.heif" multiple
                            aria-describedby="field-photos-help field-photos-status" data-photo-input>
                        <button type="button" class="btn btn-hse-outline" data-photo-trigger aria-controls="field-photos">
                            <i class="bi bi-images" aria-hidden="true"></i> {{ __('cod.form.photos_add', ['max' => $maxPhotos]) }}
                        </button>
                        <span class="small text-body-secondary" data-photo-counter></span>
                    </div>
                    <div id="field-photos-help" class="form-text">{{ __('cod.form.photos_help', ['max' => $maxPhotos, 'size' => $imageMaxMo]) }}</div>
                    <div id="field-photos-status" class="form-text" aria-live="polite" data-photo-status></div>
                    @foreach (array_merge($errors->get('photos'), ...array_values($errors->get('photos.*'))) as $message)
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @endforeach
                    <div class="hse-photo-previews" data-photo-previews></div>
                </section>
            @endunless

            @if ($isAnonymous)
                <section class="hse-card mb-3" aria-labelledby="section-check">
                    <h2 class="hse-card__title" id="section-check">{{ __('cod.form.section_check') }}</h2>
                    <div class="row">
                        <div class="col-12 col-sm-6 col-md-4">
                            <x-form.input name="captcha" :label="__('cod.form.captcha_label', ['question' => $captchaQuestion])"
                                :help="__('cod.form.captcha_help')" inputmode="numeric" autocomplete="off" maxlength="3" :required="true" value="" />
                        </div>
                    </div>
                    {{-- Honeypot: hidden from people and assistive technology, tempting for bots. --}}
                    <div class="hse-hp" aria-hidden="true">
                        <label for="field-website">{{ __('cod.form.honeypot') }}</label>
                        <input type="text" name="website" id="field-website" tabindex="-1" autocomplete="off" value="">
                    </div>
                </section>
            @endif

            <div class="hse-form-actions">
                <button type="submit" class="btn btn-hse btn-lg">
                    <span class="btn-label"><i class="bi {{ $editing ? 'bi-check2-circle' : 'bi-send' }}" aria-hidden="true"></i> {{ $editing ? __('ui.common.save') : __('cod.form.submit') }}</span>
                    <span class="spinner-border spinner-border-sm ms-2 d-none" aria-hidden="true"></span>
                </button>
                <a class="btn btn-hse-outline btn-lg" href="{{ $editing ? route('cods.show', $cod) : (auth()->check() ? route('home') : route('login')) }}">{{ __('ui.common.cancel') }}</a>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var form = document.querySelector('[data-cod-form]');
            if (!form) { return; }

            var siteSelect = form.querySelector('[data-site-select]');
            var locationSelect = form.querySelector('[data-location-select]');
            var selectWrapper = form.querySelector('[data-location-select-wrapper]');
            var textWrapper = form.querySelector('[data-location-text-wrapper]');
            var locations = JSON.parse(locationSelect.dataset.locations || '{}');

            function option(value, label) {
                var element = document.createElement('option');
                element.value = value;
                element.textContent = label;
                return element;
            }

            function syncLocations(keepSelection) {
                var site = siteSelect.value;
                var isOther = site !== '' && site === form.dataset.otherSite;
                var selected = keepSelection ? locationSelect.dataset.selected : '';

                selectWrapper.hidden = isOther;
                textWrapper.hidden = !isOther;

                locationSelect.replaceChildren(option('', site ? form.dataset.msgPlaceholder : form.dataset.msgSiteFirst));
                (locations[site] || []).forEach(function (location) {
                    var element = option(String(location.id), location.label);
                    element.selected = String(location.id) === String(selected);
                    locationSelect.appendChild(element);
                });
                locationSelect.disabled = !site || isOther;
            }

            siteSelect.addEventListener('change', function () { syncLocations(false); });
            syncLocations(true);

            var input = form.querySelector('[data-photo-input]');
            var status = form.querySelector('[data-photo-status]');
            var previews = form.querySelector('[data-photo-previews]');
            var trigger = form.querySelector('[data-photo-trigger]');
            var counter = form.querySelector('[data-photo-counter]');
            var selected = [];
            var urls = [];
            var processing = false;
            var pendingSubmit = false;

            if (!input || !status || !previews) { return; }

            // Merging picked files needs a writable FileList. When the browser
            // cannot build one, each pick replaces the list so the previews keep
            // matching what the form will post.
            var canMerge = typeof window.DataTransfer === 'function';

            if (trigger) {
                trigger.addEventListener('click', function () { input.click(); });
            }

            function setStatus(text, isError) {
                status.textContent = text || '';
                status.classList.toggle('text-danger', Boolean(isError));
                input.classList.toggle('is-invalid', Boolean(isError));
            }

            // The merged selection must be written back to the file input,
            // otherwise the form would post only the files picked last.
            function syncInput() {
                if (!canMerge) { return; }

                try {
                    var transfer = new DataTransfer();
                    selected.forEach(function (file) { transfer.items.add(file); });
                    input.files = transfer.files;
                } catch (error) {
                    // No writable FileList: fall back to one pick per submission.
                    canMerge = false;
                }
            }

            function refreshStatus() {
                setStatus(selected.length ? form.dataset.msgSelected.replace(':count', selected.length) : '', false);
            }

            function render() {
                var max = parseInt(form.dataset.maxPhotos, 10);

                urls.forEach(function (url) { URL.revokeObjectURL(url); });
                urls = [];
                previews.replaceChildren();

                if (counter) {
                    counter.textContent = selected.length ? '(' + selected.length + '/' + max + ')' : '';
                }

                selected.forEach(function (file, index) {
                    var item = document.createElement('figure');
                    item.className = 'hse-photo-previews__figure';

                    var thumb = document.createElement('div');
                    thumb.className = 'hse-photo-previews__thumb';

                    var url = URL.createObjectURL(file);
                    urls.push(url);

                    var image = document.createElement('img');
                    image.src = url;
                    image.alt = '';
                    image.className = 'hse-photo-previews__item';
                    image.addEventListener('error', function () { image.hidden = true; });

                    var remove = document.createElement('button');
                    remove.type = 'button';
                    remove.className = 'hse-photo-previews__remove';
                    remove.title = form.dataset.msgRemove;
                    remove.setAttribute('aria-label', form.dataset.msgRemove + ' : ' + file.name);
                    remove.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
                    remove.addEventListener('click', function () {
                        selected.splice(index, 1);
                        syncInput();
                        refreshStatus();
                        render();
                    });

                    var caption = document.createElement('figcaption');
                    caption.className = 'hse-photo-previews__caption';

                    var tick = document.createElement('i');
                    tick.className = 'bi bi-check-circle-fill hse-photo-previews__tick';
                    tick.setAttribute('aria-hidden', 'true');

                    var name = document.createElement('span');
                    name.className = 'hse-photo-previews__name';
                    name.textContent = file.name + ' (' + Math.round(file.size / 1024) + ' Ko)';
                    name.title = file.name;

                    caption.appendChild(tick);
                    caption.appendChild(name);

                    thumb.appendChild(image);
                    thumb.appendChild(remove);
                    item.appendChild(thumb);
                    item.appendChild(caption);
                    previews.appendChild(item);
                });
            }

            // Client-side compression runs before upload (slow Wi-Fi friendly);
            // the server re-validates and re-processes as a fallback. A file
            // that cannot be processed is kept as-is instead of being dropped.
            form.addEventListener('submit', function (event) {
                if (processing) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    pendingSubmit = true;
                }
            }, true);

            function acceptedPhoto(file) {
                var type = (file.type || '').toLowerCase();
                if (['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'].indexOf(type) >= 0) { return true; }
                return /\.(heic|heif)$/i.test(file.name || '');
            }

            function loadBitmap(file) {
                if (window.createImageBitmap) {
                    return createImageBitmap(file, { imageOrientation: 'from-image' })
                        .catch(function () { return createImageBitmap(file); });
                }
                return new Promise(function (resolve, reject) {
                    var url = URL.createObjectURL(file);
                    var image = new Image();
                    image.onload = function () { URL.revokeObjectURL(url); resolve(image); };
                    image.onerror = function () { URL.revokeObjectURL(url); reject(new Error('decode')); };
                    image.src = url;
                });
            }

            function targetSize(width, height, bytes) {
                var maxLong = parseInt(form.dataset.imageMaxLongSide, 10) || 1600;
                var resizeOver = parseInt(form.dataset.imageResizeOverBytes, 10) || 2097152;
                var minLong = parseInt(form.dataset.imageMinLongSide, 10) || 800;
                var minShort = parseInt(form.dataset.imageMinShortSide, 10) || 600;
                var long = Math.max(width, height);

                if (long <= maxLong && bytes <= resizeOver) { return [width, height, false]; }

                var scale = maxLong / long;
                var floor = width >= height
                    ? Math.max(minLong / width, minShort / height)
                    : Math.max(minShort / width, minLong / height);
                scale = Math.max(scale, Math.min(1, floor));

                return [Math.max(1, Math.round(width * scale)), Math.max(1, Math.round(height * scale)), true];
            }

            function canvasBlob(canvas, type, quality) {
                return new Promise(function (resolve) {
                    canvas.toBlob(function (blob) { resolve(blob); }, type, quality);
                });
            }

            function hasTransparency(canvas) {
                try {
                    var ctx = canvas.getContext('2d');
                    var data = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
                    var step = Math.max(1, Math.floor(Math.max(canvas.width, canvas.height) / 200));
                    for (var y = 0; y < canvas.height; y += step) {
                        for (var x = 0; x < canvas.width; x += step) {
                            if (data[((y * canvas.width) + x) * 4 + 3] < 255) { return true; }
                        }
                    }
                } catch (error) { /* fall through: no transparency detected */ }
                return false;
            }

            async function processPhoto(file) {
                var bitmap = await loadBitmap(file);
                var size = targetSize(bitmap.width, bitmap.height, file.size);
                var canvas = document.createElement('canvas');
                canvas.width = size[0];
                canvas.height = size[1];
                canvas.getContext('2d').drawImage(bitmap, 0, 0, size[0], size[1]);
                if (bitmap.close) { bitmap.close(); }

                var type = (file.type || '').toLowerCase();
                var keepPng = (type === 'image/png' || type === 'image/webp') && hasTransparency(canvas);
                var outCanvas = canvas;
                var outType = 'image/jpeg';
                var extension = 'jpg';

                if (keepPng) {
                    outType = 'image/png';
                    extension = 'png';
                } else {
                    var flat = document.createElement('canvas');
                    flat.width = size[0];
                    flat.height = size[1];
                    var flatCtx = flat.getContext('2d');
                    flatCtx.fillStyle = '#ffffff';
                    flatCtx.fillRect(0, 0, size[0], size[1]);
                    flatCtx.drawImage(canvas, 0, 0);
                    outCanvas = flat;
                }

                var blob = null;
                if (keepPng) {
                    blob = await canvasBlob(outCanvas, 'image/png', undefined);
                } else {
                    var target = parseInt(form.dataset.imageTargetBytes, 10) || 307200;
                    var quality = (parseInt(form.dataset.imageQuality, 10) || 80) / 100;
                    var step = (parseInt(form.dataset.imageQualityStep, 10) || 5) / 100;
                    var minQuality = (parseInt(form.dataset.imageMinQuality, 10) || 70) / 100;
                    while (true) {
                        blob = await canvasBlob(outCanvas, 'image/jpeg', quality);
                        if (!blob || blob.size <= target || quality <= minQuality) { break; }
                        quality = Math.max(minQuality, quality - step);
                    }
                }

                if (!blob) { throw new Error('encode'); }

                var resized = size[2];
                if (!resized && !keepPng && (type === 'image/jpeg' || type === 'image/webp') && blob.size >= file.size) {
                    return file;
                }

                var base = (file.name || 'photo').replace(/\.[^.]+$/, '');
                return new File([blob], base + '.' + extension, { type: outType, lastModified: file.lastModified });
            }

            input.addEventListener('change', function () {
                var max = parseInt(form.dataset.maxPhotos, 10);
                var maxBytes = parseInt(form.dataset.maxPhotoBytes, 10);
                var incoming = Array.prototype.slice.call(input.files || []);
                var problem = '';
                var accepted = [];

                // Unsupported browsers replace the previous pick (see canMerge).
                if (!canMerge) { selected = []; }

                incoming.forEach(function (file) {
                    var duplicate = selected.some(function (kept) {
                        return kept.name === file.name
                            && kept.size === file.size
                            && kept.lastModified === file.lastModified;
                    });

                    if (duplicate) { return; }

                    if (!acceptedPhoto(file)) {
                        problem = form.dataset.msgPhotoInvalid;
                        return;
                    }

                    if (file.size > maxBytes) {
                        problem = form.dataset.msgTooBig;
                        return;
                    }

                    if (selected.length + accepted.length >= max) {
                        problem = form.dataset.msgTooMany;
                        return;
                    }

                    accepted.push(file);
                });

                // Reset the picker so re-selecting the same file still fires.
                input.value = '';

                if (!accepted.length) {
                    syncInput();
                    render();
                    if (problem) { setStatus(problem, true); } else { refreshStatus(); }
                    return;
                }

                processing = true;
                var failed = false;
                var queue = Promise.resolve();

                accepted.forEach(function (file, index) {
                    queue = queue.then(function () {
                        setStatus(form.dataset.msgProcessing + ' ' + (index + 1) + '/' + accepted.length);
                        return processPhoto(file).then(function (done) {
                            selected.push(done);
                            syncInput();
                            render();
                        }).catch(function () {
                            failed = true;
                            selected.push(file);
                            syncInput();
                            render();
                        });
                    });
                });

                queue.then(function () {
                    processing = false;
                    if (failed) {
                        setStatus(form.dataset.msgProcessFailed, true);
                    } else if (problem) {
                        setStatus(problem, true);
                    } else {
                        refreshStatus();
                    }
                    if (pendingSubmit) {
                        pendingSubmit = false;
                        form.requestSubmit();
                    }
                });
            });
        })();
    </script>
@endpush
