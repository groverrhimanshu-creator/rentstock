<?php

namespace App\Http\Controllers;

use App\Support\Features;
use App\Support\Perm;
use App\Support\TaskMeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/*
 * Tasks with due dates. Everybody has a list of the tasks given to them. Whoever has "My tasks > Manage" (the Admin always) can also give a task
 * to another login and see everybody's tasks. user_id = who has to do it, created_by = who gave it.
 * Done / move: the one who has to do it, the one who gave it, or a manager. Edit / delete: the one who gave it, or a manager.
 */
class TasksController extends Controller
{
    private function task(Request $request, int $id, bool $owner = false)
    {
        $t = DB::table('tasks')->where('id', $id)->first();
        abort_unless($t, 404);
        $me = $request->user()->id;
        $ok = Perm::has('tasks.manage') || (int) $t->created_by === $me || (!$owner && ((int) $t->user_id === $me || TaskMeta::shared($t, $request->user())));
        abort_unless($ok, 403, 'This task is not yours.');
        return $t;
    }

    /* One line of the history of a task: who did what, when, and the reason they wrote. */
    private function event(Request $request, $task, string $action, ?string $note = null, ?string $from = null, ?string $to = null): void
    {
        DB::table('task_events')->insert(['task_id' => $task->id, 'title' => mb_substr((string) $task->title, 0, 200), 'user_id' => $request->user()->id, 'for_user_id' => $task->user_id,
            'action' => $action, 'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null, 'from_date' => $from, 'to_date' => $to, 'created_at' => now()]);
    }

    private function date(?string $d): ?string
    {
        return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)) ? $d : null;
    }

    private function staff()
    {
        return DB::table('users')->whereIn('role', ['admin', 'subadmin'])->where('active', 1)->orderBy('name')->get(['id', 'name', 'role']);
    }

    /* Who a task is given to: [user id, assigned_all]. Only the managers may choose somebody else, or "all" (everybody on the team). */
    private function assignee(Request $request): ?array
    {
        $me = $request->user()->id;
        $raw = (string) $request->input('assigned_to', (string) $me);
        if (!Perm::has('tasks.manage')) {
            return [$me, 0];
        }
        if ($raw === 'all') {
            return [$me, 1];
        }
        $to = (int) $raw;
        if ($to === $me) {
            return [$me, 0];
        }
        return $this->staff()->contains('id', $to) ? [$to, 0] : null;
    }

    /* The checks every task needs: who it is for (a customer or the internal team), purpose, priority and notes. Returns [data, error]. */
    private function core(Request $request): array
    {
        $internal = $request->input('task_for') === 'internal';
        $cid = null;
        $ref = null;
        if ($internal) {
            $purpose = (string) $request->input('purpose', '');
            if (!in_array($purpose, TaskMeta::INTERNAL_PURPOSES, true)) {
                return [null, 'Choose the purpose of the task: Repair, Purchase or Other.'];
            }
            $ref = trim((string) $request->input('item_ref', ''));
            $ref = $ref !== '' ? mb_substr($ref, 0, 150) : null;
        } else {
            $cid = (int) $request->input('customer_id');
            if (!$cid || !DB::table('customers')->where('id', $cid)->exists()) {
                return [null, 'Choose the customer this task is for.'];
            }
            $purpose = (string) $request->input('purpose', '');
            if (!in_array($purpose, TaskMeta::PURPOSES, true)) {
                return [null, 'Choose the purpose of the task.'];
            }
        }
        $priority = (string) $request->input('priority', '');
        if (!in_array($priority, TaskMeta::PRIORITIES, true)) {
            return [null, 'Choose the priority of the task.'];
        }
        $notes = trim((string) $request->input('notes', ''));
        if ($notes === '') {
            return [null, 'Notes are required. Write the details of the task.'];
        }
        $title = trim((string) $request->input('title', ''));
        if ($title === '') {
            $title = $purpose . ' - ' . ($internal ? ($ref ?: 'Internal') : (string) DB::table('customers')->where('id', $cid)->value('name'));
        }
        return [['customer_id' => $cid, 'task_for' => $internal ? 'internal' : 'customer', 'item_ref' => $ref, 'purpose' => $purpose, 'priority' => $priority, 'notes' => mb_substr($notes, 0, 1000), 'title' => mb_substr($title, 0, 200)], null];
    }

