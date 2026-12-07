@php($active = 'audit-log')
@extends('admin.layouts.master')

@section('title', 'Audit Log')


@push('styles')
<style>
        /* Date range input */
        #daterange-filter {
            color: #f6eeee !important;
        }

        /* Calendar dates */
        .daterangepicker .calendar-table td {
            color: #000 !important;
        }

        /* Calendar day names + month */
        .daterangepicker .calendar-table th {
            color: #000 !important;
        }

        /* Dates from previous/next month */
        .daterangepicker .calendar-table td.off {
            color: #000 !important;
        }

        /* Preset ranges: Today, Yesterday, Last 7 Days, etc. */
        .daterangepicker .ranges li {
            color: #000 !important;
        }

        /* Preset range hover */
        .daterangepicker .ranges li:hover {
            color: #000 !important;
        }

        /* Active preset */
        .daterangepicker .ranges li.active {
            color: #fff !important;
        }

        /* Selected calendar dates */
        .daterangepicker td.active,
        .daterangepicker td.active:hover {
            color: #fff !important;
        }

        /* Dates inside selected range */
        .daterangepicker td.in-range {
            color: #000 !important;
        }

        /* Apply / Cancel buttons */
        .daterangepicker .drp-buttons button {
            color: #000 !important;
        }

        .daterangepicker .drp-buttons .applyBtn {
            color: #fff !important;
        }
    </style>
@endpush

@section('content')
    <div class="card overflow-hidden">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h2 class="h6 m-0">Audit Log</h2>
        </div>

        <div class="card-body card-bg-secondary ">
            <div class="d-flex align-items-center justify-content-start gap-3 mb-2">
                <div class="form-group">
                    <label for="tenant" class="form-label small">API Client</label>
                    <select class="form-select form-select-sm @error('tenant') is-invalid @enderror" id="tenant"
                            name="tenant">
                        <option value="">All</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" @selected(old('tenant') === $client->id)>{{ $client->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="log_action" class="form-label small">Operation</label>
                    <select class="form-select form-select-sm @error('log_action') is-invalid @enderror" id="log_action"
                            name="log_action">
                        <option value="">All</option>
                        @foreach ($actions as $action)
                            <option value="{{ $action }}" @selected(old('log_action') === $action)>{{ $action }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="log_actor" class="form-label small">Actor</label>
                    <select class="form-select form-select-sm @error('log_actor') is-invalid @enderror" id="log_actor"
                            name="log_actor">
                        <option value="">All</option>
                        @foreach ($actors as $k => $actor)
                            <option value="{{ $k }}" @selected(old('log_actor') === $k)>{{ $actor }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="log_module" class="form-label small">Module</label>
                    <select class="form-select form-select-sm @error('log_module') is-invalid @enderror" id="log_module"
                            name="log_module">
                        <option value="">All</option>
                        @foreach ($moduleOptions as $key => $moduleOption)
                            <option value="{{ $moduleOption }}" @selected(old('log_module') === $moduleOption)>{{ $key }}</option>
                        @endforeach
                    </select>
                </div>

                <div class='form-group d-flex bg-secondary p-2 rounded-3 gap-2'>
                    <div class="form-group">
                        <label for="date_type" class="form-label small">Date Type</label>
                        <select class="form-select form-select-sm readonly @error('date_type') is-invalid @enderror" id="date_type"
                                name="date_type">
                            <option value="created_at" @selected(old('date_type') === 'created_at')>Created At</option>
                        </select>
                    </div>
                    <div class="bootstrap-timepicker">
                        <div class="form-group">
                            <label for="start_date" class="form-label small">Start Date</label>
                            <div class="input-group input-group-sm date" id='startdatetimepicker' data-target-input="nearest">
                                <input type="date"
                                    class="form-control"
                                    data-inputmask-alias="datetime" data-inputmask-inputformat="dd/mm/yyyy"
                                    data-mask name="start_date" id="start_date" data-target="#startdatetimepicker" value="{{old('start_date')}}" required>
                            </div>
                        </div>
                    </div>
                    <div class="bootstrap-timepicker">
                        <div class="form-group">
                            <label for="end_date" class="form-label small">End Date</label>
                            <div class="input-group input-group-sm date" id='enddatetimepicker' data-target-input="nearest">
                                <input type="date"
                                    class="form-control "
                                    data-inputmask-alias="datetime" data-inputmask-inputformat="dd/mm/yyyy"
                                    data-mask name="end_date" id="end_date" data-target="#enddatetimepicker" value="{{old('end_date')}}" required>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- <div class="form-group">
                    <label for="daterange-filter" class="form-label small">Date Range</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="fa-solid fa-calendar"></i></span>
                        <input type="text" class="form-control" id="daterange-filter" name="daterange"
                               autocomplete="off" placeholder="Select date range">
                    </div>
                    <input type="hidden" name="start_date" id="start_date" value="{{ old('start_date') }}">
                    <input type="hidden" name="end_date" id="end_date" value="{{ old('end_date') }}">
                </div> --}}
            </div>
            <div class="alert alert-danger filter-err d-none" role="alert"></div>
            <div class="d-flex align-items-center justify-content-start gap-3 mb-2">
                <button class="btn btn-sm btn-primary mb-4 log-filter-btn">
                    <i class="fa-solid fa-sliders me-1"></i> Filter
                </button>
                <button class="btn btn-sm btn-danger mb-4 text-white clear-log-filter-btn">
                    <i class="fa-solid fa-close me-1"></i> Reset Filter
                </button>
            </div>


            <div class="table-responsive"><table id="audit-log-table" class="table table-hover table-responsive w-100">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>API Client</th>
                        <th>Actor</th>
                        <th>Module</th>
                        <th>Operation</th>
                        <th>Metadata</th>
                        <th>Remarks</th>
                        <th>Created At</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table></div>

        </div>
    </div>

    <div class="modal fade" id="auditLogMetadataModal" tabindex="-1" role="dialog" aria-labelledby="auditLogMetadataModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
            <div class="modal-content">
                <div class="modal-header bg-navy">
                    <h5 class="modal-title" id="auditLogMetadataModalLabel">Audit Log Metadata</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <pre class="mb-0"><code id="logMetadataContent" class="text-break"></code></pre>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="auditLogViewModal" tabindex="-1" role="dialog" aria-labelledby="auditLogViewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
            <div class="modal-content">
                <div class="modal-header bg-navy">
                    <h5 class="modal-title" id="auditLogViewModalLabel">Audit Log Detail</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div><p>Text</p></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endsection


