{{-- Formlardaki proje seçimi: $projects (Project::listOf), $selected, isteğe bağlı $hint. Projesi olmayan kullanıcıda görünmez. --}}
@if ($projects->isNotEmpty())
    @php($projectId = \App\View\OldInput::text('project_id', $selected))
    <x-ui.select name="project_id" :label="__('projects.transaction.label')" :hint="$hint ?? null">
        <option value="">{{ __('projects.transaction.none') }}</option>
        @foreach ($projects as $project)
            <option value="{{ $project->id }}" @selected($projectId === (string) $project->id)>{{ $project->name }}@if ($project->isFinished()) ({{ __('projects.finished') }})@endif</option>
        @endforeach
    </x-ui.select>
@endif
