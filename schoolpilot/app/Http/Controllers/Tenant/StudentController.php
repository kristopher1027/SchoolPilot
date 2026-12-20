<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Student;
use App\Models\Tenant\Guardian;
use App\Models\Tenant\SchoolClass;
use App\Models\Tenant\Section;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use App\Services\Subscriptions\TenantStorageUsageService;
use App\Services\Images\WebpImageService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $query = Student::query()->with(['section', 'schoolClass']);

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($builder) use ($search) {
                $builder->where('admission_no', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%");
            });
        }

        if ($request->filled('section_id')) {
            $query->where('section_id', $request->integer('section_id'));
        }

        if ($request->filled('class_id')) {
            $query->where('class_id', $request->integer('class_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $students = $query->latest()->paginate(20)->withQueryString();
        $sections = Section::query()->orderBy('name')->get();
        $classes = SchoolClass::query()->orderBy('name')->get();

        return view('tenant.students.index', compact('students', 'sections', 'classes'));
    }

    public function exportCsv(Request $request)
    {
        $query = Student::query()->with(['section', 'schoolClass']);

        foreach (['section_id', 'class_id', 'status'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($builder) use ($search) {
                $builder->where('admission_no', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%");
            });
        }

        $students = $query->orderBy('last_name')->orderBy('first_name')->get();
        $filename = 'students-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($students) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['admission_no', 'first_name', 'last_name', 'middle_name', 'gender', 'date_of_birth', 'section_id', 'class_id', 'date_admitted', 'status', 'address', 'blood_group', 'genotype', 'allergies']);

            foreach ($students as $student) {
                fputcsv($output, [
                    $student->admission_no, $student->first_name, $student->last_name,
                    $student->middle_name, $student->gender, $student->date_of_birth?->format('Y-m-d'),
                    $student->section_id, $student->class_id, $student->date_admitted?->format('Y-m-d'),
                    $student->status, $student->address, $student->blood_group, $student->genotype, $student->allergies,
                ]);
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function downloadImportTemplate()
    {
        if (! class_exists(\ZipArchive::class)) {
            abort(503, 'ZIP support is required to generate the student import template.');
        }

        $path = tempnam(sys_get_temp_dir(), 'schoolpilot-student-template-');
        if ($path === false) {
            abort(500, 'Unable to prepare the student import template.');
        }

        $archive = new \ZipArchive();
        if ($archive->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            @unlink($path);
            abort(500, 'Unable to create the student import template.');
        }

        $output = fopen('php://temp', 'r+');
        fputcsv($output, [
            'admission_no', 'first_name', 'last_name', 'middle_name', 'gender',
            'date_of_birth', 'section_id', 'class_id', 'date_admitted', 'address',
            'blood_group', 'genotype', 'allergies', 'passport_image',
        ]);
        rewind($output);
        $archive->addFromString('students.csv', stream_get_contents($output));
        fclose($output);
        $archive->addFromString(
            'README.txt',
            "SchoolPilot student import bundle\n\n"
            . "1. Edit students.csv and keep the passport_image column.\n"
            . "2. Put one passport photograph per student in the passports/ folder.\n"
            . "3. Enter each image filename in passport_image (example: ada-okafor.jpg).\n"
            . "4. Use JPG, JPEG, PNG or WebP images, each no larger than 5 MB.\n"
            . "5. Keep students.csv and passports/ at the ZIP root, then upload this ZIP.\n"
            . "Each photograph is converted to optimized WebP during import.\n"
        );
        $archive->close();

        return response()->download($path, 'student-import-template.zip', [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    public function importCsv(Request $request, WebpImageService $images)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:51200', 'mimes:zip'],
        ]);

        if (! class_exists(\ZipArchive::class)) {
            return back()->withErrors(['file' => 'ZIP support is unavailable. Please contact the platform administrator.']);
        }

        $archive = new \ZipArchive();
        if ($archive->open($request->file('file')->getRealPath()) !== true) {
            return back()->withErrors(['file' => 'The ZIP bundle could not be opened.']);
        }

        try {
            $totalExpandedBytes = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                if (! is_array($entry)) {
                    return back()->withErrors(['file' => 'The ZIP bundle contains an unreadable entry.']);
                }
                $totalExpandedBytes += (int) ($entry['size'] ?? 0);
                if ($totalExpandedBytes > 100 * 1024 * 1024) {
                    return back()->withErrors(['file' => 'The expanded ZIP bundle exceeds the 100 MB safety limit.']);
                }
            }

            $csvEntry = $archive->statName('students.csv');
            if (! is_array($csvEntry) || (int) ($csvEntry['size'] ?? 0) > 2 * 1024 * 1024) {
                return back()->withErrors(['file' => 'The ZIP bundle must contain a students.csv file no larger than 2 MB at its root.']);
            }
            $csv = $archive->getFromName('students.csv');
            if (! is_string($csv) || $csv === '') {
                return back()->withErrors(['file' => 'The ZIP bundle must contain a students.csv file at its root.']);
            }

            $handle = fopen('php://temp', 'r+');
            fwrite($handle, $csv);
            rewind($handle);
            $headers = fgetcsv($handle);
            if (! is_array($headers)) {
                fclose($handle);
                return back()->withErrors(['file' => 'The students.csv file is empty or has an invalid header.']);
            }

            $headers = array_map(fn ($header) => strtolower(trim(preg_replace('/^\\xEF\\xBB\\xBF/', '', (string) $header))), $headers);
            $requiredHeaders = ['admission_no', 'first_name', 'last_name', 'gender', 'date_of_birth', 'section_id', 'date_admitted', 'passport_image'];
            if (array_diff($requiredHeaders, $headers)) {
                fclose($handle);
                return back()->withErrors(['file' => 'The CSV must include passport_image with a filename for every student.']);
            }

            $created = 0;
            $errors = [];
            $seenAdmissionNumbers = [];
            $rowNumber = 1;
            $schoolSlug = (string) $request->route('school');

            while (($values = fgetcsv($handle)) !== false) {
                $rowNumber++;
                if (count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                    continue;
                }
                if ($rowNumber > 501) {
                    $errors[] = 'Import stopped: the maximum is 500 data rows per upload.';
                    break;
                }

                $values = array_slice(array_pad($values, count($headers), null), 0, count($headers));
                // CSV cells bypass Laravel's ConvertEmptyStringsToNull middleware.
                // Normalize blank optional cells before validating the row.
                $values = array_map(static function ($value) {
                    if (! is_string($value)) {
                        return $value;
                    }

                    $value = trim($value);
                    return $value === '' ? null : $value;
                }, $values);
                $row = array_combine($headers, $values);
                $validator = Validator::make($row, [
                    'admission_no' => ['required', 'string', 'max:255'],
                    'first_name' => ['required', 'string', 'max:255'],
                    'last_name' => ['required', 'string', 'max:255'],
                    'middle_name' => ['nullable', 'string', 'max:255'],
                    'gender' => ['required', Rule::in(['male', 'female'])],
                    'date_of_birth' => ['required', 'date', 'before:today'],
                    'section_id' => ['required', 'integer', 'exists:tenant_sqlite.sections,id'],
                    'class_id' => ['nullable', 'integer', 'exists:tenant_sqlite.classes,id'],
                    'date_admitted' => ['required', 'date'],
                    'address' => ['nullable', 'string', 'max:5000'],
                    'blood_group' => ['nullable', 'string', 'max:10'],
                    'genotype' => ['nullable', 'string', 'max:10'],
                    'allergies' => ['nullable', 'string', 'max:5000'],
                    'passport_image' => ['required', 'string', 'max:180', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*\\.(jpg|jpeg|png|webp)$/i'],
                ]);

                if ($validator->fails()) {
                    $errors[] = "Row {$rowNumber}: " . implode(' ', $validator->errors()->all());
                    continue;
                }

                $data = $validator->validated();
                $admissionNumber = trim($data['admission_no']);
                if (isset($seenAdmissionNumbers[$admissionNumber]) || Student::query()->where('admission_no', $admissionNumber)->exists()) {
                    $errors[] = "Row {$rowNumber}: admission number '{$admissionNumber}' already exists.";
                    continue;
                }

                $passportEntry = 'passports/' . $data['passport_image'];
                $passportMetadata = $archive->statName($passportEntry);
                if (! is_array($passportMetadata) || (int) ($passportMetadata['size'] ?? 0) < 1 || (int) $passportMetadata['size'] > 5 * 1024 * 1024) {
                    $errors[] = "Row {$rowNumber}: passport image '{$data['passport_image']}' is missing or exceeds 5 MB.";
                    continue;
                }
                $passportBytes = $archive->getFromName($passportEntry);
                if (! is_string($passportBytes) || $passportBytes === '') {
                    $errors[] = "Row {$rowNumber}: passport image '{$data['passport_image']}' could not be read.";
                    continue;
                }

                $temporaryImage = tempnam(sys_get_temp_dir(), 'schoolpilot-passport-');
                if ($temporaryImage === false || file_put_contents($temporaryImage, $passportBytes) === false) {
                    if (is_string($temporaryImage) && is_file($temporaryImage)) {
                        @unlink($temporaryImage);
                    }
                    $errors[] = "Row {$rowNumber}: passport image could not be prepared.";
                    continue;
                }

                try {
                    $uploadedImage = new \Illuminate\Http\UploadedFile(
                        $temporaryImage,
                        basename($data['passport_image']),
                        mime_content_type($temporaryImage) ?: 'application/octet-stream',
                        UPLOAD_ERR_OK,
                        true
                    );
                    $webpBytes = $images->convert($uploadedImage, 1200, 82);
                } catch (\Throwable $exception) {
                    @unlink($temporaryImage);
                    $errors[] = "Row {$rowNumber}: passport image is invalid or unsupported.";
                    continue;
                }
                @unlink($temporaryImage);

                try {
                    app(TenantStorageUsageService::class)->assertCanAddStudents($schoolSlug, 1);
                } catch (ValidationException $exception) {
                    $errors[] = "Row {$rowNumber}: " . implode(' ', $exception->errors()['student_limit'] ?? $exception->errors()['database_quota'] ?? $exception->errors()['file'] ?? ['The school has reached its plan limit.']);
                    continue;
                }

                $data['admission_no'] = $admissionNumber;
                unset($data['passport_image']);
                $data['photo_url'] = 'schools/' . $schoolSlug . '/students/' . Str::uuid() . '/passport.webp';
                $data['status'] = 'active';

                try {
                    $stored = app(TenantStorageUsageService::class)->storeFile(
                        $schoolSlug,
                        $data['photo_url'],
                        $webpBytes,
                        0,
                        'file',
                    );
                } catch (ValidationException $exception) {
                    $errors[] = "Row {$rowNumber}: " . implode(' ', $exception->errors()['file'] ?? ['The school has reached its file storage allowance.']);
                    continue;
                }

                if (! $stored) {
                    $errors[] = "Row {$rowNumber}: passport image could not be saved.";
                    continue;
                }

                try {
                    $enrolled = DB::connection('tenant_sqlite')->transaction(function () use ($data) {
                        if (! empty($data['class_id'])) {
                            SchoolClass::query()->whereKey($data['class_id'])->lockForUpdate()->firstOrFail();
                        }
                        if (! $this->classBelongsToSection($data)) {
                            return false;
                        }
                        $student = Student::create($data);
                        $student->enrollmentHistory()->create([
                            'to_section_id' => $student->section_id,
                            'to_class_id' => $student->class_id,
                            'to_status' => $student->status,
                            'change_type' => 'enrollment',
                            'reason' => 'Initial enrollment via CSV import',
                            'effective_on' => $student->date_admitted,
                            'changed_by' => auth('school')->id(),
                        ]);
                        return true;
                    });
                } catch (\Throwable $exception) {
                    Storage::disk('public')->delete($data['photo_url']);
                    throw $exception;
                }

                if (! $enrolled) {
                    Storage::disk('public')->delete($data['photo_url']);
                    $errors[] = "Row {$rowNumber}: the selected class does not belong to the selected section.";
                    continue;
                }

                $seenAdmissionNumbers[$admissionNumber] = true;
                $created++;
            }

            fclose($handle);

            return redirect('/school/' . $schoolSlug . '/students')
                ->with('success', "{$created} student(s) imported.")
                ->with('import_errors', array_slice($errors, 0, 50));
        } finally {
            $archive->close();
        }
    }

    public function create()
    {
        $sections = Section::query()->orderBy('name')->get();
        $classes = SchoolClass::query()->orderBy('name')->get();

        return view('tenant.students.create', compact('sections', 'classes'));
    }

    public function store(Request $request, WebpImageService $images)
    {
        $data = $this->validatedStudentData($request);
        $request->validate([
            'passport' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $schoolSlug = (string) $request->route('school');
        $webpBytes = $images->convert($request->file('passport'), 1200, 82);
        $photoPath = 'schools/' . $schoolSlug . '/students/' . Str::uuid() . '/passport.webp';
        if (! app(TenantStorageUsageService::class)->storeFile($schoolSlug, $photoPath, $webpBytes, 0, 'passport')) {
            return back()->withInput()->withErrors(['passport' => 'The passport photograph could not be saved. Please try again.']);
        }
        $data['photo_url'] = $photoPath;
        $data['status'] = 'active';

        try {
            $student = DB::connection('tenant_sqlite')->transaction(function () use ($data, $request) {
                app(TenantStorageUsageService::class)->assertCanAddStudents((string) $request->route('school'), 1);

                if (! empty($data['class_id'])) {
                    SchoolClass::query()->whereKey($data['class_id'])->lockForUpdate()->firstOrFail();
                }

                if (! $this->classBelongsToSection($data)) {
                    throw ValidationException::withMessages([
                        'class_id' => 'The selected class does not belong to the selected section.',
                    ]);
                }

                $student = Student::create($data);
                $student->enrollmentHistory()->create([
                    'to_section_id' => $student->section_id,
                    'to_class_id' => $student->class_id,
                    'to_status' => $student->status,
                    'change_type' => 'enrollment',
                    'reason' => 'Initial enrollment',
                    'effective_on' => $student->date_admitted,
                    'changed_by' => auth('school')->id(),
                ]);

                return $student;
            });
        } catch (ValidationException $exception) {
            Storage::disk('public')->delete($photoPath);
            return back()->withErrors($exception->errors())->withInput();
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($photoPath);
            throw $exception;
        }

        return redirect('/school/' . $request->route('school') . '/students/' . $student->id)
            ->with('success', 'Student enrolled successfully.');
    }

    public function show(Request $request, string $school, Student $student)
    {
        $student->load([
            'section',
            'schoolClass',
            'guardians.user',
            'enrollmentHistory.fromSection',
            'enrollmentHistory.toSection',
            'enrollmentHistory.fromClass',
            'enrollmentHistory.toClass',
            'enrollmentHistory.changedBy',
        ]);
        $availableGuardians = Guardian::query()->with('user')->orderBy('id')->get();
        $sections = Section::query()->orderBy('name')->get();
        $classes = SchoolClass::query()->orderBy('name')->get();

        return view('tenant.students.show', compact('student', 'availableGuardians', 'sections', 'classes'));
    }

    public function edit(string $school, Student $student)
    {
        return view('tenant.students.edit', compact('student'));
    }

    public function update(Request $request, string $school, Student $student, WebpImageService $images)
    {
        $data = $this->validatedStudentData($request, $student);
        $oldPhotoPath = $student->photo_url;
        $newPhotoPath = null;

        if ($request->hasFile('passport')) {
            $request->validate([
                'passport' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ]);
            $webpBytes = $images->convert($request->file('passport'), 1200, 82);
            $replacingBytes = is_string($oldPhotoPath)
                && str_starts_with($oldPhotoPath, 'schools/' . $school . '/students/')
                && Storage::disk('public')->exists($oldPhotoPath)
                    ? (int) Storage::disk('public')->size($oldPhotoPath)
                    : 0;
            $newPhotoPath = 'schools/' . $school . '/students/' . Str::uuid() . '/passport.webp';
            if (! app(TenantStorageUsageService::class)->storeFile($school, $newPhotoPath, $webpBytes, $replacingBytes, 'passport')) {
                return back()->withInput()->withErrors(['passport' => 'The passport photograph could not be saved. Please try again.']);
            }
            $data['photo_url'] = $newPhotoPath;
        }

        try {
            $student->update($data);
        } catch (\Throwable $exception) {
            if ($newPhotoPath) {
                Storage::disk('public')->delete($newPhotoPath);
            }
            throw $exception;
        }

        if ($newPhotoPath && is_string($oldPhotoPath)
            && str_starts_with($oldPhotoPath, 'schools/' . $school . '/students/')) {
            Storage::disk('public')->delete($oldPhotoPath);
        }

        return redirect('/school/' . $request->route('school') . '/students/' . $student->id)
            ->with('success', 'Student personal record updated successfully.');
    }

    public function changeLifecycle(Request $request, string $school, Student $student)
    {
        $data = $request->validate([
            'section_id' => ['required', 'integer', 'exists:tenant_sqlite.sections,id'],
            'class_id' => ['nullable', 'integer', 'exists:tenant_sqlite.classes,id'],
            'status' => ['required', Rule::in(['active', 'graduated', 'transferred', 'withdrawn'])],
            'effective_on' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        if ($student->status !== 'active' && $data['status'] === 'active') {
            app(TenantStorageUsageService::class)->assertCanAddStudents((string) $request->route('school'), 1);
        }

        DB::connection('tenant_sqlite')->transaction(function () use ($student, $data) {
            // Use the same class-first lock order as attendance submissions.
            // Lock both old and new classes in stable order before the student.
            $classIds = array_values(array_unique(array_filter([
                $student->class_id,
                $data['class_id'] ?? null,
            ])));
            sort($classIds);
            if ($classIds !== []) {
                SchoolClass::query()->whereIn('id', $classIds)->orderBy('id')->lockForUpdate()->get();
            }

            $record = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            if (! $this->classBelongsToSection($data)) {
                throw ValidationException::withMessages([
                    'class_id' => 'The selected class does not belong to the selected section.',
                ]);
            }

            $fromSectionId = $record->section_id;
            $fromClassId = $record->class_id;
            $fromStatus = $record->status;
            $placementChanged = (int) $fromSectionId !== (int) $data['section_id']
                || (int) ($fromClassId ?? 0) !== (int) ($data['class_id'] ?? 0);
            $statusChanged = $fromStatus !== $data['status'];

            if (! $placementChanged && ! $statusChanged) {
                throw ValidationException::withMessages([
                    'reason' => 'Choose a new class placement or a different student status to record a change.',
                ]);
            }

            $changeType = match (true) {
                $statusChanged && $data['status'] !== 'active' => $data['status'],
                $placementChanged && $fromSectionId !== (int) $data['section_id'] => 'section_transfer',
                $placementChanged && $this->isPromotion($fromClassId, isset($data['class_id']) ? (int) $data['class_id'] : null) => 'promotion',
                $placementChanged => 'class_placement',
                default => 'status_change',
            };

            $record->update([
                'section_id' => $data['section_id'],
                'class_id' => $data['class_id'] ?? null,
                'status' => $data['status'],
            ]);

            $record->enrollmentHistory()->create([
                'from_section_id' => $fromSectionId,
                'to_section_id' => $record->section_id,
                'from_class_id' => $fromClassId,
                'to_class_id' => $record->class_id,
                'from_status' => $fromStatus,
                'to_status' => $record->status,
                'change_type' => $changeType,
                'reason' => $data['reason'],
                'effective_on' => $data['effective_on'],
                'changed_by' => auth('school')->id(),
            ]);
        });

        return redirect('/school/' . $request->route('school') . '/students/' . $student->id)
            ->with('success', 'Student placement/status updated and history recorded.');
    }

    private function isPromotion(?int $fromClassId, ?int $toClassId): bool
    {
        if (! $fromClassId || ! $toClassId || $fromClassId === (int) $toClassId) {
            return false;
        }

        $fromLevel = SchoolClass::query()->whereKey($fromClassId)->value('level');
        $toLevel = SchoolClass::query()->whereKey($toClassId)->value('level');

        return $fromLevel !== null && $toLevel !== null && $toLevel > $fromLevel;
    }

    private function classBelongsToSection(array $data): bool
    {
        if (empty($data['class_id'])) {
            return true;
        }

        return SchoolClass::query()->whereKey($data['class_id'])
            ->where('section_id', $data['section_id'])->exists();
    }

    private function validatedStudentData(Request $request, ?Student $student = null): array
    {
        $rules = [
            'passport' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'admission_no' => [
                'required',
                'string',
                'max:255',
                Rule::unique('tenant_sqlite.students', 'admission_no')->ignore($student?->id),
            ],
            'date_admitted' => ['required', 'date'],
            'address' => ['nullable', 'string', 'max:5000'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'genotype' => ['nullable', 'string', 'max:10'],
            'allergies' => ['nullable', 'string', 'max:5000'],
        ];

        // Initial enrollment captures the student's academic placement. The
        // personal-details edit form intentionally does not change placement.
        if ($student === null) {
            $rules['section_id'] = ['required', 'integer', 'exists:tenant_sqlite.sections,id'];
            $rules['class_id'] = ['nullable', 'integer', 'exists:tenant_sqlite.classes,id'];
        }

        return $request->validate($rules);
    }
}
