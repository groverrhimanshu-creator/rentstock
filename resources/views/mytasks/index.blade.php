@extends('layouts.app')
@section('title', 'My Requests')
@section('content')
<div class="pg"><h2>My requests<small>Tell us about an issue, or ask for a replacement, a return or new assets</small></h2></div>
@if ($errors->any())<div class="msg bad">{{ $errors->first() }}</div>@endif
<div class="cd"><h3>New request</h3>
    <form method="post" action="{{ route('mytasks.store') }}" class="fg" autocomplete="off">@csrf
        <label class="f"><span>What is it about? *</span><select name="purpose" required><option value="">Select</option>@foreach (\App\Support\TaskMeta::PURPOSES as $o)<option @selected(old('purpose') === $o)>{{ $o }}</option>@endforeach</select></label>
        <label class="f"><span>Priority *</span><select name="priority" required>@foreach (\App\Support\TaskMeta::PRIORITIES as $o)<option @selected(old('priority', 'Normal') === $o)>{{ $o }}</option>@endforeach</select></label>
        <label class="f"><span>Needed by *</span><input type="date" name="due_date" value="{{ old('due_date', $today) }}" min="{{ $today }}" required></label>
        <label class="f" style="grid-column:1/-1"><span>Notes *</span><textarea name="notes" rows="3" maxlength="1000" required placeholder="Write the details: barcode of the item, what went wrong, what you need">{{ old('notes') }}</textarea></label>
        <div><button class="ab solid">Send request</button></div>
    </form>
</div>
<div class="cd"><h3>Your requests</h3>
    <div class="tkl">
    @forelse ($rows as $r)
        @php($late = $r->status === 'open' && $r->due_date < $today)
        <div class="tkr {{ $late ? 'late' : '' }}" data-tka>
            <div class="tkt"><b>{{ \App\Support\TaskMeta::no($r->id) }} · {{ $r->purpose ?: $r->title }}</b><small>@if ($r->status === 'done')Close remark: {{ $r->close_note ?: '-' }} · @endif Needed by {{ \Carbon\Carbon::parse($r->due_date)->format('d/m/Y') }} · {{ $r->notes }}</small></div>
            <span class="pill {{ \App\Support\TaskMeta::priorityPill((string) $r->priority) }}">{{ $r->priority }}</span>
            @if ($r->status === 'done')<span class="pill ok">Done {{ \Carbon\Carbon::parse($r->done_at)->format('d/m/Y') }}</span>
            @else
                <div class="tka-btns">
                    <button type="button" class="ab sm solid" data-p="done">Mark done</button>
                    <a class="ab sm" href="{{ route('mytasks.edit', $r->id) }}">Edit</a>
                </div>
                <form class="tkp" data-panel="done" method="post" action="{{ route('mytasks.done', $r->id) }}" hidden>@csrf
                    <label class="f"><span>Note (required)</span><input name="note" maxlength="500" required placeholder="For example: the issue is solved"></label>
                    <div class="tkp-go"><button class="ab sm solid">Mark as done</button><button type="button" class="ab sm" data-close>Cancel</button></div>
                </form>
            @endif
        </div>
    @empty
        <p class="hint">You have not sent any request yet.</p>
    @endforelse
    </div>
</div>
<script>
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-p],[data-close]');
    if (!b) { return; }
    var box = b.closest('[data-tka]');
    if (!box) { return; }
    var want = b.hasAttribute('data-close') ? '' : b.getAttribute('data-p');
    box.querySelectorAll('.tkp').forEach(function (f) {
        var show = want !== '' && f.getAttribute('data-panel') === want && f.hidden;
        f.hidden = !show;
        if (show) { var i = f.querySelector('input'); if (i) { i.focus(); } }
    });
});
</script>
@endsection
