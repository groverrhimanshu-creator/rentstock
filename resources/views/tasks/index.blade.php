@extends('layouts.app')
@section('title', 'Tasks')
@section('content')
@php
$can = fn ($a) => \App\Support\Perm::has('tasks.' . $a);
$team_on = \App\Support\Features::taskAssign();
$qs = ['scope' => $scope, 'who' => $who ?: null];
$th = function ($key, $label, $cls = '') use ($sort, $dir, $f, $qs) { $nd = $sort === $key && $dir === 'asc' ? 'desc' : 'asc'; $url = route('tasks.index', array_filter($qs + ['f' => $f, 'sort' => $key, 'dir' => $nd])); return '<th' . ($cls ? ' class="' . $cls . '"' : '') . '><a href="' . e($url) . '" style="color:inherit;text-decoration:none;white-space:nowrap">' . e($label) . ($sort === $key ? ($dir === 'asc' ? ' ▲' : ' ▼') : ' <span style="opacity:.35">↕</span>') . '</a></th>'; };
@endphp
<div class="pg"><h2>Tasks<small>A task still open after its due date shows in red, here and on the dashboard</small></h2><div class="rowx"><a class="ab" href="{{ route('tasks.export') }}">Download task list</a>@if ($manager || \App\Support\Perm::isAdmin())<a class="ab" href="{{ route('tasks.history') }}">Task history report</a>@endif</div></div>
@if ($errors->any())<div class="msg bad">{{ $errors->first() }}</div>@endif
@if ($can('create'))
<div class="cd"><h3>Add a task</h3>
    <form method="post" action="{{ route('tasks.store') }}" class="fg" autocomplete="off">@csrf
        <label class="f"><span>Task is for *</span><select name="task_for"><option value="customer" @selected(old('task_for', 'customer') === 'customer')>A customer</option><option value="internal" @selected(old('task_for') === 'internal')>Internal team (no customer)</option></select></label>
        <label class="f" data-for="customer"><span>Customer *</span><select name="customer_id" required><option value="">Select customer</option>@foreach ($customers as $cu)<option value="{{ $cu->id }}" @selected((string) old('customer_id') === (string) $cu->id)>{{ $cu->name }}</option>@endforeach</select></label>
        <label class="f"><span>Purpose of task *</span><select name="purpose" required><option value="">Select purpose</option>@foreach ((old('task_for') === 'internal' ? \App\Support\TaskMeta::INTERNAL_PURPOSES : \App\Support\TaskMeta::PURPOSES) as $o)<option @selected(old('purpose') === $o)>{{ $o }}</option>@endforeach</select></label>
        <label class="f" data-for="internal" hidden><span>Item (name, barcode or serial)</span><input name="item_ref" data-url="{{ route('tasks.items') }}" value="{{ old('item_ref') }}" maxlength="150" placeholder="Optional: which item is this about"></label>
        <label class="f"><span>Priority *</span><select name="priority" required>@foreach (\App\Support\TaskMeta::PRIORITIES as $o)<option @selected(old('priority', 'Normal') === $o)>{{ $o }}</option>@endforeach</select></label>
        <label class="f"><span>Due date *</span><input type="date" name="due_date" value="{{ old('due_date', $today) }}" required></label>
        @if ($manager)
            <label class="f"><span>Assign to</span><select name="assigned_to"><option value="all" @selected(old('assigned_to', 'all') === 'all')>All (everybody on the team)</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected((string) old('assigned_to', 'all') === (string) $s->id)>{{ $s->name }}{{ $s->id === $me ? ' (me)' : '' }} - {{ $s->role === 'admin' ? 'Admin' : 'SubAdmin' }}</option>@endforeach</select></label>
        @endif
        <label class="f" style="grid-column:span 2"><span>Task title (optional)</span><input name="title" value="{{ old('title') }}" maxlength="200" placeholder="Left empty, the purpose and customer are used"></label>
        <label class="f" style="grid-column:1/-1"><span>Notes *</span><textarea name="notes" rows="2" maxlength="1000" required placeholder="Write the details of the task">{{ old('notes') }}</textarea></label>
        <div><button class="ab solid">Add task</button></div>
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
@endif
<div class="cd">
    @if ($team_on)
    <div class="tabsx">
        <a href="{{ route('tasks.index', ['scope' => 'mine']) }}" aria-selected="{{ $scope === 'mine' ? 'true' : 'false' }}">Given to me</a>
        <a href="{{ route('tasks.index', ['scope' => 'given']) }}" aria-selected="{{ $scope === 'given' ? 'true' : 'false' }}">Given by me</a>
        @if ($manager)<a href="{{ route('tasks.index', ['scope' => 'all']) }}" aria-selected="{{ $scope === 'all' ? 'true' : 'false' }}">Everybody</a>@endif
    </div>
    @endif
    @if ($who)<p class="hint">Showing the tasks of <b>{{ optional($team->firstWhere('id', $who))->name }}</b>. <a href="{{ route('tasks.index', ['scope' => 'all']) }}">Show everybody</a></p>@endif
    <div class="tabsx">
        @foreach (['open' => 'Open', 'overdue' => 'Overdue', 'today' => 'Due today', 'done' => 'Done'] as $k => $label)
            <a href="{{ route('tasks.index', array_filter($qs + ['f' => $k])) }}" aria-selected="{{ $f === $k ? 'true' : 'false' }}">{{ $label }} ({{ $n[$k] }})</a>
        @endforeach
    </div>
    <div class="tw"><table class="t">
        <thead><tr>{!! $th('task', 'Task') !!}{!! $th('customer', 'Customer') !!}{!! $th('priority', 'Priority') !!}@if ($team_on){!! $th('for', 'For') !!}{!! $th('by', 'Given by') !!}@endif{!! $th('due', 'Due') !!}{!! $th('status', 'Status') !!}<th></th></tr></thead>
        <tbody>
            @forelse ($rows as $r)
                @php($late = $r->status === 'open' && $r->due_date < $today)
                @php($days = (int) \Carbon\Carbon::parse($r->due_date)->diffInDays(\Carbon\Carbon::parse($today)))
                @php($mineOrBoss = $manager || (int) $r->created_by === $me || (int) $r->user_id === $me)
                <tr @if ($late) style="background:rgba(179,38,30,.07)" @endif>
                    <td><small class="hint"><b>{{ \App\Support\TaskMeta::no($r->id) }}</b></small><br><b>{{ $r->title }}</b>@if ($r->purpose)<br><small class="hint">{{ $r->purpose }}</small>@endif @if ($r->notes)<br><small class="hint">{{ $r->notes }}</small>@endif @if ($r->status === 'done')<br><small class="hint" style="color:#1E7A3B"><b>Close remark:</b> {{ $r->close_note ?: '-' }}</small>@endif @if ($r->moved > 0)<br><small class="hint">moved {{ $r->moved }} time{{ $r->moved === 1 ? '' : 's' }}</small>@endif</td>
                    <td>@if (($r->task_for ?? 'customer') === 'internal')<span class="pill info">Internal</span>@if ($r->item_ref)<br><small class="hint">{{ $r->item_ref }}</small>@endif @else{{ $r->customer ?: '-' }}@endif</td><td><span class="pill {{ \App\Support\TaskMeta::priorityPill((string) $r->priority) }}">{{ $r->priority ?: 'Normal' }}</span></td>
                    @if ($team_on)<td>{{ (int) $r->assigned_all === 1 ? 'Everybody' : ((int) $r->assigned_all === 2 ? 'All admins' : ((int) $r->user_id === $me ? 'Me' : $r->assignee)) }}</td>
                    <td>{{ (int) $r->created_by === $me ? 'Me' : ($r->giver ?? '-') }}</td>@endif
                    <td>{{ \Carbon\Carbon::parse($r->due_date)->format('d/m/Y') }}</td>
                    <td>
                        @if ($r->status === 'done')<span class="pill ok">Done {{ \Carbon\Carbon::parse($r->done_at)->format('d/m/Y') }}</span>
                        @elseif ($late)<span class="pill bad" style="background:#B3261E;color:#fff">Overdue by {{ $days }} day{{ $days === 1 ? '' : 's' }}</span>
                        @elseif ($r->due_date === $today)<span class="pill warn">Due today</span>
                        @else<span class="pill info">In {{ $days }} day{{ $days === 1 ? '' : 's' }}</span>@endif
                    </td>
                    <td>
                        <div class="rowx" style="flex-wrap:wrap;gap:6px">
                            @if ($can('edit'))
                                @if ($r->status === 'open')
                                    @include('tasks._actions', ['tk' => $r, 'today' => $today, 'canEditTask' => $mineOrBoss])
                                @else
                                    <form method="post" action="{{ route('tasks.reopen', $r->id) }}" style="margin:0">@csrf<button class="ab sm">Open again</button></form>
                                @endif
                            @endif
                            @if ($can('delete') && $mineOrBoss)@include('partials.delete-btn', ['action' => route('tasks.destroy', $r->id), 'what' => 'task', 'cls' => 'sm'])@endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td class="empty" colspan="{{ $team_on ? 8 : 6 }}">{{ $f === 'done' ? 'Nothing done yet' : 'No tasks here' }}</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @include('partials.pager')
</div>
@if ($manager)
<div class="cd"><h3>Who has what</h3>
    <div class="tw"><table class="t">
        <thead><tr><th>Person</th><th class="num">Open</th><th class="num">Overdue</th><th class="num">Due today</th><th class="num">Done</th></tr></thead>
        <tbody>
            @foreach ($team as $m)
                <tr class="clk" data-href="{{ route('tasks.index', ['scope' => 'all', 'who' => $m->id]) }}">
                    <td><b>{{ $m->name }}</b> <small class="hint">{{ $m->role === 'admin' ? 'Admin' : 'SubAdmin' }}{{ $m->id === $me ? ' (me)' : '' }}</small></td>
                    <td class="num">{{ $m->n_open }}</td>
                    <td class="num" @if ($m->n_late > 0) style="color:#B3261E;font-weight:700" @endif>{{ $m->n_late }}</td>
                    <td class="num">{{ $m->n_today }}</td><td class="num">{{ $m->n_done }}</td>
                </tr>
            @endforeach
        </tbody>
    </table></div>
    <p class="hint">Click a person to see their tasks.</p>
</div>
@endif
<script src="{{ \App\Support\Assets::url('assets/taskitem.js') }}"></script>
@endsection
