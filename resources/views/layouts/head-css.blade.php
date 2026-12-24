
@yield('css')
<!-- Bootstrap Css -->
<link href="{{ URL::asset('build/css/bootstrap.min.css') }}" id="bootstrap-style" rel="stylesheet" type="text/css" />
<!-- Icons Css -->
<link href="{{ URL::asset('build/css/icons.min.css') }}" rel="stylesheet" type="text/css" />
<!-- App Css-->
<link href="{{ URL::asset('build/css/app.min.css') }}" id="app-style" rel="stylesheet" type="text/css" />
<!-- Latar semua halaman: merah logo yang dilembutkan dengan ornamen jalur rute -->
<style>
    :root { --latar-merah: rgba(237, 32, 38, .65); }
    body, body[data-layout-size=boxed] { background: #f8f6f3; }
    body[data-layout-size=boxed] #layout-wrapper { background: none; box-shadow: none; }

    .page-title-box { background: url({{ asset('images/rute-header.svg') }}) right center / auto 100% no-repeat, linear-gradient(var(--latar-merah), var(--latar-merah)), #fff; }
    body.authentication-bg { background: url({{ asset('images/rute-latar.svg') }}) center / cover no-repeat, linear-gradient(var(--latar-merah), var(--latar-merah)), #fff; height: auto; min-height: 100vh; }
    .authentication-bg .home-center { min-height: 100vh; }

    .page-title-box, .page-title-box h4, .page-title-box .breadcrumb-item, .page-title-box .breadcrumb-item a, .page-title-box .breadcrumb-item::before, .page-title-box .breadcrumb-item.active { color: #3a0a0c !important; }
    .page-title-box h4, .page-title-box .breadcrumb-item.active { font-weight: 600; }
    .authentication-bg .text-white { color: #3a0a0c !important; }

    .main-content .card { border: 1px solid #e5e7eb; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); }
    .main-content .card-header { background-color: #fff; border-bottom: 1px solid #e5e7eb; }
    .authentication-bg .card { border: 0; border-radius: 14px; box-shadow: none; }
    .main-content .footer { background: #fff; border-top: 1px solid #e5e7eb; }
    /* Di layar kecil garis rute menabrak tulisan judul */
    @media (max-width: 767.98px) { .page-title-box { background: linear-gradient(var(--latar-merah), var(--latar-merah)), #fff; } }
    @media print { body, body[data-layout-size=boxed] { background: #fff !important; } }
</style>
