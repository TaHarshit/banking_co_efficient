@extends('layouts.business')

@section('title', __('messages.view_exam_result') ?? 'View Exam Result')

@section('pagewisestyle')
    <style>
        .question-card {
            margin-bottom: 1.5rem;
        }

        .answer-box {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 0.5rem;
            margin-top: 0.5rem;
        }

        .correct-option {
            color: #198754;
            font-weight: bold;
        }

        .selected-option {
            background-color: #e7f1ff;
            border-left: 3px solid #0d6efd;
            padding-left: 0.5rem;
        }

        .open-text-answer {
            background: #fff3cd;
            padding: 1rem;
            border-radius: 0.5rem;
        }

        .score-input {
            width: 80px;
        }
    </style>
@endsection

@section('customjs')
    <script>
        function scoreAnswer(answerId) {
            var score = document.getElementById('score_' + answerId).value;
            $.post('{{ route('business.skill-assessment.exam-results.score') }}', {
                _token: '{{ csrf_token() }}',
                answer_id: answerId,
                score: score
            }, function(data) {
                if (data.success) {
                    NotifMsg('{{ __('messages.score_updated_successfully') }}', 'success', '{{ __('messages.success') }}');
                    // Update totals
                    document.getElementById('total_score').textContent = data.exam.total_score;
                    document.getElementById('percentage').textContent = parseFloat(data.exam.percentage).toFixed(1) + '%';
                    document.getElementById('exam_status').textContent = data.exam.status.charAt(0).toUpperCase() +
                        data.exam.status.slice(1);
                } else {
                    NotifMsg('{{ __('messages.something_went_wrong') }}', 'danger', '{{ __('messages.danger') }}');
                }
            }).fail(function() {
                NotifMsg('{{ __('messages.failed_to_update_score') }}', 'danger', '{{ __('messages.danger') }}');
            });
        }
    </script>
@endsection

