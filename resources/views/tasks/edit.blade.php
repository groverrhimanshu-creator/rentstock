@extends('layouts.app')
@section('title', 'Edit task')
@section('content')
<div class="pg"><h2>Edit task {{ \App\Support\TaskMeta::no($t->id) }}</h2><a class="ab" href="{{ route('tasks.index') }}">Back</a></div>
@if ($errors->any())<div class="msg bad">{{ $errors->first() }}</div>@endif
<div class="cd">
    <form method="post" action="{{ route('tasks.update', $t->id) }}" class="fg" autocomplete="off">@csrf @method('PUT')
        @php($isInt = old('task_for', $t->task_for ?? 'customer') === 'internal')
        <label class="f"><span>Task is for *</span><select name="task_for"><option value="customer" @selected(!$isInt)>A customer</option><option value="internal" @selected($isInt)>Internal team (no customer)</option></select></label>
        <label class="f" data-for="customer"><span>Customer *</span><select name="customer_id" required><option value="">Select customer</option>@foreach ($customers as $cu)<option value="{{ $cu->id }}" @selected((string) old('customer_id', $t->customer_id) === (string) $cu->id)>{{ $cu->name }}</option>@endforeach</select></label>
        <label class="f"><span>Purpose of task *</span><select name="purpose" required><option value="">Select purpose</option>@foreach (($isInt ? \App\Support\TaskMeta::INTERNAL_PURPOSES : \App\Support\TaskMeta::PURPOSES) as $o)<option @selected(old('purpose', $t->purpose) === $o)>{{ $o }}</option>@endforeach</select></label>
        <label class="f" data-for="internal" hidden><span>Item (name, barcode or serial)</span><input name="item_ref" data-url="{{ route('tasks.items') }}" value="{{ old('item_ref', $t->item_ref) }}" maxlength="150" placeholder="Optional: which item is this about"></label>
        <label class="f"><span>Priority *</span><select name="priority" required>@foreach (\App\Support\TaskMeta::PRIORITIES as $o)<option @selected(old('priority', $t->priority ?: 'Normal') === $o)>{{ $o }}</option>@endforeach</select></label>
        <label class="f"><span>Due date *</span><input type="date" name="due_date" value="{{ old('due_date', $t->due_date) }}" required></label>
        @if ($staff->count())
            <label class="f"><span>Assign to</span><select name="assigned_to"><option value="all" @selected((string) old('assigned_to', (int) $t->assigned_all === 1 ? 'all' : $t->user_id) === 'all')>All (everybody on the team)</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected((int) $t->assigned_all === 0 && (int) old('assigned_to', $t->user_id) === (int) $s->id)>{{ $s->name }} - {{ $s->role === 'admin' ? 'Admin' : 'SubAdmin' }}</option>@endforeach</select></label>
        @endif
        <label class="f" style="grid-column:span 2"><span>Task title</span><input name="title" value="{{ old('title', $t->title) }}" maxlength="200"></label>
        <label class="f" style="grid-column:1/-1"><span>Notes *</span><textarea name="notes" rows="3" maxlength="1000" required>{{ old('notes', $t->notes) }}</textarea></label>
        <div class="rowx"><button class="ab solid">Save</button><a class="ab" href="{{ route('tasks.index') }}">Cancel</a></div>
    </form>
<script>
(function () {
    var f = document.currentScript.previousElementSibling.closest('form') || document.currentScript.parentNode, tf = f.querySelector('[name=task_for]');
    if (!tf) { return; }
    var cust = f.querySelectorAll('[data-for=customer]'), inte = f.querySelectorAll('[data-for=internal]'), pu = f.querySelector('[name=purpose]'), cu = f.querySelector('[name=customer_id]');
    var P = { customer: {!! json_encode(\App\Support\TaskMeta::PURPOSES) !!}, internal: {!! json_encode(\App\Support\TaskMeta::INTERNAL_PURPOSES) !!} };
    function apply(keep) {
        var k = tf.value === 'internal' ? 'internal' : 'customer', cur = pu.value;
        cust.forEach(function (e) { e.hidden = k !== 'customer'; }); inte.forEach(function (e) { e.hidden = k !== 'internal'; });
        cu.required = k === 'customer';
        pu.innerHTML = '<option value="">Select purpose</option>' + P[k].map(function (x) { return '<option' + (x === cur ? ' selected' : '') + '>' + x + '</option>'; }).join('');
    }
    tf.addEventListener('change', apply); apply();
})();
</script>
</div>
<script src="{{ \App\Support\Assets::url('assets/taskitem.js') }}"></script>
@endsection
