@extends('layouts.app')
@section('title', 'Edit task')
@section('content')
<div class="pg"><h2>Edit task {{ \App\Support\TaskMeta::no($t->id) }}</h2><a class="ab" href="{{ route('tasks.index') }}">Back</a></div>
@if ($errors->any())<div class="msg bad">{{ $errors->first() }}</div>@endif
<div class="cd">
    <form method="post" action="{{ route('tasks.update', $t->id) }}" class="fg" autocomplete="off">@csrf @method('PUT')
        <label class="f"><span>Customer *</span><select name="customer_id" required><option value="">Select customer</option>@foreach ($customers as $cu)<option value="{{ $cu->id }}" @selected((string) old('customer_id', $t->customer_id) === (string) $cu->id)>{{ $cu->name }}</option>@endforeach</select></label>
        <label class="f"><span>Purpose of task *</span><select name="purpose" required><option value="">Select purpose</option>@foreach (\App\Support\TaskMeta::PURPOSES as $o)<option @selected(old('purpose', $t->purpose) === $o)>{{ $o }}</option>@endforeach</select></label>
        <label class="f"><span>Priority *</span><select name="priority" required>@foreach (\App\Support\TaskMeta::PRIORITIES as $o)<option @selected(old('priority', $t->priority ?: 'Normal') === $o)>{{ $o }}</option>@endforeach</select></label>
        <label class="f"><span>Due date *</span><input type="date" name="due_date" value="{{ old('due_date', $t->due_date) }}" required></label>
        @if ($staff->count())
            <label class="f"><span>Assign to</span><select name="assigned_to"><option value="all" @selected((string) old('assigned_to', (int) $t->assigned_all === 1 ? 'all' : $t->user_id) === 'all')>All (everybody on the team)</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected((int) $t->assigned_all === 0 && (int) old('assigned_to', $t->user_id) === (int) $s->id)>{{ $s->name }} - {{ $s->role === 'admin' ? 'Admin' : 'SubAdmin' }}</option>@endforeach</select></label>
        @endif
        <label class="f" style="grid-column:span 2"><span>Task title</span><input name="title" value="{{ old('title', $t->title) }}" maxlength="200"></label>
        <label class="f" style="grid-column:1/-1"><span>Notes *</span><textarea name="notes" rows="3" maxlength="1000" required>{{ old('notes', $t->notes) }}</textarea></label>
        <div class="rowx"><button class="ab solid">Save</button><a class="ab" href="{{ route('tasks.index') }}">Cancel</a></div>
    </form>
</div>
@endsection