@section('script')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        $('#audit-log-table').DataTable({
            processing: true,
            serverSide: true,
            stateSave: true,
            paging: true,
            lengthChange: true,
            lengthMenu: [10, 25, 50, 100],
            pageLength: 25,
            searching: true,

            ordering: true,
            order: [[1, 'desc']],
            info: true,
            dom: 'Bfrtip',
            autoWidth: false,
            ajax: {
                url: "{{ route('admin.audit-log.datatable') }}",
                type: "GET",
                data: function(d){
                    d.tenant = $('#tenant').val();
                    d.log_action = $('#log_action').val();
                    d.log_actor = $('#log_actor').val();
                    d.log_module = $('#log_module').val();
                    d.date_type = $('#date_type').val();
                    d.start_date = $('#start_date').val();
                    d.end_date = $('#end_date').val();
				},
            },
            layout: {
                topStart: 'buttons',
                topEnd: 'search',
                bottomStart: ['pageLength', 'info'],
                bottomEnd: 'paging',
            },
            buttons: [{
                        extend: 'print',
                        exportOptions: {
                            columns: ':visible'
                        }
                    },
                    {
                        extend: 'excel',
                        footer: true,
                        exportOptions: {
                            columns: ':visible'
                        }
                    },
                    {
                        extend: 'csv',
                        footer: true,
                        exportOptions: {
                            columns: ':visible'
                        }
                    },
                    'colvis',
                ],
            columnDefs: [
                { orderable: true, targets: [8] },
            ],
            columns: [
                { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
                { data: 'client', name: 'client', orderable: true, searchable: true },
                { data: 'actor', name: 'actor', orderable: true, searchable: true },
                { data: 'targetable_type', name: 'targetable_type', orderable: true, searchable: true },
                { data: 'operation', name: 'operation', orderable: false, searchable: true },
                { data: 'metadata', name: 'metadata', orderable: false, searchable: false },
                { data: 'remarks', name: 'remarks', orderable: true, searchable: true },
                { data: 'created_at', name: 'created_at', orderable: true, searchable: false },
                { data: 'action', name: 'action', orderable: false, searchable: false },
            ],
        });

        $('table#audit-log-table').css('font-size', '14px');

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, function (c) {
                return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c];
            });
        }

        function formatTargetable(targetable) {
            if (!targetable) {
                return '-';
            }

            try {
                const parsed = typeof targetable === 'string' ? JSON.parse(targetable) : targetable;
                return '<pre class="mb-0" style="white-space: pre-wrap;">' +
                    escapeHtml(JSON.stringify(parsed, null, 2)) +
                    '</pre>';
            } catch (e) {
                return escapeHtml(String(targetable));
            }
        }

        function buildDetailHtml(evt) {
            var rows = [
                ['API Client', escapeHtml(evt?.internal_api_client?.name ?? '-')],
                ['Operated By', escapeHtml(evt?.actor_user?.name ?? '-')],
                ['Operation', escapeHtml(evt?.action ?? '-')],
                ['Module', escapeHtml(evt?.targetable_type?.replace('App\\Domain\\Webhooks\\', '') ?? '-')],
                ['Module Details', formatTargetable(evt?.targetable) ?? '-']
            ];

            return '<table class="table table-sm mb-0"><tbody>' +
                rows.map(function (r) {
                    return '<tr><th style="width:35%">' + escapeHtml(r[0]) +
                        '</th><td>' + r[1] + '</td></tr>';
                }).join('') +
                '</tbody></table>';
        }

        $(document).on('click', '.audit-log-metadata-btn', function () {
            var raw = $(this).attr('data-log-metadata');
            var $target = $('#logMetadataContent');

            if (!$target.length) {
                return;
            }

            try {
                $target.text(JSON.stringify(JSON.parse(raw), null, 2));
            } catch (err) {
                $target.text(raw || '');
            }
        });

        $('#auditLogViewModal').on('show.bs.modal', function (event) {
            var button = $(event.relatedTarget)
            var id     = button.data('id');
            var $body  = $(this).find('.modal-body');

            $body.html('<div class="text-center py-4"><div class="spinner-border" role="status"></div></div>');

            $.ajax({
                url: "{{ url('admin/audit-log') }}/" + id,
                type: 'GET',
                dataType: 'json',
                headers: {
                    'Accept': 'application/json'
                },
                success: function (response) {
                    $body.html(buildDetailHtml(response.log));
                },
                error: function () {
                    $body.html('<div class="alert alert-danger mb-0">Unable to load event details.</div>');
                }
            });
        });

        $(document).on('click', '.log-filter-btn', function (e) {

            var startDate = $('#start_date').val();
            var endDate = $('#end_date').val();

            $('.filter-err').addClass('d-none').html('');

            if (startDate && endDate && endDate < startDate) {
                $('.filter-err')
                    .html('End date must be greater than or equal to start date')
                    .removeClass('d-none');
                return;
            }

            $('#audit-log-table').DataTable().ajax.reload();
            e.preventDefault();
        });

        $(document).on('click', '.clear-log-filter-btn', function (e) {
            $('#tenant').val('');
            $('#log_action').val('');
            $('#log_actor').val('');
            $('#log_module').val('');
            $('#start_date').val('');
            $('#end_date').val('');
            $('#daterange-filter').val('');
            $('#audit-log-table').DataTable().ajax.reload();

            e.preventDefault();
        });

        var drpConfig = {
            opens: 'right',
            startDate: moment().startOf('month'),
            endDate: moment().endOf('month'),
            minDate: '01/01/2013',
            maxDate: '12/31/' + new Date().getFullYear(),
            dateLimit: {
                days: 365
            },
            showDropdowns: false,
            showWeekNumbers: true,
            timePicker: false,
            timePickerIncrement: 1,
            timePicker12Hour: true,
            ranges: {
                'Today': [moment(), moment()],
                'Yesterday': [moment().subtract('days', 1), moment().subtract('days', 1)],
                'Last 7 Days': [moment().subtract('days', 6), moment()],
                'Last 30 Days': [moment().subtract('days', 29), moment()],
                'This Month': [moment().startOf('month'), moment().endOf('month')],
                'Last Month': [moment().subtract('month', 1).startOf('month'), moment().subtract('month', 1).endOf('month')]
            },
            buttonClasses: ['btn btn-sm'],
            applyClass: ' blue',
            cancelClass: 'default',
            format: 'MM/DD/YYYY',
            separator: ' to ',
            locale: {
                applyLabel: 'Apply',
                fromLabel: 'From',
                toLabel: 'To',
                customRangeLabel: 'Custom Range',
                daysOfWeek: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
                monthNames: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
                firstDay: 1
            }
        };

        function applyDateRange(start, end) {
            $('#start_date').val(start.format('YYYY-MM-DD'));
            $('#end_date').val(end.format('YYYY-MM-DD'));
            $('#daterange-filter').val(start.format('MMMM D, YYYY') + ' - ' + end.format('MMMM D, YYYY'));
        }

        $('#daterange-filter').daterangepicker(drpConfig, function(start, end) {
            applyDateRange(start, end);
        });

        // Seed the visible input + hidden fields with the picker's default range (this month).
        applyDateRange(drpConfig.startDate, drpConfig.endDate);
    });
</script>
@endsection