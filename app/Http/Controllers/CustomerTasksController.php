<?php

namespace App\Http\Controllers;

use App\Support\TaskMeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/*
 * The customer's own requests (tasks): Technical Issue, Replacement, Return, Issue or assign new assets.
 * A request goes to the Admin(s) at once; the Admin can then give it to a sub-admin or anybody else.
 * The customer sees only the requests made from his company's logins, and can edit them or mark them done with a note.
 */
class CustomerTasksController extends Controller
{
    private function cid(Request $request): int
    {
        $cid = (int) $request->user()->customer_id;
        abort_unless($cid > 0, 403);
        return $cid;
    }

    private function mine(Request $request, int $id)
    {
        $cid = $this->cid($request);
        $t = DB::table('tasks')->where('id', $id)->where('customer_id', $cid)
            ->whereIn('created_by', DB::table('users')->where('customer_id', $cid)->select('id'))->first();
        abort_unless($t, 404);
        return $t;
    }

    private function event($request, $task, string $action, ?string $note = null, ?string $from = null, ?string $to = null): void
    {
        DB::table('task_events')->insert(['task_id' => $task->id, 'title' => mb_substr((string) $task->title, 0, 200), 'user_id' => $request->user()->id, 'for_user_id' => $task->user_id,
            'action' => $action, 'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null, 'from_date' => $from, 'to_date' => $to, 'created_at' => now()]);
    }

    private function date($d): ?string
    {
        return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)) ? $d : null;
    }

    /* Purpose, priority, needed-by date and notes: all required. Returns [data, error]. */
    private function core(Request $request): array
    {
        $purpose = (string) $request->input('purpose', '');
        if (!in_array($purpose, TaskMeta::PURPOSES, true)) {
            return [null, 'Choose what the request is about.'];
        }
        $priority = (string) $request->input('priority', 'Normal');
        if (!in_array($priority, TaskMeta::PRIORITIES, true)) {
            return [null, 'Choose the priority.'];
        }
        $due = $this->date($request->input('due_date'));
        if (!$due) {
            return [null, 'Choose the date by which you need it.'];
        }
        $notes = trim((string) $request->input('notes', ''));
        if ($notes === '') {
            return [null, 'Notes are required. Write the details of your request.'];
        }
        return [['purpose' => $purpose, 'priority' => $priority, 'due_date' => $due, 'notes' => mb_substr($notes, 0, 1000), 'title' => $purpose], null];
    }

    public function index(Request $request)
    {
        $cid = $this->cid($request);
        $rows = DB::table('tasks')->where('customer_id', $cid)->whereIn('created_by', DB::table('users')->where('customer_id', $cid)->select('id'))
            ->select('tasks.*')->selectRaw("(select e.note from task_events e where e.task_id = tasks.id and e.action = 'done' order by e.id desc limit 1) as close_note")
            ->orderByRaw("status = 'done'")->orderByDesc('id')->limit(100)->get();
        return view('mytasks.index', ['rows' => $rows, 'today' => now()->toDateString()]);
    }

    public function store(Request $request)
    {
        $cid = $this->cid($request);
        [$d, $err] = $this->core($request);
        if ($err) {
            return back()->withInput()->withErrors(['form' => $err]);
        }
        $admin = TaskMeta::firstAdmin();
        if (!$admin) {
            return back()->withInput()->withErrors(['form' => 'Your request could not be sent right now. Please call us.']);
        }
        $id = DB::table('tasks')->insertGetId($d + ['customer_id' => $cid, 'user_id' => $admin, 'assigned_all' => 2, 'created_by' => $request->user()->id,
            'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $this->event($request, DB::table('tasks')->where('id', $id)->first(), 'added', $d['notes'], null, $d['due_date']);
        \App\Support\Audit::log('add', 'task', (string) $id, 'Customer request · ' . $d['purpose']);
        return redirect()->route('mytasks.index')->with('ok', 'Your request was sent to us. We will contact you soon.');
    }

    public function edit(Request $request, int $id)
    {
        $t = $this->mine($request, $id);
        abort_unless($t->status === 'open', 403, 'A finished request cannot be edited.');
        return view('mytasks.edit', ['t' => $t]);
    }

    public function update(Request $request, int $id)
    {
        $t = $this->mine($request, $id);
        abort_unless($t->status === 'open', 403, 'A finished request cannot be edited.');
        [$d, $err] = $this->core($request);
        if ($err) {
            return back()->withInput()->withErrors(['form' => $err]);
        }
        DB::table('tasks')->where('id', $id)->update($d + ['moved' => $t->moved + ($d['due_date'] !== $t->due_date ? 1 : 0), 'updated_at' => now()]);
        $this->event($request, DB::table('tasks')->where('id', $id)->first(), 'edited', null, $t->due_date, $d['due_date']);
        return redirect()->route('mytasks.index')->with('ok', 'Your request was updated.');
    }

    public function done(Request $request, int $id)
    {
        $t = $this->mine($request, $id);
        $note = trim((string) $request->input('note', ''));
        if ($note === '') {
            return back()->withErrors(['form' => 'Write a note before marking the request done.']);
        }
        DB::table('tasks')->where('id', $id)->update(['status' => 'done', 'done_at' => now(), 'updated_at' => now()]);
        $this->event($request, $t, 'done', $note);
        return back()->with('ok', 'Request marked done.');
    }
}