    public function index(Request $request)
    {
        $today = now()->toDateString();
        $me = $request->user()->id;
        $manager = Perm::has('tasks.manage');
        $scope = in_array($request->query('scope'), ['mine', 'given', 'all'], true) ? $request->query('scope') : ($manager && Features::taskAssign() ? 'all' : 'mine');
        if ($scope === 'all' && !$manager) {
            $scope = 'mine';
        }
        $who = $manager && $scope === 'all' ? (int) $request->query('who', 0) : 0;
        $f = in_array($request->query('f'), ['open', 'overdue', 'today', 'done'], true) ? $request->query('f') : 'open';

        $base = function () use ($scope, $me, $who) {
            $q = DB::table('tasks as k');
            if ($scope === 'mine') {
                TaskMeta::visible($q, request()->user(), 'k');
            } elseif ($scope === 'given') {
                $q->where('k.created_by', $me)->where('k.user_id', '!=', $me);
            } elseif ($who) {
                $q->where('k.user_id', $who);
            }
            return $q;
        };
        $q = $base()->leftJoin('users as u', 'u.id', '=', 'k.user_id')->leftJoin('users as g', 'g.id', '=', 'k.created_by')->leftJoin('customers as cu', 'cu.id', '=', 'k.customer_id')
            ->select('k.*', 'u.name as assignee', 'g.name as giver', 'cu.name as customer')
            ->selectRaw("(select e.note from task_events e where e.task_id = k.id and e.action = 'done' order by e.id desc limit 1) as close_note");
        if ($f === 'done') {
            $q->where('k.status', 'done')->orderByDesc('k.done_at');
        } else {
            $q->where('k.status', 'open');
            if ($f === 'overdue') {
                $q->where('k.due_date', '<', $today);
            } elseif ($f === 'today') {
                $q->where('k.due_date', $today);
            }
            $q->orderBy('k.due_date')->orderByRaw("field(k.priority, 'Urgent', 'High', 'Normal', 'Low')")->orderBy('k.id');
        }
        // Column sorting (click a heading). Overrides the default order above.
        $cols = ['no' => 'k.id', 'task' => 'k.title', 'customer' => "coalesce(cu.name, 'Internal')", 'priority' => "field(k.priority, 'Urgent', 'High', 'Normal', 'Low')", 'for' => "if(k.assigned_all > 0, 'Everybody', u.name)",
            'by' => 'g.name', 'due' => 'k.due_date', 'status' => 'k.status'];
        $sort = array_key_exists((string) $request->query('sort'), $cols) ? (string) $request->query('sort') : '';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        if ($sort !== '') {
            $q->reorder()->orderByRaw($cols[$sort] . ' ' . $dir)->orderBy('k.id');
        }
        $n = [
            'open' => $base()->where('k.status', 'open')->count(),
            'overdue' => $base()->where('k.status', 'open')->where('k.due_date', '<', $today)->count(),
            'today' => $base()->where('k.status', 'open')->where('k.due_date', $today)->count(),
            'done' => $base()->where('k.status', 'done')->count(),
        ];

        $team = collect();
        if ($manager) {
            $team = DB::table('users as u')->whereIn('u.role', ['admin', 'subadmin'])->where('u.active', 1)->orderBy('u.name')
                ->selectRaw("u.id, u.name, u.role,
                    (select count(*) from tasks k where k.user_id = u.id and k.status = 'open') as n_open,
                    (select count(*) from tasks k where k.user_id = u.id and k.status = 'open' and k.due_date < ?) as n_late,
                    (select count(*) from tasks k where k.user_id = u.id and k.status = 'open' and k.due_date = ?) as n_today,
                    (select count(*) from tasks k where k.user_id = u.id and k.status = 'done') as n_done", [$today, $today])->get();
        }
        return view('tasks.index', ['sort' => $sort, 'dir' => $dir, 'rows' => $q->paginate(25)->withQueryString(), 'f' => $f, 'n' => $n, 'today' => $today, 'scope' => $scope, 'who' => $who,
            'customers' => DB::table('customers')->orderBy('name')->get(['id', 'name']), 'manager' => $manager, 'team' => $team, 'staff' => $manager ? $this->staff() : collect(), 'me' => $me]);
    }

    /* Suggestions for the Item box of an internal task: barcoded pieces (barcode, serial, item, config) and items, matched on what was typed. */
    public function items(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 1) {
            return response()->json([]);
        }
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        $prefix = \App\Support\Barcodes::prefix();
        $out = [];
        // "KPI", "KPI6000" or "6000": the prefix is dropped and the rest matches the start of a barcode number
        $digits = preg_replace('/\s+/', '', strtoupper($q));
        $pre = strtoupper($prefix);
        if ($pre !== '' && strncmp($digits, $pre, strlen($pre)) === 0) {
            $digits = substr($digits, strlen($pre));
        }
        $onlyPrefix = $pre !== '' && strtoupper(preg_replace('/\s+/', '', $q)) === $pre;
        $pieces = DB::table('devices as d')->join('items as i', 'i.id', '=', 'd.item_id')
            ->where(function ($w) use ($like, $digits, $onlyPrefix) {
                if ($onlyPrefix) {
                    $w->whereRaw('1 = 1');
                    return;
                }
                $w->where('d.brand_tag', 'like', $like)->orWhere('i.name', 'like', $like)->orWhere('d.config', 'like', $like);
                if ($digits !== '' && ctype_digit($digits)) {
                    $w->orWhereRaw('cast(d.code as char) like ?', [$digits . '%']);
                }
            })->orderByDesc('d.code')->limit(12)->get(['d.code', 'd.brand_tag', 'd.config', 'i.name']);
        foreach ($pieces as $p) {
            $out[] = ['v' => $prefix . $p->code . ' · ' . $p->name . ($p->brand_tag ? ' · ' . $p->brand_tag : ''), 't' => $prefix . $p->code . ' · ' . $p->name, 's' => trim(($p->brand_tag ? 'Serial ' . $p->brand_tag . ' · ' : '') . $p->config)];
        }
        foreach (DB::table('items')->where('name', 'like', $like)->orderBy('name')->limit(8)->get(['name']) as $i) {
            $out[] = ['v' => $i->name, 't' => $i->name, 's' => 'Item'];
        }
        return response()->json(array_slice($out, 0, 20));
    }

