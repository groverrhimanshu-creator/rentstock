@extends('layouts.app')
@section('title', 'Edit request')
@section('content')
<div class="pg"><h2>Edit request</h2><a class="ab" href="{{ route('mytasks.index') }}">Back</a></div>
@if ($errors->any())<div class="msg bad">{{ $errors->first() }}</div>@endif
<div class="cd">
    <form method="post" action="{{ route('mytasks.update', $t->id) }}" class="fg" autocomplete="off">@csrf @method('PUT')
        <label class="f"><span>What is it about? *</span><select name="purpose" required>@foreach (\App\Support\TaskMeta::PURPOSES as $o)<option @selected(old('purpose', $t->purpose) === $o)>{{ $o }}</option>@endforeach</select></label>
        <label class="f"><span>Priority *</span><select name="priority" required>@foreach (\App\Support\TaskMeta::PRIORITIES as $o)<option @selected(old('priority', $t->priority ?: 'Normal') === $o)>{{ $o }}</option>@endforeach</select></label>
        <label class="f"><span>Needed by *</span><input type="date" name="due_date" value="{{ old('due_date', $t->due_date) }}" required></label>
        <label class="f" style="grid-column:1/-1"><span>Notes *</span><textarea name="notes" rows="3" maxlength="1000" required>{{ old('notes', $t->notes) }}</textarea></label>
        <div class="rowx"><button class="ab solid">Save</button><a class="ab" href="{{ route('mytasks.index') }}">Cancel</a></div>
    </form>
</div>
@endsection
