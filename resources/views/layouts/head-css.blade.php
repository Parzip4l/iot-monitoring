
@yield('css')
<!-- Bootstrap Css -->
<link href="{{ URL::asset('build/css/bootstrap.min.css') }}" id="bootstrap-style" rel="stylesheet" type="text/css" />
<!-- Icons Css -->
<link href="{{ URL::asset('build/css/icons.min.css') }}" rel="stylesheet" type="text/css" />
<!-- App Css-->
<link href="{{ URL::asset('build/css/app.min.css') }}" id="app-style" rel="stylesheet" type="text/css" />
<!-- Latar semua halaman: putih dengan kotak-kotak halus -->
<style>
    body, body[data-layout-size=boxed], body.authentication-bg {
        background-color: #fff;
        background-image: linear-gradient(#eef0f4 1px, transparent 1px), linear-gradient(90deg, #eef0f4 1px, transparent 1px);
        background-size: 32px 32px;
        background-position: center top;
    }
    body.authentication-bg { height: auto; min-height: 100vh; }
    .authentication-bg .home-center { min-height: 100vh; }
    .authentication-bg .text-white { color: #6b7280 !important; }
    body[data-layout-size=boxed] #layout-wrapper { background: none; box-shadow: none; }
    .main-content .card-header { background-color: #fff; border-bottom: 1px solid #e5e7eb; }
    .page-title-box { background: none; color: #6b7280; }
    .page-title-box h4 { color: #1f2937; font-weight: 600; }
    .page-title-box .breadcrumb-item, .page-title-box .breadcrumb-item a, .page-title-box .breadcrumb-item::before { color: #6b7280 !important; }
    .page-title-box .breadcrumb-item.active { color: #E76325 !important; }
    /* Di atas latar putih, kartu butuh garis tepi supaya tetap terbaca sebagai kartu */
    .main-content .card, .authentication-bg .card { border: 1px solid #e5e7eb; box-shadow: 0 1px 3px rgba(16, 24, 40, .06); }
    .main-content .footer { background: #fff; border-top: 1px solid #e5e7eb; }
    @media print { body, body[data-layout-size=boxed] { background: #fff !important; } }
</style>
