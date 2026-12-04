<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta http-equiv="X-UA-Compatible" content="IE=edge" />
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
        <meta name="description" content="{{ cms('meta_description') }}" />
        <meta name="author" content="Drebba" />
        <meta name="csrf-token" content="{{ csrf_token() }}" />
        {{-- Who is signed in and which office is open: entries saved offline are sent only for these (admin/js/nc-offline.js). --}}
        <meta name="nc-user" content="{{ auth()->id() }}" />
        <meta name="nc-office" content="{{ \App\Models\Office::current()?->id }}" />

        <meta name="keywords" content="{{ cms('meta_keyword') }}" />

        <link rel="shortcut icon" href="{{ cms('fevicon') ? getImage(cms('fevicon')) : asset('mobile/img/thumb-icon.png') }}" />

        {{-- With no site title set, the reference's: "नेपाल कनेक्ट · <the page>" (the page's heading is added by the script below). --}}
        <title>{{ cms('meta_title') ?: (str_starts_with(app()->getLocale(), 'ne') ? 'नेपाल कनेक्ट' : 'Nepal Connect') }}</title>

        {{-- fontawsome --}}
        <link
            rel="stylesheet"
            href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css"
        />
        {{-- custom css --}}
        <link href="{{ asset('admin/css/app.css') }}" rel="stylesheet" />
        {{-- brand palette, after the theme so it wins --}}
        <link href="{{ asset('admin/css/brand.css') }}?v=8" rel="stylesheet" />
        {{-- the accounts screens, and anything else that wants its cards --}}
        <link href="{{ asset('admin/css/accounts.css') }}?v=6" rel="stylesheet" />
        {{-- the business-ledger look: navy sidebar, light page, soft cards --}}
        <link href="{{ asset('admin/css/shell.css') }}?v=13" rel="stylesheet" />
        {{-- phones and tablets: drawer sidebar, smaller type, scrolling tables --}}
        <link href="{{ asset('admin/css/mobile.css') }}?v=1" rel="stylesheet" />
        {{-- The Nepal Connect look for every admin screen. --}}
        <link href="{{ asset('admin/css/nc-skin.css') }}?v=6" rel="stylesheet" />
        {{-- The reference's frame: dark drawer menu, top bar, copyright footer. --}}
        <link href="{{ asset('admin/css/nc-shell.css') }}?v=6" rel="stylesheet" />
        {{-- The shared building blocks: A4 preview, drafts, approval requests, period filter, validation summary. --}}
        <link href="{{ asset('admin/css/nc-shared.css') }}?v=3" rel="stylesheet" />
        {{-- Nepali (BS) date picker, @sajanm/nepali-date-picker; above Bootstrap modals --}}
        <link href="{{ asset('vendor/nepali-datepicker/nepali.datepicker.v5.0.6.min.css') }}" rel="stylesheet" />
        {{-- select2: every dropdown searchable (admin/js/searchable.js) --}}
        <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
        <style>.ndp-container { z-index: 1060; }</style>
        {{-- toastr --}}
        <link
            rel="stylesheet"
            href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css"
        />
        {{-- CKEditor 5 (official npm package, public/vendor/ckeditor5) --}}
        <link href="{{ asset('vendor/ckeditor5/ckeditor5.css') }}?v=48.5.1" rel="stylesheet" />
        @include('partials.clarity')
    </head>

    <style>
    .rotate-180 {
        transform: rotate(180deg);
        transition: transform 0.3s ease;
    }
    /* The menus, not every list on the page — an unscoped rule here stripped
       the bullets out of the editor and anything else that wants a real list. */
    .sidebar ul,
    .navbar ul,
    .submenu {
        list-style: none !important;
    }
        .file-upload-wrapper {
            position: relative;
            width: 100%;
            height: 40px;
            border: 1px solid #b9d2f7;
        }

        .file-upload-wrapper:after {
            content: attr(data-text);
            font-size: 18px;
            position: absolute;
            top: 0;
            left: 0;
            background: #fff;
            padding: 0px 15px;
            display: block;
            width: calc(100% - 40px);
            pointer-events: none;
            z-index: 20;
            height: 10px;
            line-height: 40px;
            color: #999;
            border-radius: 5px 10px 10px 5px;
            font-weight: 300;
        }

        .file-upload-wrapper:before {
            content: '{{ __('Choose file') }}';
            position: absolute;
            top: 0;
            right: 0;
            display: inline-block;
            height: 40px;
            background: var(--ledger-active);
            color: #fff;
            font-weight: 700;
            z-index: 25;
            font-size: 16px;
            line-height: 40px;
            padding: 0 15px;
            text-transform: uppercase;
            pointer-events: none;
            border-radius: 0 5px 5px 0;
        }

        .file-upload-wrapper:hover:before {
            background: var(--brand-blue-dark);
        }

        .file-upload-wrapper input {
            opacity: 0;
            position: absolute;
            top: 0;
            right: 0;
            bottom: 0;
            left: 0;
            z-index: 99;
            height: 20px;
            margin: 0;
            padding: 0;
            display: block;
            cursor: pointer;
            width: 100%;
        }

        table,
        td,
        tr,
        th {
            border: 0.5px solid rgb(209, 208, 208) !important;
            border-collapse: collapse;
        }

        .card {
            border-top: 5px solid var(--ledger-active);
        }

        .card-header {
            padding: 0.3rem 1rem !important;
            border-radius: 0px !important;
        }

        #myTable_length {
            margin-bottom: 1rem !important;
        }

        .dataTables_wrapper select {
            border: 1px solid #aaa;
            border-radius: 3px;
            padding: 0.4rem 3rem !important;
        }
        .dropdown-menu{
            left:-100px!important;
        }
    </style>

    <body class="nc-skin">
        <div class="wrapper">
            {{-- include sidebar --}}
            @include('layout.sidebar')
            {{-- Behind the menu on a phone; a tap closes it (mobile.css). --}}
            <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

            <div class="main">
                {{-- include header --}}

                @include('layout.header')

                <main class="content">
                    {{-- include breadcrum --}}
                    {{-- Dyanmic content --}}
                    @include('layout.breadcrum')
                    <x-errormsg />
                    @yield('main-content')
                    {{-- The reference's "दैनिक कारोबारसँगको जोडाइ" fold under each business screen. --}}
                    @if (Request::is('accounts/pos*', 'accounts/sales*', 'accounts/purchases*', 'accounts/returns*', 'accounts/stock*', 'accounts/products*', 'accounts/units*', 'accounts/parties*') && \App\Models\Office::current())
                        @include('accounts.partials.daily-links')
                    @endif
                </main>
                <footer id="nc-copyright-footer" aria-label="Copyright"><span>&copy; {{ date('Y') }} Yald Moon Group Pvt.Ltd.</span><span>All Rights Reserved. | Nepal Connect</span></footer>
            </div>
        </div>


        <!-- Modal -->
<div class="container">
    <div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="deleteModalTitle">{{ __('Are you sure you want to delete this item?') }}</h5>
            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
          <div class="modal-body">
         <form action="" method="post" id="delete_form" class="text-right">
          @method('DELETE')
          @csrf
            <button type="button" class="btn btn-secondary btn-rounded"  data-dismiss="modal">&nbsp; {{ __('No') }} &nbsp;</button>
            <button  class="btn btn-primary btn-rounded">&nbsp; {{ __('Yes') }} &nbsp;</button>
          </form>
          </div>
        </div>
      </div>
    </div>
  </div>

        <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
        <script src="{{asset('admin/js/app.js')}}"></script>

        <script src="https://cdn.jsdelivr.net/npm/popper.js@1.12.9/dist/umd/popper.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.0.0/dist/js/bootstrap.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
        <script src="{{ asset('vendor/ckeditor5/ckeditor5.umd.js') }}?v=48.5.1"></script>
        <script src="{{ asset('vendor/nepali-datepicker/nepali.datepicker.v5.0.6.min.js') }}"></script>
        <script src="{{ asset('admin/js/bs-date.js') }}?v=1"></script>
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
        <script src="{{ asset('admin/js/searchable.js') }}?v=2"></script>
        {{-- NC, NCPeriod, NCPreview, NCDrafts, the validation summary and the unsaved-work warning (before the pages' own scripts). --}}
        <script src="{{ asset('admin/js/nc-shared.js') }}?v=1"></script>
        {{-- Works without internet: saved pages, saves kept and sent later (public/sw.js). --}}
        <script src="{{ asset('admin/js/nc-offline.js') }}?v=1"></script>
        @stack('scripts')
        {{-- The Nepal Connect page structure: date under the title, the "+ new" bar, the records bar. --}}
        <script src="{{ asset('admin/js/nc-skin.js') }}?v=5"></script>
        @if (! cms('meta_title'))
        <script>
            /* The tab's name: "नेपाल कनेक्ट · <page heading>", as the reference's. */
            (function () {
                var h = document.querySelector('main.content h1');
                var name = h && h.textContent.trim();
                if (name && document.title.indexOf('·') < 0) document.title = document.title + ' · ' + name;
            })();
        </script>
        @endif
        {{-- A popup form that came back with errors opens again. --}}
        @if (old('_modal'))
        <script>jQuery(function () { jQuery('#' + @json(old('_modal'))).modal('show'); });</script>
        @endif

        <script>
      /* CKEditor 5 — full toolbar. Applies to any <textarea id="summernote*">. */
      document.addEventListener('DOMContentLoaded', function () {
          if (typeof CKEDITOR === 'undefined') {
              return;
          }

          var C = CKEDITOR;
          var plugins = [
              C.Essentials, C.Paragraph, C.Heading, C.Alignment, C.Autoformat, C.AutoLink,
              C.Bold, C.Italic, C.Underline, C.Strikethrough, C.Subscript, C.Superscript, C.Code,
              C.Link, C.List, C.Indent, C.IndentBlock, C.RemoveFormat,
              C.FontSize, C.FontColor, C.FontBackgroundColor, C.Highlight,
              C.HorizontalLine, C.PageBreak, C.BlockQuote, C.CodeBlock, C.HtmlEmbed,
              C.Image, C.ImageCaption, C.ImageStyle, C.ImageToolbar, C.ImageResize,
              C.ImageTextAlternative, C.ImageUpload, C.ImageInsert, C.AutoImage, C.LinkImage,
              C.SimpleUploadAdapter,
              C.Table, C.TableToolbar, C.TableProperties, C.TableCellProperties,
              C.TableCaption, C.TableColumnResize,
              C.MediaEmbed, C.PasteFromOffice, C.TextTransformation,
              C.SourceEditing, C.GeneralHtmlSupport, C.FindAndReplace, C.WordCount
          ];

          var tokenTag = document.querySelector('meta[name="csrf-token"]');
          var token = tokenTag ? tokenTag.content : '';

          document.querySelectorAll('[id^="summernote"]').forEach(function (el) {
              // A `required` textarea that CKEditor hides blocks form submission
              // in Chrome ("invalid form control is not focusable"), so drop it.
              var wasRequired = el.required;
              el.required = false;

              C.ClassicEditor.create(el, {
                  licenseKey: 'GPL',
                  plugins: plugins,
                  toolbar: {
                      items: [
                          'heading', 'fontSize', '|', 'alignment', 'bold', 'italic', 'underline',
                          'strikethrough', 'link', 'bulletedList', 'numberedList', '|',
                          'outdent', 'indent', 'removeFormat', 'fontBackgroundColor', 'fontColor',
                          'highlight', 'horizontalLine', '|', 'insertImage', 'blockQuote',
                          'insertTable', 'mediaEmbed', 'undo', 'redo', '-',
                          'subscript', 'superscript', 'pageBreak', 'htmlEmbed', 'code',
                          'codeBlock', 'sourceEditing', 'findAndReplace'
                      ],
                      shouldNotGroupWhenFull: true
                  },
                  fontSize: {
                      options: ['default', 10, 12, 14, 16, 18, 20, 22, 24, 28, 32, 36, 48],
                      supportAllValues: true
                  },
                  image: {
                      toolbar: [
                          'imageTextAlternative', 'toggleImageCaption', 'imageStyle:inline',
                          'imageStyle:block', 'imageStyle:side', 'linkImage'
                      ]
                  },
                  table: {
                      contentToolbar: [
                          'tableColumn', 'tableRow', 'mergeTableCells', 'tableCellProperties',
                          'tableProperties'
                      ]
                  },
                  simpleUpload: {
                      uploadUrl: '{{ route('summernote.upload') }}',
                      withCredentials: true,
                      headers: {
                          'X-CSRF-TOKEN': token
                      }
                  }
              }).then(function (editor) {
                  editor.editing.view.change(function (writer) {
                      writer.setStyle('min-height', '300px', editor.editing.view.document.getRoot());
                  });

                  // Keep the textarea in sync so server-side validation still sees content.
                  editor.model.document.on('change:data', function () {
                      el.value = editor.getData();
                  });

                  if (wasRequired) {
                      var form = el.form;
                      if (form) {
                          form.addEventListener('submit', function (e) {
                              el.value = editor.getData();
                              if (!el.value.trim()) {
                                  e.preventDefault();
                                  alert(@json(__('Please fill in the description.')));
                              }
                          });
                      }
                  }
              }).catch(function (error) {
                  console.error('CKEditor failed to initialise', error);
              });
          });
      });



            @if (Session::has('message')) //toatser
                var type = "{{ Session::get('alert-type', 'info') }}"
                switch (type) {
                    case 'info':
                        toastr.info("{{ Session::get('message') }}");
                        break;
                    case 'success':
                        toastr.success("{{ Session::get('message') }}");
                        break;
                    case 'warning':
                        toastr.warning("{{ Session::get('message') }}");
                        break;
                    case 'error':
                        toastr.error("{{ Session::get('message') }}");
                        break;
                }
            @endif
        </script>

<script>
    let delete_rows = document.querySelectorAll('.delete_btn');
    let form = document.querySelector('#delete_form');
    let deleteModal = new bootstrap.Modal(document.getElementById('deleteModal')); // Initialize Bootstrap modal

    delete_rows.forEach(function (ele) {
       ele.addEventListener('click', function (e) {
            e.preventDefault();
            let url = ele.href;
            form.setAttribute('action', url);
            deleteModal.show(); // Show modal
       });
    });
</script>



<script>
    document.addEventListener("DOMContentLoaded", function () {
    const fileInputs = document.querySelectorAll('.file-upload-field');

    fileInputs.forEach((fileInput,index) => {
        fileInput.addEventListener('change', function (event) {
        const file = event.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function (e) {
                let previewImage = document.querySelector('.file-preview');

                // If preview image does not exist, create it
                if (!previewImage) {
                    previewImage = document.createElement('img');
                    previewImage.classList.add('file-preview'+index, 'img-fluid', 'mt-2');
                    previewImage.style.width = "100px";
                    fileInput.parentNode.insertAdjacentElement("afterend", previewImage);
                }

                previewImage.src = e.target.result;
            };
            reader.readAsDataURL(file);
        }
    });
    });

});

</script>



<script>
    document.querySelectorAll('[data-toggle]').forEach(function(toggleBtn) {
        toggleBtn.addEventListener('click', function () {
            const targetId = this.getAttribute('data-toggle');
            const dropdown = document.getElementById(targetId);
            if(dropdown){

            if (dropdown.classList.contains('d-none')) {
                dropdown.classList.remove('d-none');
                dropdown.classList.add('d-block');
                this.querySelector('.toggle-icon')?.classList.add('rotate-180');
            } else {
                dropdown.classList.remove('d-block');
                dropdown.classList.add('d-none');
                this.querySelector('.toggle-icon')?.classList.remove('rotate-180');
            }
        }
        });
    });
</script>


<script>
    /* A row with no picture shows no picture. An img with nothing behind it —
       never uploaded, or a file that has since gone — takes itself off the
       page instead of leaving the browser's broken-image mark. */
    (function () {
        function drop(img) {
            if (img && img.tagName === 'IMG') img.remove();
        }

        window.addEventListener('error', function (event) {
            drop(event.target);
        }, true);

        document.addEventListener('DOMContentLoaded', function () {
            // A hidden <img> with no picture yet is a placeholder a page fills in (the member photo): kept.
            document.querySelectorAll('img').forEach(function (img) {
                if (!img.getAttribute('src') && !img.hidden) drop(img);
            });
        });
    })();
</script>


<script>
    /* Phones: the menu is a drawer. Tapping the backdrop or a link closes it,
       and any table not already in a scroll box gets one. */
    (function () {
        var mobile = window.matchMedia('(max-width: 991.98px)');
        var sidebar = document.getElementById('sidebar');
        var backdrop = document.getElementById('sidebarBackdrop');

        function close() {
            if (sidebar && mobile.matches) sidebar.classList.remove('collapsed');
        }

        /* The menu button. The theme's app.js only wires it when the sidebar
           carries js-simplebar, which the Nepal Connect drawer does not. */
        document.querySelectorAll('.sidebar-toggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!sidebar) return;
                var open = sidebar.classList.toggle('collapsed');
                btn.setAttribute('aria-expanded', mobile.matches ? String(open) : String(!open));
                window.dispatchEvent(new Event('resize'));
            });
        });

        if (backdrop) backdrop.addEventListener('click', close);
        if (sidebar) {
            sidebar.addEventListener('click', function (e) {
                if (e.target.closest('#ncCloseMenu')) return close();
                /* A group opens or closes on its own; several may be open, as in the reference. */
                var group = e.target.closest('.nc-group');
                if (group) {
                    var opening = group.getAttribute('aria-expanded') !== 'true';
                    group.setAttribute('aria-expanded', opening ? 'true' : 'false');
                    document.getElementById(group.getAttribute('aria-controls')).hidden = !opening;
                    return;
                }
                var link = e.target.closest('a[href]');
                if (link && link.getAttribute('href') !== '#') close();
            });
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') close();
        });

        document.addEventListener('DOMContentLoaded', function () {
            // The older search bars had no hint.
            document.querySelectorAll('main.content input[type=search]:not([placeholder])').forEach(function (i) { i.placeholder = @json(__('Search...')); });
            document.querySelectorAll('main.content table').forEach(function (table) {
                if (table.closest('.table-responsive, .lg-wrap, .m-table-scroll, .dataTables_wrapper, .acc-lines, .ck')) return;
                var box = document.createElement('div');
                box.className = 'm-table-scroll';
                table.parentNode.insertBefore(box, table);
                box.appendChild(table);
            });
        });
    })();
</script>

        @include('partials.password-toggle')
        <script src="{{ asset('admin/js/no-autofill.js') }}?v=1"></script>
    </body>
</html>
