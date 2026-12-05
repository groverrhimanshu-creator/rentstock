<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/* Fixed lists and visibility rules of the Task Manager. */
class TaskMeta
{
    public const PURPOSES = ['Technical Issue', 'Replacement', 'Return', 'Issue or assign new assets'];
    public const INTERNAL_PURPOSES = ['Repair', 'Purchase', 'Other'];
    public const PRIORITIES = ['Low', 'Normal', 'High', 'Urgent'];

    /* Adds "tasks this staff login has to do": given to him, or to everybody (1 = all staff, 2 = all admins). $a is the table alias. */
    public static function visible($q, $user, string $a = '')
    {
        $p = $a !== '' ? $a . '.' : '';
        return $q->where(function ($w) use ($p, $user) {
            $w->where($p . 'user_id', $user->id)->orWhere($p . 'assigned_all', 1);
            if ($user->role === 'admin') {
                $w->orWhere($p . 'assigned_all', 2);
            }
        });
    }

    /* True when the task was given to everybody this login belongs to. */
    public static function shared($t, $user): bool
    {
        $all = (int) ($t->assigned_all ?? 0);
        return in_array($user->role, ['admin', 'subadmin'], true) && ($all === 1 || ($all === 2 && $user->role === 'admin'));
    }

    /* The task number shown everywhere: T-0007 */
    public static function no($id): string
    {
        return 'T-' . str_pad((string) (int) $id, 4, '0', STR_PAD_LEFT);
    }

    public static function priorityPill(string $p): string
    {
        return ['Urgent' => 'bad', 'High' => 'warn', 'Normal' => 'info', 'Low' => 'info'][$p] ?? 'info';
    }

    /* The first active Admin: tasks made by a customer go to him. */
    public static function firstAdmin(): ?int
    {
        $id = DB::table('users')->where('role', 'admin')->where('active', 1)->orderBy('id')->value('id');
        return $id ? (int) $id : null;
    }
}
