@extends('layouts.business')

@section('title', __('messages.skill_assessment_exams') ?? 'Skill Assessment Exams')

@section('content')
    <div class="pagetitle mb-4">
        <h1>{{ __('messages.skill_assessment_exams') ?? 'Skill Assessment Exams' }}</h1>
        <nav>
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('business.dashboard') }}">{{ __('messages.dashboard') }}</a>
                </li>
                <li class="breadcrumb-item">{{ __('messages.skill_assessment') ?? 'Skill Assessment' }}</li>
                <li class="breadcrumb-item active">{{ __('messages.exams') ?? 'Exams' }}</li>
            </ol>
        </nav>
    </div>
    <section class="section">
        <div class="row">
            <div class="col-lg-12">
                @include('partials.messages')
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">{{ __('messages.manage_exams') ?? 'Manage Exams' }}
                            <a href="{{ route('business.skill-assessment.exams.create') }}" class="btn btn-primary"
                                style="float: right;">
                                <i class="bi bi-plus"></i> {{ __('messages.add_exam') ?? 'Add Exam' }}
                            </a>
                        </h5>
                        <div class="row">
                            <div class="col-12">
                                @if ($examTemplates->count() > 0)
                                    <div class="table-responsive">
                                        <table class="table datatable">
                                            <thead>
                                                <tr>
                                                    <th>#</th>
                                                    <th>{{ __('messages.title') ?? 'Title' }}</th>
                                                    <th>{{ __('messages.description') ?? 'Description' }}</th>
                                                    <th>{{ __('messages.duration') ?? 'Duration' }}</th>
                                                    <th>{{ __('messages.passing_percentage') ?? 'Passing %' }}</th>
                                                    <th>{{ __('messages.sections') ?? 'Sections' }}</th>
                                                    <th>{{ __('messages.status') ?? 'Status' }}</th>
                                                    <th>{{ __('messages.action') ?? 'Action' }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($examTemplates as $index => $template)
                                                    <tr>
                                                        <td>{{ $template->order }}</td>
                                                        <td>{{ $template->title }}</td>
                                                        <td>{{ Str::limit($template->description, 50) }}</td>
                                                        <td>
                                                            @if ($template->duration_minutes)
                                                                {{ $template->duration_minutes }} min
                                                            @else
                                                                <span class="text-muted">{{ __('messages.no_limit') }}</span>
                                                            @endif
                                                        </td>
                                                        <td>
                                                            @if ($template->passing_percentage)
                                                                {{ $template->passing_percentage }}%
                                                            @else
                                                                <span class="text-muted">{{ __('messages.na') }}</span>
                                                            @endif
                                                        </td>
                                                        <td>
                                                            <a href="{{ route('business.skill-assessment.sections') }}?exam_template_id={{ $template->id }}"
                                                                class="btn btn-sm btn-info">
                                                                <i class="bi bi-list-ul"></i>
                                                                {{ __('messages.view_sections') ?? 'View Sections' }}
                                                                ({{ $template->sections_count ?? 0 }})
                                                            </a>
                                                            <a href="{{ route('business.skill-assessment.exam-results') }}?exam_template_id={{ $template->id }}"
                                                                class="btn btn-sm btn-outline-primary ms-1"
                                                                title="{{ __('messages.exam_results') ?? 'Exam Results' }}">
                                                                <i class="bi bi-file-earmark-check"></i>
                                                                {{ __('messages.exam_results') ?? 'Results' }}
                                                            </a>
                                                        </td>
                                                        <td>
                                                            <div class="form-check form-switch">
                                                                <input class="form-check-input"
                                                                    onchange="update_status(this)" type="checkbox"
                                                                    {{ $template->is_active ? 'checked' : '' }}
                                                                    value="{{ $template->id }}">
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <a href="{{ route('business.skill-assessment.exams.edit', ['id' => $template->id]) }}"
                                                                style="font-size: 20px; color:#00ACEF !important"
                                                                class="text-primary">
                                                                <i class="bi bi-pencil-fill"></i>
                                                            </a>
                                                            <a href="javascript:void(0);"
                                                                style="font-size: 20px; color:#EE6C4D !important;"
                                                                onclick="return showConfirmToast('{{ route('business.skill-assessment.exams.delete', ['id' => $template->id]) }}')"
                                                                class="text-danger">
                                                                <i class="bi bi-trash-fill"></i>
                                                            </a>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @else
                                    <div class="alert alert-info">
                                        <i class="bi bi-info-circle"></i>
                                        {{ __('messages.no_exams') ?? 'No exams found. Create your first exam to get started.' }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Confirm Modal -->
    <div class="modal fade" id="confirmModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.confirm_delete') ?? 'Confirm Delete' }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    {{ __('messages.confirm_delete_exam') ?? 'Are you sure? All sections and questions in this exam will also be deleted.' }}
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary"
                        data-bs-dismiss="modal">{{ __('messages.cancel') ?? 'Cancel' }}</button>
                    <form method="POST" action="" id="confirm_action_form" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-danger">{{ __('messages.delete') ?? 'Delete' }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('customjs')
    <script type="text/javascript">
        function showConfirmToast(url) {
            $('#confirm_action_form').attr('action', url);
            $('#confirmModal').modal('show');
        }

        function update_status(el) {
            if (el.checked) {
                var status = 1;
            } else {
                var status = 0;
            }
            $.post('{{ route('business.skill-assessment.exams.status') }}', {
                _token: '{{ csrf_token() }}',
                id: el.value,
                status: status
            }, function(data) {
                if (data == 1) {
                    NotifMsg('{{ __('messages.exam_status_updated') }}', 'success', '{{ __('messages.success') }}');
                } else {
                    NotifMsg('{{ __('messages.something_went_wrong') }}', 'danger', '{{ __('messages.danger') }}');
                }
            });
        }
    </script>
@endsection
