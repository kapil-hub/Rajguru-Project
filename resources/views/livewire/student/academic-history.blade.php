<div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-6 overflow-hidden rounded-2xl bg-gradient-to-r from-indigo-700 via-indigo-600 to-violet-600 p-6 text-white shadow-lg sm:p-8">
        <p class="text-sm font-semibold uppercase tracking-wider text-indigo-100">Student records</p>
        <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Academic History</h1>
        <p class="mt-2 max-w-2xl text-sm text-indigo-100 sm:text-base">
            Choose a semester to review your papers, IA marks, and attendance.
        </p>
    </div>

    <form wire:submit="viewHistory" class="mb-6 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end">
            <label class="flex-1 text-sm font-semibold text-gray-700">
                Semester and academic session
                <select wire:model="selectedPeriod"
                    class="mt-2 block w-full rounded-xl border-gray-300 py-3 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Select a semester</option>
                    @foreach($periodOptions as $option)
                        <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                    @endforeach
                </select>
                @error('selectedPeriod')
                    <span class="mt-1 block text-sm text-red-600">{{ $message }}</span>
                @enderror
            </label>

            <button type="submit" wire:loading.attr="disabled"
                class="inline-flex items-center justify-center rounded-xl bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:cursor-wait disabled:opacity-60">
                <span wire:loading.remove wire:target="viewHistory">View history</span>
                <span wire:loading wire:target="viewHistory">Loading records…</span>
            </button>
        </div>
    </form>

    @if($viewedPeriod)
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-indigo-100 bg-indigo-50 px-5 py-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-indigo-500">Selected period</p>
                <h2 class="mt-1 text-lg font-bold text-indigo-950">
                    Semester {{ $selectedPeriodDetails['semester'] }} <span class="font-medium text-indigo-700">· {{ $selectedPeriodDetails['academic_year'] }}</span>
                </h2>
            </div>
            <p class="text-sm text-indigo-700">{{ $papers->count() }} {{ \Illuminate\Support\Str::plural('paper', $papers->count()) }}</p>
        </div>

        <div class="mb-5 flex gap-2 rounded-xl bg-gray-100 p-1">
            <button type="button" wire:click="showTab('ia')"
                class="rounded-lg px-4 py-2.5 text-sm font-semibold transition {{ $activeTab === 'ia' ? 'bg-white text-indigo-700 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                IA Marks
            </button>
            <button type="button" wire:click="showTab('attendance')"
                class="rounded-lg px-4 py-2.5 text-sm font-semibold transition {{ $activeTab === 'attendance' ? 'bg-white text-indigo-700 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                Attendance
            </button>
        </div>

        @if($papers->isEmpty())
            <div class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center">
                <h3 class="text-lg font-semibold text-gray-800">No papers for this semester</h3>
                <p class="mt-2 text-sm text-gray-500">There are no current or archived paper registrations for the selected period.</p>
            </div>
        @elseif($activeTab === 'ia')
            <div class="space-y-4">
                @foreach($papers as $record)
                    <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 px-5 py-4 sm:px-6">
                            <div>
                                <h3 class="text-base font-bold text-gray-900 sm:text-lg">{{ $record->paper->name }}</h3>
                                <p class="mt-1 text-sm text-gray-500">{{ $record->paper->code }} <span class="mx-1">·</span> {{ $record->paper->paper_type }}</p>
                            </div>
                            @if($record->is_backlog)
                                <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">Backlog</span>
                            @endif
                        </div>

                        @if($record->marks)
                            <div class="grid grid-cols-2 gap-3 p-5 sm:grid-cols-3 lg:grid-cols-4 sm:p-6">
                                <div class="rounded-xl bg-gray-50 p-4">
                                    <p class="text-xs font-medium text-gray-500">Class test</p>
                                    <p class="mt-1 text-xl font-bold text-gray-900">{{ $record->marks->class_test ?? '—' }}</p>
                                </div>
                                <div class="rounded-xl bg-gray-50 p-4">
                                    <p class="text-xs font-medium text-gray-500">Assignment</p>
                                    <p class="mt-1 text-xl font-bold text-gray-900">{{ $record->marks->assignment ?? '—' }}</p>
                                </div>
                                <div class="rounded-xl bg-gray-50 p-4">
                                    <p class="text-xs font-medium text-gray-500">IA attendance</p>
                                    <p class="mt-1 text-xl font-bold text-gray-900">{{ $record->marks->attendance ?? '—' }}</p>
                                </div>
                                <div class="rounded-xl bg-indigo-50 p-4">
                                    <p class="text-xs font-medium text-indigo-600">IA total</p>
                                    <p class="mt-1 text-xl font-bold text-indigo-800">{{ $record->marks->total ?? '—' }}</p>
                                </div>
                                <div class="rounded-xl bg-gray-50 p-4">
                                    <p class="text-xs font-medium text-gray-500">Tutorial activity</p>
                                    <p class="mt-1 text-xl font-bold text-gray-900">{{ $record->marks->tute_ca ?? '—' }}</p>
                                </div>
                                <div class="rounded-xl bg-gray-50 p-4">
                                    <p class="text-xs font-medium text-gray-500">Tutorial attendance</p>
                                    <p class="mt-1 text-xl font-bold text-gray-900">{{ $record->marks->tute_attendance ?? '—' }}</p>
                                </div>
                                <div class="rounded-xl bg-indigo-50 p-4">
                                    <p class="text-xs font-medium text-indigo-600">Grand total</p>
                                    <p class="mt-1 text-xl font-bold text-indigo-800">{{ $record->marks->grand_total ?? '—' }}</p>
                                </div>
                            </div>
                        @else
                            <p class="px-5 py-5 text-sm text-gray-500 sm:px-6">IA marks have not been recorded for this paper.</p>
                        @endif
                    </section>
                @endforeach
            </div>
        @else
            <div class="space-y-4">
                @foreach($papers as $record)
                    <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-100 px-5 py-4 sm:px-6">
                            <h3 class="text-base font-bold text-gray-900 sm:text-lg">{{ $record->paper->name }}</h3>
                            <p class="mt-1 text-sm text-gray-500">{{ $record->paper->code }} <span class="mx-1">·</span> {{ $record->paper->paper_type }}</p>
                        </div>

                        @if($record->attendance->isNotEmpty())
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                        <tr>
                                            <th class="px-5 py-3 sm:px-6">Month</th>
                                            <th class="px-5 py-3">Lecture<br><span class="normal-case font-normal">Held / Present</span></th>
                                            <th class="px-5 py-3">Tutorial<br><span class="normal-case font-normal">Held / Present</span></th>
                                            <th class="px-5 py-3">Practical<br><span class="normal-case font-normal">Held / Present</span></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        @foreach($record->attendance as $month)
                                            <tr class="hover:bg-gray-50">
                                                <td class="whitespace-nowrap px-5 py-3 font-medium text-gray-800 sm:px-6">{{ \Carbon\Carbon::parse($month['label'] . '-01')->format('M Y') }}</td>
                                                <td class="px-5 py-3 text-gray-700">{{ $month['lecture_working_days'] }} / {{ $month['lecture_present_days'] }}</td>
                                                <td class="px-5 py-3 text-gray-700">{{ $month['tute_working_days'] }} / {{ $month['tute_present_days'] }}</td>
                                                <td class="px-5 py-3 text-gray-700">{{ $month['practical_working_days'] }} / {{ $month['practical_present_days'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <p class="px-5 py-5 text-sm text-gray-500 sm:px-6">Attendance has not been recorded for this paper.</p>
                        @endif
                    </section>
                @endforeach
            </div>
        @endif
    @else
        <div class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center shadow-sm">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-indigo-50 text-indigo-600">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6v6l4 2m5-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
            </div>
            <h2 class="mt-4 text-lg font-semibold text-gray-900">Select a semester to begin</h2>
            <p class="mt-1 text-sm text-gray-500">Choose a period above and click “View history” to load its paper-wise records.</p>
        </div>
    @endif
</div>