@section('content')
    <div class="pagetitle mb-4">
        <h1>{{ __('messages.view_exam_result') ?? 'View Exam Result' }}</h1>
        <nav>
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('business.dashboard') }}">{{ __('messages.dashboard') }}</a></li>
                <li class="breadcrumb-item"><a
                        href="{{ route('business.skill-assessment.exam-results') }}">{{ __('messages.exam_results') ?? 'Exam Results' }}</a>
                </li>
                <li class="breadcrumb-item active">{{ __('messages.view') ?? 'View' }}</li>
            </ol>
        </nav>
    </div>

    <section class="section">
        <div class="row">
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">{{ __('messages.exam_details') ?? 'Exam Details' }}</h5>
                        <table class="table">
                            <tr>
                                <th>{{ __('messages.user') ?? 'Participant' }}</th>
                                <td>{{ optional($exam->user)->name ?? 'N/A' }} {{ optional($exam->user)->surname ?? '' }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('messages.email') ?? 'Email' }}</th>
                                <td>{{ optional($exam->user)->email ?? 'N/A' }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('messages.exams') ?? 'Exam' }}</th>
                                <td>{{ optional($exam->examTemplate)->title ?? 'N/A' }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('messages.section') ?? 'Section' }}</th>
                                <td>{{ optional($exam->section)->title ?? 'N/A' }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('messages.started_at') ?? 'Started At' }}</th>
                                <td>{{ $exam->started_at ? $exam->started_at->format('d M Y H:i') : 'N/A' }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('messages.completed_at') ?? 'Completed At' }}</th>
                                <td>{{ $exam->completed_at ? $exam->completed_at->format('d M Y H:i') : 'N/A' }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('messages.score') ?? 'Score' }}</th>
                                <td><span id="total_score">{{ $exam->total_score }}</span> / {{ $exam->max_score }}</td>
                            </tr>
                            <tr>
                                <th>{{ __('messages.percentage') ?? 'Percentage' }}</th>
                                <td>
                                    <span id="percentage"
                                        class="badge {{ $exam->percentage >= 70 ? 'bg-success' : ($exam->percentage >= 40 ? 'bg-warning' : 'bg-danger') }}">
                                        {{ number_format($exam->percentage, 1) }}%
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <th>{{ __('messages.status') ?? 'Status' }}</th>
                                <td><span id="exam_status">{{ ucfirst($exam->status) }}</span></td>
                            </tr>
                        </table>
                    </div>
                </div>


            </div>

            <div class="col-lg-8">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">
                            {{ !empty($isManager) ? (__('messages.open_questions_to_grade') ?? 'Open Questions (Grading)') : (__('messages.answers') ?? 'Answers') }}
                        </h5>

                        @if (!empty($isManager))
                            <div class="alert alert-info py-2 small mb-3">
                                <i class="bi bi-shield-lock me-1"></i>
                                {{ __('messages.manager_answers_hidden_notice') ?? 'Individual multiple-choice answers are hidden for managers. Only open questions requiring grading are shown.' }}
                            </div>
                        @endif

                        @forelse ($exam->answers as $index => $answer)
                            <div class="question-card card">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <span><strong>Q{{ $index + 1 }}:</strong>
                                        {{ optional($answer->question)->question_text ?? 'Question' }}</span>
                                    <span
                                        class="badge bg-secondary">{{ ucfirst(str_replace('_', ' ', optional($answer->question)->question_type ?? '')) }}</span>
                                </div>
                                <div class="card-body">
                                    @if (optional($answer->question)->question_type == 'open_text')
                                        <div class="open-text-answer">
                                            <strong>{{ __('messages.answer') ?? 'Answer' }}:</strong>
                                            <p class="mb-2">{{ $answer->text_answer ?? __('messages.no_answer_provided') }}</p>
                                            <hr>
                                            <div class="d-flex align-items-center gap-2">
                                                <label><strong>{{ __('messages.score') ?? 'Score' }}:</strong></label>
                                                <input type="number" step="0.01" min="0"
                                                    id="score_{{ $answer->id }}" class="form-control score-input"
                                                    value="{{ $answer->score }}">
                                                <button type="button" class="btn btn-sm btn-primary"
                                                    onclick="scoreAnswer({{ $answer->id }})">
                                                    {{ __('messages.update_score') ?? 'Update Score' }}
                                                </button>
                                            </div>
                                        </div>
                                    @else
                                        <div class="answer-box">
                                            @if(optional($answer->question)->options)
                                                @foreach ($answer->question->options as $option)
                                                    @php
                                                        $isSelected = in_array(
                                                            $option->id,
                                                            $answer->selected_option_ids ?? [],
                                                        );
                                                    @endphp
                                                    <div class="mb-2 {{ $isSelected ? 'selected-option' : '' }}">
                                                        @if ($answer->question->question_type == 'radio')
                                                            <i
                                                                class="bi {{ $isSelected ? 'bi-record-circle-fill text-primary' : 'bi-circle' }}"></i>
                                                        @else
                                                            <i
                                                                class="bi {{ $isSelected ? 'bi-check-square-fill text-primary' : 'bi-square' }}"></i>
                                                        @endif
                                                        {{ $option->option_text }}
                                                        <span class="text-muted">(Weight: {{ $option->weightage }})</span>
                                                    </div>
                                                @endforeach
                                            @endif
                                            <div class="mt-2">
                                                <strong>{{ __('messages.score_earned') ?? 'Score Earned' }}:
                                                    {{ $answer->score }}</strong>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="alert alert-info">
                                <i class="bi bi-info-circle me-1"></i>
                                {{ __('messages.no_data') ?? 'No answers submitted for this exam.' }}
                            </div>
                        @endforelse

                        <div class="mt-4">
                            <a href="{{ route('business.skill-assessment.exam-results') }}" class="btn btn-secondary">
                                <i class="bi bi-arrow-left"></i> {{ __('messages.back_to_list') ?? 'Back to List' }}
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
