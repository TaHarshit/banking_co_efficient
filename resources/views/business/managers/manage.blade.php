@extends('layouts.business')

@section('title', __('messages.bank_managers') ?? 'Bank Managers')

@section('pagewisestyle')
@endsection

@section('pagewisescript')
@endsection

@section('customjs')
    <script>
        function update_status(el) {
            var status = el.checked ? 1 : 0;
            $.post('{{ route('business.managers.status') }}', {
                _token: '{{ csrf_token() }}',
                id: el.value,
                status: status
            }, function(data) {
                if (data && data.status == 1) {
                    NotifMsg('{{ __('messages.manager_status_updated') ?? 'Manager status updated successfully' }}', 'success', '{{ __('messages.success') }}');
                } else {
                    NotifMsg('{{ __('messages.something_went_wrong') }}', 'danger', '{{ __('messages.danger') }}');
                }
            }).fail(function() {
                NotifMsg('{{ __('messages.something_went_wrong') }}', 'danger', '{{ __('messages.danger') }}');
            });
        }

        function openEditModal(manager) {
            $('#edit_manager_form').attr('action', '{{ url('business/managers/update') }}/' + manager.id);
            $('#edit_name').val(manager.name);
            $('#edit_email').val(manager.email);
            $('#edit_phone').val(manager.phone || '');
            $('#edit_department').val(manager.department || '');
            $('#edit_status').val(manager.status);
            $('#editManagerModal').modal('show');
        }

        function showConfirmToast(url) {
            $('#confirm_action_form').attr('action', url);
            $('#confirmModal').modal('show');
        }

        function openAssignModal(managerId, managerName) {
            $('#assign_manager_name').text(managerName);
            $('#assign_manager_form').attr('action', '{{ url('business/managers') }}/' + managerId + '/assignments');
            $('#assign_user_search').val('');
            $('#assign_users_list').html('<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div>{{ __('messages.loading') }}</div>');
            $('#assignUsersModal').modal('show');

            $.get('{{ url('business/managers') }}/' + managerId + '/assignments', function(res) {
                if (!res || !res.success) {
                    $('#assign_users_list').html('<div class="alert alert-danger mb-0">{{ __('messages.failed_to_load_users') }}</div>');
                    return;
                }
                const assignedSet = new Set((res.assigned_ids || []).map(Number));
                if (!res.users || res.users.length === 0) {
                    $('#assign_users_list').html('<div class="text-center py-4 text-muted">{{ __('messages.no_business_users_yet') }}</div>');
                    updateAssignCount();
                    return;
                }
                let html = '';
                res.users.forEach(function(u) {
                    const checked = assignedSet.has(Number(u.id)) ? 'checked' : '';
                    const badge = u.source === 'employee'
                        ? '<span class="badge bg-light text-dark border ms-1">{{ __('messages.employee_badge') }}</span>'
                        : '<span class="badge bg-info text-dark ms-1">{{ __('messages.business_code_user_badge') }}</span>';
                    const dept = u.department ? '<span class="text-muted small ms-2">(' + $('<div>').text(u.department).html() + ')</span>' : '';
                    const searchAttr = $('<div>').text((u.name + ' ' + u.email + ' ' + (u.department || '')).toLowerCase()).html();
                    html += '<label class="list-group-item d-flex align-items-center gap-2 assign-user-row" data-search="' + searchAttr + '" style="cursor:pointer;">'
                        + '<input class="form-check-input assign-user-checkbox mt-0" type="checkbox" name="user_ids[]" value="' + u.id + '" ' + checked + '>'
                        + '<div class="flex-grow-1">'
                        + '<div class="fw-semibold">' + $('<div>').text(u.name).html() + badge + dept + '</div>'
                        + '<small class="text-muted">' + $('<div>').text(u.email).html() + '</small>'
                        + '</div>'
                        + '</label>';
                });
                $('#assign_users_list').html(html);
                updateAssignCount();
            }).fail(function() {
                $('#assign_users_list').html('<div class="alert alert-danger mb-0">{{ __('messages.failed_to_load_users') }}</div>');
            });
        }

        function updateAssignCount() {
            const count = $('.assign-user-checkbox:checked').length;
            $('#assign_selected_count').text(count);
        }

        $(document).on('change', '.assign-user-checkbox', updateAssignCount);
        $(document).on('input', '#assign_user_search', function() {
            const q = $(this).val().trim().toLowerCase();
            $('.assign-user-row').each(function() {
                const hay = $(this).attr('data-search') || '';
                $(this).toggleClass('d-none', q !== '' && hay.indexOf(q) === -1);
            });
        });
        function selectAllVisibleAssignUsers(select) {
            $('.assign-user-row:not(.d-none) .assign-user-checkbox').prop('checked', select);
            updateAssignCount();
        }
    </script>
