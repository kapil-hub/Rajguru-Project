@extends('layouts.app')

@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">

    <h1 class="text-2xl font-bold mb-6">Attendance History</h1>

    <form method="GET" action="{{ route('teacher.attendance.history') }}" class="mb-5 flex flex-wrap items-end gap-4">
        <label class="flex flex-col gap-1 text-sm font-medium text-gray-700">
            Academic Session
            <select name="academic_session" class="rounded-lg border-gray-300">
                @foreach($sessionOptions as $option)
                    <option value="{{ $option }}" @selected($academicSession === $option)>
                        {{ $option === 'legacy' ? 'Legacy (session not recorded)' : $option }}
                    </option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1 text-sm font-medium text-gray-700">
            Semester
            <select name="semester" class="rounded-lg border-gray-300">
                @foreach($semesterOptions as $option)
                    <option value="{{ $option }}" @selected((string) $semester === (string) $option)>{{ $option }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-white hover:bg-indigo-700">
            Filter
        </button>
    </form>

    <div class="bg-white shadow rounded-2xl shadow-md p-6 mb-6 border-l-8 border-indigo-600">
        <table class="min-w-full divide-y">
            <thead class="bg-gray-100">
                <tr>
                    <th class="px-6 py-3">Course</th>
                    <th class="px-6 py-3">Paper</th>
                    <th class="px-6 py-3">Month</th>
                    <th class="px-6 py-3 text-center">Action</th>
                </tr>
            </thead>

            <tbody>
                @forelse($records as $r)
                <tr class="border-b">
                    <td class="px-6 py-3">{{ $r->paper->course->name }}</td>
                    <td class="px-6 py-3">{{ $r->paper->name }}</td>
                    <td class="px-6 py-3">{{ \Carbon\Carbon::createFromDate((int)$r->year, (int)$r->month, 1)->format('F Y') }}</td>
                    <td class="px-6 py-3 text-center">
                        <a href="{{ route('teacher.attendance.history.show',
                            [
                                $r->paper_master_id,
                                $r->month,
                                $r->year,
                                'academic_session' => $academicSession,
                                'semester' => $semester
                            ]) }}"
                           class="px-4 py-1 bg-blue-600 text-white rounded">
                            View
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="text-center py-6 text-gray-500">
                        No attendance history found
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

</div>
@endsection
