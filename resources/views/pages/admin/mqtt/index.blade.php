    @extends('layouts.master')
    @section('title', 'MQTT Management')
    @section('css')
        <!-- DataTables -->
        <link href="{{ URL::asset('build/libs/datatables.net-bs4/css/dataTables.bootstrap4.min.css') }}" rel="stylesheet" type="text/css" />
        <link href="{{ URL::asset('build/libs/datatables.net-buttons-bs4/css/buttons.bootstrap4.min.css') }}" rel="stylesheet" type="text/css" />

        <!-- Responsive datatable examples -->
        <link href="{{ URL::asset('build/libs/datatables.net-responsive-bs4/css/responsive.bootstrap4.min.css') }}" rel="stylesheet"
            type="text/css" />
        <link href="{{ URL::asset('build/libs/sweetalert2/sweetalert2.min.css') }}" rel="stylesheet" type="text/css" />
    @endsection
    @section('content')
    <x-breadcrub pagetitle="LRTJ" subtitle="Administration" title="Mqtt Setting"  />

    <div class="container-fluid">
        <div class="page-content-wrapper">
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">MQTT List</h5>
                </div>
                <div class="card-body table-responsive">
                    <table id="datatable-buttons" class="table table-striped table-bordered dt-responsive nowrap"
                                    style="border-collapse: collapse; border-spacing: 0; width: 100%;">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Topic</th>
                                <th>Device</th>
                                <th>Interval (detik)</th>
                                <th width="120">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($mqtt as $i => $mq)
                                <tr>
                                    <td>{{ $i+1 }}</td>
                                    <td>{{ $mq->topic }}
                                        @if($mq->device?->topic && $mq->device->topic !== $mq->topic)
                                            <small class="d-block text-warning">Topik perangkat berbeda ({{ $mq->device->topic }})</small>
                                        @endif
                                    </td>
                                    <td>{{ $mq->device?->name ?? '-' }} [{{ $mq->device_id }}]
                                        <small class="d-block">{{ $mq->device?->serial_number }}</small>
                                    </td>

                                    <td data-order="{{ $mq->interval }}">{{ $mq->interval }}
                                        @if($mq->interval >= config('iot.online_window_minutes') * 60)
                                            <small class="d-block text-warning">Interval mencapai batas offline {{ config('iot.online_window_minutes') }} menit atau lebih</small>
                                        @endif
                                    </td>
                                    <td>
                                        <!-- Edit Button -->
                                        <a href="{{ route('mqtt.edit', $mq->id) }}" class="btn btn-sm btn-warning">
                                            <i class="bi bi-pencil-square"></i> Edit
                                        </a>

                                        <!-- Delete Form -->
                                        <button type="button" class="btn btn-sm btn-danger btn-delete" data-id="{{ $mq->id }}">
                                            <i class="bi bi-trash"></i> Delete
                                        </button>

                                        <!-- Hidden Form -->
                                        <form id="delete-form-{{ $mq->id }}" action="{{ route('mqtt.destroy', $mq->id) }}" method="POST" class="d-none">
                                            @csrf
                                            @method('DELETE')
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            @if($mqtt->isEmpty())
                                <tr><td colspan="4" class="text-center">No settings found.</td></tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @endsection
    @section('scripts')
        <!-- Required datatable js -->
        <script src="{{ URL::asset('build/libs/datatables.net/js/jquery.dataTables.min.js') }}"></script>
        <script src="{{ URL::asset('build/libs/datatables.net-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
        <!-- Buttons examples -->
        <script src="{{ URL::asset('build/libs/datatables.net-buttons/js/dataTables.buttons.min.js') }}"></script>
        <script src="{{ URL::asset('build/libs/datatables.net-buttons-bs4/js/buttons.bootstrap4.min.js') }}"></script>
        <script src="{{ URL::asset('build/libs/jszip/jszip.min.js') }}"></script>
        <script src="{{ URL::asset('build/libs/pdfmake/build/pdfmake.min.js') }}"></script>
        <script src="{{ URL::asset('build/libs/pdfmake/build/vfs_fonts.js') }}"></script>
        <script src="{{ URL::asset('build/libs/datatables.net-buttons/js/buttons.html5.min.js') }}"></script>
        <script src="{{ URL::asset('build/libs/datatables.net-buttons/js/buttons.print.min.js') }}"></script>
        <script src="{{ URL::asset('build/libs/datatables.net-buttons/js/buttons.colVis.min.js') }}"></script>
        <!-- Responsive examples -->
        <script src="{{ URL::asset('build/libs/datatables.net-responsive/js/dataTables.responsive.min.js') }}"></script>
        <script src="{{ URL::asset('build/libs/datatables.net-responsive-bs4/js/responsive.bootstrap4.min.js') }}"></script>

        <!-- Datatable init js -->
        <script src="{{ URL::asset('build/js/pages/datatables.init.js') }}"></script>
        <script src="{{ URL::asset('build/libs/sweetalert2/sweetalert2.min.js') }}"></script>
        <script>
            document.addEventListener("DOMContentLoaded", function () {
                const deleteButtons = document.querySelectorAll('.btn-delete');
                
                deleteButtons.forEach(button => {
                    button.addEventListener('click', function () {
                        let roleId = this.getAttribute('data-id');

                        Swal.fire({
                            title: 'Are you sure?',
                            text: "This role will be permanently deleted!",
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#d33',
                            cancelButtonColor: '#3085d6',
                            confirmButtonText: 'Yes, delete it!',
                            cancelButtonText: 'Cancel'
                        }).then((result) => {
                            if (result.isConfirmed) {
                                document.getElementById(`delete-form-${roleId}`).submit();
                            }
                        })
                    });
                });
            });
        </script>

    @endsection

