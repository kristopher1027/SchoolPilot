<?php

namespace App\\Http\\Controllers\\Tenant;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Tenant\\AcademicSession;
use App\\Models\\Tenant\\CbtAssessment;
use App\\Models\\Tenant\\CbtQuestion;
use App\\Models\\Tenant\\SchoolClass;
use App\\Models\\Tenant\\Subject;
use App\\Models\\Tenant\\Term;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Auth;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\Rule;
use Illuminate\\Validation\\ValidationException;

class CbtController extends Controller
{
    public function index()
    {
        $questions = CbtQuestion::on('tenant_sqlite')->with(['section', 'subject'])->latest()->paginate(15, ['*'], 'questions_page');
        $assessments = CbtAssessment::on('tenant_sqlite')->with(['schoolClass', 'subject', 'academicSession', 'term'])->latest()->paginate(15, ['*'], 'assessments_page');
        $sections = \\App\\Models\\Tenant\\Section::on('tenant_sqlite')->orderBy('name')->get();
        $classes = SchoolClass::on('tenant_sqlite')->orderBy('name')->get();
        $subjects = Subject::on('tenant_sqlite')->orderBy('name')->get();
        $sessions = AcademicSession::on('tenant_sqlite')->orderByDesc('start_date')->get();
        $terms = Term::on('tenant_sqlite')->orderBy('start_date')->get();

        return view('tenant.cbt.index', compact('questions', 'assessments', 'sections', 'classes', 'subjects', 'sessions', 'terms'));
    }

    public function storeQuestion(Request $request)
    {
        $data = $request->validate([
            'section_id' => ['required', 'integer', 'exists:tenant_sqlite.sections,id'],
            'subject_id' => ['nullable', 'integer', 'exists:tenant_sqlite.subjects,id'],
            'question_type' => ['required', Rule::in(['multiple_choice', 'true_false', 'short_answer'])],
            'prompt' => ['required', 'string', 'max:10000'],
            'options' => ['nullable', 'array', 'max:6'],
            'options.*' => ['nullable', 'string', 'max:500'],
            'correct_answer' => ['required', 'string', 'max:2000'],
            'explanation' => ['nullable', 'string', 'max:3000'],
            'default_marks' => ['required', 'numeric', 'gt:0', 'max:1000'],
        ]);

        if (! empty($data['subject_id'])) {
            $subject = Subject::on('tenant_sqlite')->findOrFail($data['subject_id']);
            abort_unless((int) $subject->section_id === (int) $data['section_id'], 422, 'The selected subject does not belong to this section.');
        }

        $options = collect($data['options'] ?? [])->map(fn ($value) => trim((string) $value))->filter()->values()->all();
        if ($data['question_type'] === 'multiple_choice') {
            if (count($options) < 2 || count($options) !== count(array_unique($options))) {
                throw ValidationException::withMessages(['options' => 'Multiple-choice questions need at least two unique answer options.']);
            }
            abort_unless(in_array(trim($data['correct_answer']), $options, true), 422, 'The correct answer must match one of the answer options.');
        } elseif ($data['question_type'] === 'true_false') {
            abort_unless(in_array(strtolower(trim($data['correct_answer'])), ['true', 'false'], true), 422, 'True/false answers must be True or False.');
            $options = ['True', 'False'];
            $data['correct_answer'] = ucfirst(strtolower(trim($data['correct_answer'])));
        } else {
            $options = [];
        }

        CbtQuestion::on('tenant_sqlite')->create([
            'section_id' => $data['section_id'],
            'subject_id' => $data['subject_id'] ?? null,
            'created_by' => Auth::guard('school')->id(),
            'question_type' => $data['question_type'],
            'prompt' => trim($data['prompt']),
            'options' => $options,
            'correct_answer' => trim($data['correct_answer']),
            'explanation' => $data['explanation'] ?? null,
            'default_marks' => $data['default_marks'],
            'is_active' => true,
        ]);

        return back()->with('success', 'Question added to the question bank.');
    }

