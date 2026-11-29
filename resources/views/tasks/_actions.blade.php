{{-- Buttons of one open task: Done / Reschedule open a small form below the row, Edit goes to the edit page. Needs $tk, $today; optional $canEditTask. --}}
@php($tid = $tk->id)
<div class="tka" data-tka>
    <div class="tka-btns">
        <button type="button" class="ab sm solid" data-p="done">Done</button>
        <button type="button" class="ab sm" data-p="move">Reschedule</button>
        @if (!empty($canEditTask))<a class="ab sm" href="{{ route('tasks.edit', $tid) }}">Edit</a>@endif
    </div>
    <form class="tkp" data-panel="done" method="post" action="{{ route('tasks.done', $tid) }}" hidden>@csrf
        <label class="f"><span>What was done? (required)</span><input name="note" maxlength="500" required placeholder="Write a short note"></label>
        <div class="tkp-go"><button class="ab sm solid">Mark as done</button><button type="button" class="ab sm" data-close>Cancel</button></div>
    </form>
    <form class="tkp" data-panel="move" method="post" action="{{ route('tasks.reschedule', $tid) }}" hidden>@csrf
        <label class="f"><span>New date</span><input type="date" name="due_date" required value="{{ \Carbon\Carbon::parse(max($tk->due_date, $today))->addDay()->toDateString() }}"></label>
        <label class="f"><span>Reason (required)</span><input name="note" maxlength="500" required placeholder="Why is it moved?"></label>
        <div class="tkp-go"><button class="ab sm solid">Move task</button><button type="button" class="ab sm" data-close>Cancel</button></div>
    </form>
</div>
@once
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
@endonce
