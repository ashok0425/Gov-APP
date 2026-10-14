@extends('layout.master')
@section('main-content')

  <div class="card">
    <div class="card-header d-flex justify-content-between bg-dark">
        <div>
            <h5 class="card-title text-white">
                {{ __('Cms info') }}
            </h5>
        </div>

    </div>
    <div class="card-body">
      <div class="container">
        <form
          action="{{ route('cms.update',$cms) }}"
          method="POST"
          enctype="multipart/form-data"
        >
          @csrf
          @method('PATCH')
          <div class="row">
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">{{ __('Meta Title') }}</label>
                <input
                  type="text"
                  name="meta_title"
                  class="form-control"
                  placeholder="{{ __('Meta Title') }}"
                  value="{{ $cms->meta_title }}"
                />
              </div>
            </div>
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">{{ __('Meta Keyword') }}</label>
                <input
                  type="text"
                  name="meta_keyword"
                  class="form-control"
                  placeholder="{{ __('Meta Keyword') }}"
                  value="{{ $cms->meta_keyword }}"
                />
              </div>
            </div>
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">{{ __('Meta Description') }}</label>
                <input
                  type="text"
                  name="meta_description"
                  class="form-control"
                  placeholder="{{ __('Meta Description') }}"
                  value="{{ $cms->meta_description }}"
                />
              </div>
            </div>
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">{{ __('URL') }}</label>
                <input
                  type="url"
                  name="url"
                  class="form-control"
                  placeholder="{{ __('CMS URL') }}"
                  value="{{ $cms->url }}"
                />
              </div>
            </div>
            <div class="mb-3 col-md-6">
              <label class="form-label">{{ __('Logo') }}</label>
              <div class="file-upload-wrapper" data-text="{{ __('Select your file!') }}">
                <input name="logo" type="file" class="file-upload-field" value="" />
              </div>
              <br />
              <img src="{{ getImage($cms->logo) }}" width="70" alt="" />
            </div>

            <div class="mb-3  col-md-6">
              <label class="form-label">{{ __('Favicon') }}</label>
              <div class="file-upload-wrapper" data-text="{{ __('Select your file!') }}">
                <input name="fevicon" type="file" class="file-upload-field" value="" />
              </div>
              <br />
              <img src="{{ getImage($cms->fevicon) }}" width="70" alt="" />
            </div>
            <div class="mb-3 col-md-12">
              <label class="form-label">{{ __('App Header Banner') }}</label>
              <div class="file-upload-wrapper" data-text="{{ __('Select your file!') }}">
                <input name="header_banner" type="file" class="file-upload-field"
                       accept=".jpg,.jpeg,.png,.webp,.gif" />
              </div>
              <small class="text-info d-block">
                {{ __("The strip across the top of the app's Home, Notices and Hello screens. Upload it at 900×150 — it shows centered at half that size. Animated GIF is fine. Leave empty to keep the current one.") }}
              </small>
              <br />
              <img src="{{ $cms->header_banner ? getImage($cms->header_banner) : asset('mobile/img/mainbanner.gif') }}"
                   style="max-width:100%;width:320px" alt="" />
            </div>

            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">{{ __('Address') }}</label>
                <input
                  type="text"
                  name="address"
                  class="form-control"
                  value="{{ $cms->address }}"
                />
              </div>
            </div>

            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">{{ __('Email Address 1') }}</label>
                <input
                  type="email"
                  name="email1"
                  class="form-control"
                  value="{{ $cms->email1 }}"
                />
              </div>
            </div>

            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">{{ __('Phone 1') }}</label>
                <input
                  type="text"
                  name="phone1"
                  class="form-control"
                  value="{{ $cms->phone1 }}"
                />
              </div>
            </div>


            <div class="col-md-6">
                <div class="mb-3">
                  <label class="form-label">{{ __('Email Address 2') }}</label>
                  <input
                    type="email"
                    name="email2"
                    class="form-control"
                    value="{{ $cms->email2 }}"
                  />
                </div>
              </div>

              <div class="col-md-6">
                <div class="mb-3">
                  <label class="form-label">{{ __('Phone 2') }}</label>
                  <input
                    type="text"
                    name="phone2"
                    class="form-control"
                    value="{{ $cms->phone2 }}"
                  />
                </div>
              </div>

            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Facebook</label>
                <input
                  type="text"
                  name="facebook"
                  class="form-control"
                  value="{{ $cms->facebook }}"
                />
              </div>
            </div>

            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Twitter</label>
                <input
                  type="text"
                  name="twitter"
                  class="form-control"
                  value="{{ $cms->twitter }}"
                />
              </div>
            </div>

            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Instagram</label>
                <input
                  type="text"
                  name="instagram"
                  class="form-control"
                  value="{{ $cms->instagram }}"
                />
              </div>
            </div>

            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Linkedin</label>
                <input
                  type="text"
                  name="linkedin"
                  class="form-control"
                  value="{{ $cms->linkedin }}"
                />
              </div>
            </div>

            <div class="col-md-12">
              <div class="mb-3">
                <label class="d-flex align-items-center">
                  <input type="hidden" name="show_palika" value="0">
                  <input type="checkbox" name="show_palika" value="1" style="transform: scale(1.5)"
                    {{ $cms->show_palika ? 'checked' : '' }}>
                  <span class="mx-3">
                    {{ __('Show Palika section in the app') }}
                    <small class="text-info d-block">
                      {{ __("When off, the Palika list is hidden from the mobile app. When on, it appears on the app's Settings screen.") }}
                    </small>
                  </span>
                </label>
              </div>

                            <input type="submit" value="{{ __('Update') }}" class="btn btn-block btn-info" />
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