    /* Download the task list as a CSV: managers get everybody's tasks, everybody else his own (given to him or by him). */
    public function export(Request $request)
    {
        $me = $request->user()->id;
        $f = $request->query('f');
        $q = DB::table('tasks as k')->leftJoin('users as u', 'u.id', '=', 'k.user_id')->leftJoin('users as g', 'g.id', '=', 'k.created_by')
            ->leftJoin('customers as cu', 'cu.id', '=', 'k.customer_id')->select('k.*', 'u.name as assignee', 'g.name as giver', 'cu.name as customer')
            ->selectRaw("(select e.note from task_events e where e.task_id = k.id and e.action = 'done' order by e.id desc limit 1) as close_note")->orderBy('k.status')->orderBy('k.due_date');
        if (!Perm::has('tasks.manage')) {
            $q->where(fn ($w) => $w->where('k.user_id', $me)->orWhere('k.created_by', $me));
        }
        if (in_array($f, ['open', 'done'], true)) {
            $q->where('k.status', $f);
        }
        $rows = $q->get();
        return response()->streamDownload(function () use ($rows) {
            $h = fopen('php://output', 'w');
            fwrite($h, "\xEF\xBB\xBF");
            fputcsv($h, ['Task no', 'Task', 'Customer', 'Task for', 'Item', 'Purpose', 'Priority', 'For', 'Given by', 'Due date', 'Status', 'Done on', 'Times rescheduled', 'Notes', 'Close remark'], ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($h, [TaskMeta::no($r->id), $r->title, $r->customer ?: 'Internal team', ($r->task_for ?? 'customer') === 'internal' ? 'Internal' : 'Customer', $r->item_ref, $r->purpose, $r->priority, $r->assigned_all == 1 ? 'Everybody' : ($r->assigned_all == 2 ? 'All admins' : $r->assignee), $r->giver, date('d/m/Y', strtotime($r->due_date)), $r->status === 'done' ? 'Done' : ($r->due_date < now()->toDateString() ? 'Overdue' : 'Open'),
                    $r->done_at ? date('d/m/Y', strtotime($r->done_at)) : '', $r->moved, $r->notes, $r->close_note], ',', '"', '');
            }
            fclose($h);
        }, 'tasks-' . date('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request)
    {
        $due = $this->date($request->input('due_date'));
        if (!$due) {
            return back()->withInput()->withErrors(['form' => 'Choose a due date.']);
        }
        [$d, $err] = $this->core($request);
        if ($err) {
            return back()->withInput()->withErrors(['form' => $err]);
        }
        $to = $this->assignee($request);
        if (!$to) {
            return back()->withInput()->withErrors(['form' => 'Choose who the task is for.']);
        }
        $newId = DB::table('tasks')->insertGetId($d + ['user_id' => $to[0], 'assigned_all' => $to[1], 'created_by' => $request->user()->id,
            'due_date' => $due, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $this->event($request, DB::table('tasks')->where('id', $newId)->first(), 'added', $d['notes'], null, $due);
        \App\Support\Audit::log('add', 'task', (string) $newId, mb_substr($d['title'], 0, 80) . ' · for ' . ($to[1] ? 'everybody' : DB::table('users')->where('id', $to[0])->value('name')) . ' · due ' . $due);
        return redirect()->route('tasks.index', $to[0] === $request->user()->id ? [] : ['scope' => 'given'])->with('ok', 'Task added');
    }

    public function edit(Request $request, int $id)
    {
        return view('tasks.edit', ['t' => $this->task($request, $id), 'staff' => Perm::has('tasks.manage') ? $this->staff() : collect(),
            'customers' => DB::table('customers')->orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, int $id)
    {
        $t = $this->task($request, $id);
        $due = $this->date($request->input('due_date'));
        if (!$due) {
            return back()->withInput()->withErrors(['form' => 'Choose a due date.']);
        }
        [$d, $err] = $this->core($request);
        if ($err) {
            return back()->withInput()->withErrors(['form' => $err]);
        }
        $to = Perm::has('tasks.manage') ? $this->assignee($request) : [(int) $t->user_id, (int) $t->assigned_all];
        if (!$to) {
            return back()->withInput()->withErrors(['form' => 'Choose who the task is for.']);
        }
        DB::table('tasks')->where('id', $id)->update($d + ['due_date' => $due, 'user_id' => $to[0], 'assigned_all' => $to[1],
            'moved' => $t->moved + ($due !== $t->due_date ? 1 : 0), 'updated_at' => now()]);
        $this->event($request, DB::table('tasks')->where('id', $id)->first(), 'edited', null, $t->due_date, $due);
        return redirect()->route('tasks.index')->with('ok', 'Task updated');
    }

    public function done(Request $request, int $id)
    {
        $t = $this->task($request, $id);
        if (trim((string) $request->input('note', '')) === '') {
            return back()->withErrors(['form' => 'Write a note before marking the task done.']);
        }
        DB::table('tasks')->where('id', $id)->update(['status' => 'done', 'done_at' => now(), 'updated_at' => now()]);
        $this->event($request, $t, 'done', (string) $request->input('note', ''));
        \App\Support\Audit::log('edit', 'task', $id, 'Marked done');
        return back()->with('ok', 'Task marked done');
    }

    public function reopen(Request $request, int $id)
    {
        $t = $this->task($request, $id);
        DB::table('tasks')->where('id', $id)->update(['status' => 'open', 'done_at' => null, 'updated_at' => now()]);
        $this->event($request, $t, 'reopened', (string) $request->input('note', ''));
        return back()->with('ok', 'Task opened again');
    }

    public function reschedule(Request $request, int $id)
    {
        $t = $this->task($request, $id);
        $due = $this->date($request->input('due_date'));
        if (!$due) {
            return back()->withErrors(['form' => 'Choose a valid new date.']);
        }
        $why = trim((string) $request->input('note', ''));
        if ($why === '') {
            return back()->withErrors(['form' => 'Write the reason for moving the task to another date.']);
        }
        DB::table('tasks')->where('id', $id)->update(['due_date' => $due, 'moved' => $t->moved + 1, 'updated_at' => now()]);
        $this->event($request, $t, 'moved', $why, $t->due_date, $due);
        \App\Support\Audit::log('edit', 'task', $id, 'Moved from ' . $t->due_date . ' to ' . $due);
        return back()->with('ok', 'Task moved to ' . \Carbon\Carbon::parse($due)->format('d/m/Y'));
    }

    /* The report: every action on every task, newest first. Only for those who manage tasks (the Admin). */
    public function history(Request $request)
    {
        abort_unless(Perm::has('tasks.manage') || Perm::isAdmin(), 403);
        $who = (int) $request->query('who', 0);
        $act = in_array($request->query('a'), ['added', 'done', 'moved', 'reopened', 'edited'], true) ? $request->query('a') : '';
        $q = DB::table('task_events as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->leftJoin('users as w', 'w.id', '=', 'e.for_user_id')
            ->select('e.*', 'u.name as by_name', 'w.name as for_name');
        if ($who) {
            $q->where(fn ($x) => $x->where('e.user_id', $who)->orWhere('e.for_user_id', $who));
        }
        if ($act) {
            $q->where('e.action', $act);
        }
        if ($from = $this->date($request->query('from'))) {
            $q->whereDate('e.created_at', '>=', $from);
        }
        if ($to = $this->date($request->query('to'))) {
            $q->whereDate('e.created_at', '<=', $to);
        }
        if (trim((string) $request->query('q', '')) !== '') {
            $q->where('e.title', 'like', '%' . trim((string) $request->query('q')) . '%');
        }
        return view('tasks.history', ['rows' => $q->orderByDesc('e.id')->paginate(30)->withQueryString(), 'staff' => $this->staff(), 'who' => $who, 'act' => $act,
            'from' => $from, 'to' => $to, 'q' => trim((string) $request->query('q', ''))]);
    }

    public function destroy(Request $request, int $id)
    {
        $t = $this->task($request, $id, true);
        DB::table('tasks')->where('id', $id)->delete();
        \App\Support\Audit::log('delete', 'task', $id, $t->title);
        return back()->with('ok', 'Task deleted');
    }
}