    public function storeAssessment(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'class_id' => ['required', 'integer', 'exists:tenant_sqlite.classes,id'],
            'subject_id' => ['required', 'integer', 'exists:tenant_sqlite.subjects,id'],
            'session_id' => ['required', 'integer', 'exists:tenant_sqlite.academic_sessions,id'],
            'term_id' => ['required', 'integer', 'exists:tenant_sqlite.terms,id'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:300'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'shuffle_questions' => ['nullable', 'boolean'],
            'show_results' => ['nullable', 'boolean'],
        ]);

        $class = SchoolClass::on('tenant_sqlite')->findOrFail($data['class_id']);
        $subject = Subject::on('tenant_sqlite')->findOrFail($data['subject_id']);
        abort_unless((int) $subject->section_id === (int) $class->section_id, 422, 'The subject must belong to the selected class section.');
        Term::on('tenant_sqlite')->whereKey($data['term_id'])->where('academic_session_id', $data['session_id'])->firstOrFail();

        CbtAssessment::on('tenant_sqlite')->create([
            'title' => trim($data['title']),
            'instructions' => $data['instructions'] ?? null,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'academic_session_id' => $data['session_id'],
            'term_id' => $data['term_id'],
            'created_by' => Auth::guard('school')->id(),
            'duration_minutes' => $data['duration_minutes'],
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'status' => 'draft',
            'shuffle_questions' => $request->boolean('shuffle_questions'),
            'show_results' => $request->boolean('show_results', true),
        ]);

        return back()->with('success', 'CBT assessment saved as a draft.');
    }

    public function attachQuestion(Request $request, int $assessmentId)
    {
        $data = $request->validate([
            'question_id' => ['required', 'integer', 'exists:tenant_sqlite.cbt_questions,id'],
            'marks' => ['required', 'numeric', 'gt:0', 'max:1000'],
        ]);

        DB::connection('tenant_sqlite')->transaction(function () use ($assessmentId, $data) {
            $assessment = CbtAssessment::on('tenant_sqlite')->whereKey($assessmentId)->lockForUpdate()->firstOrFail();
            abort_unless($assessment->status === 'draft', 409, 'Only draft assessments can be edited.');
            $question = CbtQuestion::on('tenant_sqlite')->whereKey($data['question_id'])->where('is_active', true)->firstOrFail();
            $class = SchoolClass::on('tenant_sqlite')->findOrFail($assessment->class_id);
            abort_unless((int) $question->section_id === (int) $class->section_id, 422, 'The question does not belong to this class section.');
            abort_unless($question->subject_id === null || (int) $question->subject_id === (int) $assessment->subject_id, 422, 'The question belongs to a different subject.');
            $nextPosition = (int) DB::connection('tenant_sqlite')->table('cbt_assessment_questions')->where('cbt_assessment_id', $assessment->id)->max('position') + 1;
            DB::connection('tenant_sqlite')->table('cbt_assessment_questions')->insert([
                'cbt_assessment_id' => $assessment->id,
                'cbt_question_id' => $question->id,
                'position' => $nextPosition,
                'marks' => $data['marks'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Question added to the assessment.');
    }

    public function publish(int $assessmentId)
    {
        DB::connection('tenant_sqlite')->transaction(function () use ($assessmentId) {
            $assessment = CbtAssessment::on('tenant_sqlite')->whereKey($assessmentId)->lockForUpdate()->firstOrFail();
            abort_unless($assessment->status === 'draft', 409, 'Only draft assessments can be published.');
            $count = DB::connection('tenant_sqlite')->table('cbt_assessment_questions')->where('cbt_assessment_id', $assessment->id)->count();
            abort_unless($count > 0, 422, 'Add at least one question before publishing the assessment.');
            $assessment->update(['status' => 'published']);
        });

        return back()->with('success', 'CBT assessment published.');
    }
}
