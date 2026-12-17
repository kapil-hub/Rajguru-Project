<div>

    <h2 class="text-3xl font-bold text-indigo-600 mb-6">
        Filled Practical Subjects
    </h2>

    <!-- Subject Cards -->
    @if(!$showStudents)
        <div class="mb-6 flex flex-wrap gap-4 rounded-xl bg-white p-4 shadow">
            <label class="flex flex-col gap-1 text-sm font-medium text-gray-700">
                Academic Session
                <select wire:model.live="academicSession" class="rounded-lg border-gray-300">
                    @foreach($academicSessions as $session)
                        <option value="{{ $session }}">
                            {{ $session === 'legacy' ? 'Legacy (session not recorded)' : $session }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium text-gray-700">
                Semester
                <select wire:model.live="semester" class="rounded-lg border-gray-300">
                    @foreach($semesters as $semesterOption)
                        <option value="{{ $semesterOption }}">
                            {{ $semesterOption === 'unassigned' ? 'Semester not recorded' : $semesterOption }}
                        </option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="grid md:grid-cols-3 gap-6">

            @forelse($subjects as $subject)

                <div class="bg-white p-6 rounded-2xl shadow-md p-6 mb-6 border-l-8 border-indigo-600 transition">

                    <h3 class="text-lg font-semibold text-gray-800">
                        {{ $subject->code }}
                    </h3>

                    <p class="text-gray-600 mt-1">
                        {{ $subject->name }}
                    </p>

                    <button wire:click="viewStudents({{ $subject->id }})"
                        class="mt-4 px-5 py-2 bg-indigo-600 text-white 
                                                                                                                                                                                                                                                               rounded-xl hover:bg-indigo-700 transition">

                        View Students
                    </button>

                </div>

            @empty

                <div class="col-span-3 text-center text-gray-500 py-10">
                    No practical marks entered yet.
                </div>

            @endforelse

        </div>

    @endif


    <!-- Students Table -->
    @if($showStudents)

        <div class="bg-white p-6 rounded-2xl shadow-md p-6 mb-6 border-l-8 border-indigo-600" id="forpdf">

            <!-- HEADER WITH PAPER DETAILS -->
            <div class="flex justify-between items-start mb-6">

                <div>

                    <h3 class="text-2xl font-bold text-indigo-600">
                        {{ $selectedSubject->code ?? '' }}
                    </h3>

                    <p class="text-gray-600 text-lg">
                        {{ $selectedSubject->name ?? '' }}
                    </p>
                    <p class="mt-1 text-sm text-gray-500">
                        Academic Session {{ $academicSession === 'legacy' ? 'Legacy (session not recorded)' : $academicSession }} · Semester {{ $semester === 'unassigned' ? 'Not recorded' : $semester }}
                    </p>

                    <div class="mt-2 text-sm text-gray-500 space-x-4">

                        @php
                            $filledAt = $students->min('created_at');
                            $lastModifiedAt = $students->max('updated_at');
                        @endphp
                        <span>
                            <strong>Filled:</strong>
                            {{ $filledAt ? \Carbon\Carbon::parse($filledAt)->format('d M Y') : '-' }}
                        </span>

                        <span>
                            <strong>Last Modified:</strong>
                            {{ $lastModifiedAt ? \Carbon\Carbon::parse($lastModifiedAt)->format('d M Y') : '-' }}
                        </span>

                    </div>

                </div>
                <button wire:click="downloadPdf" wire:loading.attr="disabled"
                    class="px-4 py-2 bg-green-600 text-white rounded-lg" style="cursor:pointer">
                    <span wire:loading.remove>
                        Download PDF
                    </span>

                    <span wire:loading>
                        ⏳ Processing...
                    </span>
                </button>
                <button wire:click="$set('showStudents', false)" class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">

                    ← Back
                </button>

            </div>

            <!-- STUDENTS TABLE -->
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm text-left">

                    <thead class="bg-indigo-100 uppercase text-xs text-gray-700">
                        <tr>
                            <th class="px-4 py-3">S No</th>
                            <th class="px-4 py-3">Name</th>
                            <th class="px-4 py-3">Student Program Code / Semester</th>
                            <th class="px-4 py-3">Roll No</th>
                            <th class="px-4 py-3">College Roll No</th>
                            @if($this->isOnlyTotal())
                                <th class="px-4 py-3 text-center">Total Practical</th>
                                <th class="px-4 py-3 text-center">Grand Total</th>
                            @else
                                <th class="px-4 py-3 text-center">CA</th>
                                <th class="px-4 py-3 text-center">ESP</th>
                                <th class="px-4 py-3 text-center">Viva</th>
                                <th class="px-4 py-3 text-center">Grand Total</th>
                            @endif
                        </tr>
                    </thead>

                    <tbody class="divide-y">

                        @foreach($students as $index => $record)

                            <tr class="hover:bg-gray-50 transition">
                                @php
                                    $student = $record->student;
                                    $academic = $student?->academic;
                                    $recordSemester = $record->semester_id;
                                    $semesterName = $recordSemester
                                        ? \App\Models\Semester::find($recordSemester)?->name
                                        : null;
                                @endphp

                                <td class="px-4 py-3">{{ $index + 1 }}</td>

                                <td class="px-4 py-3">
                                    {{ $student?->name ?? '-' }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ $academic?->course?->program_code ?? 'N/A' }} / {{ $semesterName ?? $recordSemester ?? '-' }}
                                </td>

                                <td class="px-4 py-3">
                                    {{ $academic?->roll_number ?? '-' }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ $academic?->college_roll_number ?? '-' }}
                                </td>
                                @if($this->isOnlyTotal())
                                    <td class="px-4 py-3 text-center font-bold text-indigo-600">
                                        {{ $record->total_marks }}
                                    </td>
                                    <td class="px-4 py-3 text-center font-bold text-indigo-600">
                                        {{ $record->total_marks }}
                                    </td>
                                @else
                                    <td class="px-4 py-3 text-center">
                                        {{ $record->continuous_assessment }}
                                    </td>

                                    <td class="px-4 py-3 text-center">
                                        {{ $record->end_sem_practical }}
                                    </td>

                                    <td class="px-4 py-3 text-center">
                                        {{ $record->viva_voce }}
                                    </td>

                                    <td class="px-4 py-3 text-center font-bold text-indigo-600">
                                        {{ $record->total_marks }}
                                    </td>
                                @endif

                            </tr>

                        @endforeach

                    </tbody>

                </table>
            </div>

        </div>

    @endif

</div>