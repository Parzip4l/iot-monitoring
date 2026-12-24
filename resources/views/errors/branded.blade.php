@extends('layouts.master-without-nav')
@section('content')
    <div class="home-center">
        <div class="home-desc-center">
            <div class="container">
                <div class="row justify-content-center">
                    <div class="col-md-8 col-lg-6 col-xl-5">
                        <div class="card" style="border-radius:12px">
                            <div class="card-body text-center px-4 py-5">
                                <img src="{{ URL::asset('logo.png') }}" alt="LRT Jakarta" style="height:52px; max-width:100%">
                                <p class="fw-semibold text-primary mt-5 mb-2">Error @yield('code')</p>
                                <h1 class="mb-3" style="font-size:24px; font-weight:600">@yield('heading')</h1>
                                <p class="mb-4 mx-auto" style="max-width:380px; font-size:15px; line-height:1.6">@yield('text')</p>
                                <a class="btn btn-primary px-4" href="{{ url('/dashboard') }}">Kembali ke dashboard</a>
                            </div>
                        </div>
                        <p class="mt-4 text-center text-white">© {{ date('Y') }} LRT Jakarta Monitoring</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