@endsection

@section('content')
    <div class="pagetitle mb-4">
        <h1>{{ __('messages.bank_managers') ?? 'Bank Managers' }}</h1>
        <nav>
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('business.dashboard') }}">{{ __('messages.dashboard') }}</a></li>
                <li class="breadcrumb-item active">{{ __('messages.bank_managers') ?? 'Bank Managers' }}</li>
            </ol>
        </nav>
    </div>

    <section class="section">
        <div class="row">
            <div class="col-lg-12">
                @include('partials.messages')
                @if ($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
                        <i class="bi bi-exclamation-octagon me-1"></i>
                        <ul class="mb-0 ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                <div class="card">
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-center justify-content-between pt-3 pb-2 gap-2">
                            <div>
                                <h5 class="card-title mb-0 p-0">{{ __('messages.bank_managers') ?? 'Bank Managers' }}</h5>
                                <small class="text-muted">{{ __('messages.bank_managers_desc') ?? 'Managers can log into the business portal to review and evaluate assessment results.' }}</small>
                            </div>
                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addManagerModal">
                                <i class="bi bi-person-plus-fill me-1"></i> {{ __('messages.add_manager') ?? 'Add New Manager' }}
                            </button>
                        </div>

                        <!-- Filter Form -->
                        <form method="GET" action="{{ route('business.managers') }}" class="row g-2 align-items-center mt-2 mb-3">
                            <div class="col-md-5">
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                                    <input type="text" name="search" class="form-control"
                                        placeholder="{{ __('messages.search_manager_placeholder') ?? 'Search by name, email, or department...' }}"
                                        value="{{ request('search') }}">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <select name="department" class="form-select">
                                    <option value="">-- {{ __('messages.all_departments') ?? 'All Departments' }} --</option>
                                    @foreach ($departments as $dept)
                                        <option value="{{ $dept }}" {{ request('department') == $dept ? 'selected' : '' }}>
                                            {{ $dept }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 d-flex gap-2">
                                <button type="submit" class="btn btn-primary w-50">
                                    <i class="bi bi-filter"></i> {{ __('messages.filter') ?? 'Filter' }}
                                </button>
                                <a href="{{ route('business.managers') }}" class="btn btn-outline-secondary w-50">
                                    <i class="bi bi-arrow-counterclockwise"></i> {{ __('messages.reset') }}
                                </a>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="table align-middle table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 50px;">#</th>
                                        <th>{{ __('messages.name') }}</th>
                                        <th>{{ __('messages.email') }}</th>
                                        <th>{{ __('messages.department') }}</th>
                                        <th>{{ __('messages.assigned_employees') ?? 'Assigned Employees' }}</th>
                                        <th>{{ __('messages.phone') ?? 'Phone' }}</th>
                                        <th style="width: 100px;">{{ __('messages.status') }}</th>
                                        <th style="width: 120px;">{{ __('messages.date') ?? 'Created At' }}</th>
                                        <th style="width: 120px; text-align: center;">{{ __('messages.action') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($managers as $key => $val)
                                        <tr>
                                            <td>{{ $managers->firstItem() + $key }}</td>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <div style="width: 34px; height: 34px; background: #e0f2fe; color: #0284c7; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600;">
                                                        {{ strtoupper(substr($val->name, 0, 1)) }}
                                                    </div>
                                                    <div>
                                                        <strong>{{ $val->name }}</strong>
                                                        <span class="badge bg-info text-dark d-block" style="font-size: 10px; width: fit-content;">{{ __('messages.bank_manager') ?? 'Manager' }}</span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>{{ $val->email }}</td>
                                            <td>
                                                @if ($val->department)
                                                    <span class="badge bg-light text-dark border"><i class="bi bi-building me-1"></i>{{ $val->department }}</span>
                                                @else
                                                    <span class="text-muted small"><em>{{ __('messages.na') ?? 'N/A' }}</em></span>
                                                @endif
                                            </td>
                                            <td>
                                                <button type="button"
                                                    class="btn btn-sm {{ ($val->assigned_users_count ?? 0) > 0 ? 'btn-outline-primary' : 'btn-outline-secondary' }}"
                                                    onclick="openAssignModal({{ $val->id }}, {{ json_encode($val->name) }})">
                                                    <i class="bi bi-people me-1"></i>{{ $val->assigned_users_count ?? 0 }}
                                                    {{ __('messages.assigned') ?? 'Assigned' }}
                                                </button>
                                            </td>
                                            <td>{{ $val->phone ?? __('messages.na') }}</td>
                                            <td>
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input"
                                                        onchange="update_status(this)" type="checkbox"
                                                        {{ $val->status == 1 ? 'checked' : '' }}
                                                        value="{{ $val->id }}">
                                                </div>
                                            </td>
                                            <td>
                                                <small class="text-muted">{{ $val->created_at ? $val->created_at->format('M d, Y') : __('messages.na') }}</small>
                                            </td>
                                            <td class="text-center">
                                                <div class="d-inline-flex align-items-center gap-2">
                                                    <form method="POST" action="{{ route('business.managers.send_reset_link', ['id' => $val->id]) }}" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-link p-0 border-0"
                                                            style="font-size: 18px; color: #0d6efd !important;"
                                                            title="{{ __('messages.send_password_reset_link') ?? 'Send Password Reset Link' }}">
                                                            <i class="bi bi-envelope-arrow-up-fill"></i>
                                                        </button>
                                                    </form>
                                                    @if ($val->mfa_enabled_at)
                                                        <form method="POST" action="{{ route('business.managers.reset_mfa', ['id' => $val->id]) }}" class="d-inline">
                                                            @csrf
                                                            <button type="submit" class="btn btn-link p-0 border-0"
                                                                style="font-size: 18px; color: #f59e0b !important;"
                                                                title="{{ __('messages.reset_mfa_button') }}">
                                                                <i class="bi bi-shield-x"></i>
                                                            </button>
                                                        </form>
                                                    @endif
                                                    <a href="javascript:void(0);"
                                                        onclick="openAssignModal({{ $val->id }}, {{ json_encode($val->name) }})"
                                                        style="font-size: 18px; color: #198754 !important;"
                                                        title="{{ __('messages.assign_employees') ?? 'Assign Employees / Users' }}">
                                                        <i class="bi bi-person-lines-fill"></i>
                                                    </a>
                                                    <a href="javascript:void(0);"
                                                        onclick="openEditModal({{ json_encode($val) }})"
                                                        style="font-size: 18px; color: #00ACEF !important;"
                                                        title="{{ __('messages.edit') }}">
                                                        <i class="bi bi-pencil-fill"></i>
                                                    </a>
                                                    <a href="javascript:void(0);"
                                                        onclick="showConfirmToast('{{ route('business.managers.delete', ['id' => $val->id]) }}')"
                                                        style="font-size: 18px; color: #EE6C4D !important;"
                                                        title="{{ __('messages.delete') }}">
                                                        <i class="bi bi-trash-fill"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9" class="text-center py-4 text-muted">
                                                <i class="bi bi-person-x fs-1 d-block mb-2 text-secondary"></i>
                                                {{ __('messages.no_managers_found') ?? 'No bank managers found.' }}
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-end mt-3">
                            {{ $managers->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Modal: Add New Manager -->
    <div class="modal fade" id="addManagerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('business.managers.store') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-person-plus-fill me-2 text-primary"></i>{{ __('messages.add_manager') ?? 'Add New Bank Manager' }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label required">{{ __('messages.name') }} <span class="text-danger">*</span></label>
                            <input type="text" name="name" value="{{ old('name') }}" class="form-control" required placeholder="e.g. John Doe">
                        </div>
                        <div class="mb-3">
                            <label class="form-label required">{{ __('messages.email') }} <span class="text-danger">*</span></label>
                            <input type="email" name="email" value="{{ old('email') }}" class="form-control" required placeholder="manager@bank.com">
                            <small class="text-muted">{{ __('messages.manager_login_email_hint') ?? 'This email will be used to log in at the Business portal.' }}</small>
                        </div>
                        <div class="alert alert-info py-2 small">
                            <i class="bi bi-envelope-check me-1"></i>
                            {{ __('messages.manager_invitation_notice') ?? 'An invitation link will be emailed to the manager so they can set their own password (minimum 12 characters).' }}
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('messages.department') }}</label>
                            <input type="text" name="department" value="{{ old('department') }}" list="departmentList" class="form-control" placeholder="e.g. Commercial Lending, Risk Assessment">
                            <datalist id="departmentList">
                                @foreach ($departments as $dept)
                                    <option value="{{ $dept }}">
                                @endforeach
                            </datalist>
                            <small class="text-muted">{{ __('messages.department_optional_hint') ?? 'Optional label only. Exam visibility is controlled by assigned employees.' }}</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('messages.phone') ?? 'Phone Number' }}</label>
                            <input type="text" name="phone" value="{{ old('phone') }}" class="form-control" placeholder="+1 234 567 890">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('messages.cancel') ?? 'Cancel' }}</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-1"></i>{{ __('messages.save') ?? 'Save Manager' }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Edit Manager -->
    <div class="modal fade" id="editManagerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="edit_manager_form" method="POST" action="">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-pencil-square me-2 text-primary"></i>{{ __('messages.edit_manager') ?? 'Edit Bank Manager' }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label required">{{ __('messages.name') }} <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="edit_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label required">{{ __('messages.email') }} <span class="text-danger">*</span></label>
                            <input type="email" name="email" id="edit_email" class="form-control" required>
                        </div>
                        <div class="alert alert-light border py-2 small">
                            <i class="bi bi-shield-lock me-1 text-primary"></i>
                            {{ __('messages.manager_reset_link_notice') ?? 'Passwords cannot be set by administrators. Use the Send Reset Link button in the table to email a reset link (min. 12 characters).' }}
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('messages.department') }}</label>
                            <input type="text" name="department" id="edit_department" list="departmentListEdit" class="form-control">
                            <datalist id="departmentListEdit">
                                @foreach ($departments as $dept)
                                    <option value="{{ $dept }}">
                                @endforeach
                            </datalist>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('messages.phone') ?? 'Phone Number' }}</label>
                            <input type="text" name="phone" id="edit_phone" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ __('messages.status') }}</label>
                            <select name="status" id="edit_status" class="form-select">
                                <option value="1">{{ __('messages.active') ?? 'Active' }}</option>
                                <option value="0">{{ __('messages.inactive') ?? 'Inactive' }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('messages.cancel') ?? 'Cancel' }}</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>{{ __('messages.save_changes') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Assign Employees / Users -->
    <div class="modal fade" id="assignUsersModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <form id="assign_manager_form" method="POST" action="">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-people-fill me-2 text-primary"></i>
                            {{ __('messages.assign_employees_to') ?? 'Assign Employees / Users to' }}: <span id="assign_manager_name"></span>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-info py-2 small mb-3">
                            <i class="bi bi-info-circle me-1"></i>
                            {{ __('messages.assign_employees_hint') ?? 'Managers can only view exam results for users assigned here. By default, a manager sees nobody.' }}
                        </div>
                        <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-2">
                            <input type="text" id="assign_user_search" class="form-control form-control-sm" style="max-width: 300px;"
                                placeholder="{{ __('messages.search_by_name_email') ?? 'Search by name, email, or department...' }}">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-primary"><span id="assign_selected_count">0</span> {{ __('messages.selected') ?? 'selected' }}</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="selectAllVisibleAssignUsers(true)">{{ __('messages.select_all') ?? 'Select All' }}</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="selectAllVisibleAssignUsers(false)">{{ __('messages.clear') ?? 'Clear' }}</button>
                            </div>
                        </div>
                        <div id="assign_users_list" class="list-group" style="max-height: 360px; overflow-y: auto;"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('messages.cancel') ?? 'Cancel' }}</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>{{ __('messages.save_assignments') ?? 'Save Assignments' }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Confirm Modal -->
    <div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.confirm_delete') ?? 'Confirm Delete' }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center">
                    <i class="bi bi-exclamation-triangle-fill text-danger fs-1 d-block mb-2"></i>
                    <p class="mb-0">{{ __('messages.confirm_delete_manager') ?? 'Are you sure you want to delete this bank manager?' }}</p>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ __('messages.cancel') ?? 'Cancel' }}</button>
                    <form method="POST" action="" id="confirm_action_form" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-danger btn-sm">{{ __('messages.delete') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
