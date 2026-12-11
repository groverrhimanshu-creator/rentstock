<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/*
 * Unpaid invoices (sale invoices and rental invoices) and the e-mail reminders for them.
 * An invoice is due 15 days after its date. From the due date a reminder goes out, then again every N days until it is paid.
 */
class Dues
{
    public const DUE_DAYS = 15;
    public const EVERY = [3, 5, 7, 10, 15];

    public static function setting(string $name, string $default = ''): string
    {
        $v = DB::table('settings')->where('name', $name)->value('value');
        return $v === null ? $default : (string) $v;
    }

    public static function remindOn(): bool
    {
        return self::setting('remind_on', '1') === '1';
    }

    public static function remindEvery(): int
    {
        $n = (int) self::setting('remind_every', '5');
        return in_array($n, self::EVERY, true) ? $n : 5;
    }

    public static function save(bool $on, int $every): void
    {
        $every = in_array($every, self::EVERY, true) ? $every : 5;
        foreach (['remind_on' => $on ? '1' : '0', 'remind_every' => (string) $every] as $k => $v) {
            DB::statement('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$k, $v]);
        }
    }

    /*
     * All unpaid invoices, oldest due date first. $customerId limits it to one customer.
     * Each row (object): kind (sale | rental), id, key, no, customer_id, customer, email, contact, total, paid, bal, doc_date, due, late, last, next.
     */
    public static function all(?int $customerId = null): array
    {
        $out = [];
        foreach (['sale' => 'sales', 'rental' => 'rentals'] as $kind => $table) {
            $q = DB::table($table . ' as d')->join('customers as c', 'c.id', '=', 'd.customer_id')
                ->whereRaw('d.total - d.paid > 0.5')
                ->select('d.id', 'd.no', 'd.customer_id', 'd.total', 'd.paid', 'd.created_at', 'c.name as customer', 'c.email', 'c.contact');
            if ($kind === 'rental') {
                $q->where('d.kind', 'invoice');
            }
            if ($customerId !== null) {
                $q->where('d.customer_id', $customerId);
            }
            foreach ($q->get() as $r) {
                $r->kind = $kind;
                $out[] = $r;
            }
        }
        $last = [];
        foreach (DB::table('reminders')->selectRaw('doc_kind, doc_id, max(created_at) as last_at')->groupBy('doc_kind', 'doc_id')->get() as $l) {
            $last[$l->doc_kind . '|' . $l->doc_id] = $l->last_at;
        }
        $todayNo = RentMath::dayNo(date('Y-m-d'));
        $every = self::remindEvery();
        foreach ($out as $r) {
            $r->key = $r->kind . '|' . $r->id;
            $r->bal = Tax::r2((float) $r->total - (float) $r->paid);
            $r->doc_date = substr((string) $r->created_at, 0, 10);
            $dueNo = RentMath::dayNo($r->doc_date) + self::DUE_DAYS;
            $r->due = gmdate('Y-m-d', $dueNo * 86400);
            $r->late = $todayNo - $dueNo;
            $r->last = isset($last[$r->key]) ? (string) $last[$r->key] : null;
            $nextNo = $r->last ? RentMath::dayNo($r->last) + $every : $dueNo;
            $r->next = gmdate('Y-m-d', max($nextNo, $todayNo) * 86400);
        }
        usort($out, fn ($a, $b) => strcmp($a->due, $b->due) ?: strcmp($a->key, $b->key));
        return $out;
    }

    public static function find(string $kind, int $id): ?object
    {
        foreach (self::all() as $r) {
            if ($r->kind === $kind && (int) $r->id === $id) {
                return $r;
            }
        }
        return null;
    }

    /* The invoice row (sales or rentals invoice) or null. */
    private static function doc(string $kind, int $id): ?object
    {
        $table = $kind === 'rental' ? 'rentals' : 'sales';
        $q = DB::table($table)->where('id', $id);
        if ($kind === 'rental') {
            $q->where('kind', 'invoice');
        }
        return $q->lockForUpdate()->first(['id', 'no', 'total', 'paid', 'customer_id']);
    }

    /* Money received against one invoice: part or all of the balance. Returns the invoice number. */
    public static function receive(string $kind, int $id, float $amount, string $date, string $mode, string $note, ?int $userId): string
    {
        return DB::transaction(function () use ($kind, $id, $amount, $date, $mode, $note, $userId) {
            $d = self::doc($kind, $id);
            if (!$d) {
                throw new RuntimeException('That invoice was not found.');
            }
            $amount = round($amount, 2);
            $bal = Tax::r2((float) $d->total - (float) $d->paid);
            if ($amount <= 0) {
                throw new RuntimeException('Enter the amount received.');
            }
            if ($amount > $bal + 0.004) {
                throw new RuntimeException('Only INR ' . Tax::money($bal) . ' is left to pay on ' . $d->no . ', so INR ' . Tax::money($amount) . ' is too much.');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
                $date = date('Y-m-d');
            }
            $mode = in_array($mode, ['Cash', 'Cheque/Online', 'Credit'], true) ? $mode : 'Cash';
            DB::table('invoice_payments')->insert(['doc_kind' => $kind, 'doc_id' => $id, 'doc_no' => $d->no, 'customer_id' => $d->customer_id, 'amount' => $amount,
                'paid_on' => $date, 'mode' => $mode, 'note' => mb_substr(trim($note), 0, 255), 'user_id' => $userId, 'created_at' => now()]);
            DB::table($kind === 'rental' ? 'rentals' : 'sales')->where('id', $id)->update(['paid' => Tax::r2((float) $d->paid + $amount)]);
            Audit::log('payment', $kind === 'rental' ? 'rental invoice' : 'sale invoice', $d->no, 'Received INR ' . Tax::money($amount) . ' by ' . $mode . ' · balance now ' . Tax::money($bal - $amount));
            return $d->no;
        });
    }

    /* Marks an invoice as fully paid: the whole balance is received today. */
    public static function markPaid(string $kind, int $id, ?int $userId = null): string
    {
        $d = DB::table($kind === 'rental' ? 'rentals' : 'sales')->where('id', $id)->first(['total', 'paid']);
        if (!$d) {
            throw new RuntimeException('That invoice was not found.');
        }
        $bal = Tax::r2((float) $d->total - (float) $d->paid);
        if ($bal <= 0) {
            throw new RuntimeException('That invoice is already paid.');
        }
        return self::receive($kind, $id, $bal, date('Y-m-d'), 'Cash', 'Marked as fully paid', $userId);
    }

    /* Takes one received payment back (wrong entry). */
    public static function undo(int $paymentId): string
    {
        return DB::transaction(function () use ($paymentId) {
            $p = DB::table('invoice_payments')->where('id', $paymentId)->lockForUpdate()->first();
            if (!$p) {
                throw new RuntimeException('That payment was not found.');
            }
            $table = $p->doc_kind === 'rental' ? 'rentals' : 'sales';
            $paid = (float) DB::table($table)->where('id', $p->doc_id)->value('paid');
            DB::table($table)->where('id', $p->doc_id)->update(['paid' => max(0, Tax::r2($paid - (float) $p->amount))]);
            DB::table('invoice_payments')->where('id', $paymentId)->delete();
            Audit::log('delete', 'invoice payment', $p->doc_no, 'INR ' . Tax::money($p->amount) . ' of ' . $p->paid_on . ' removed');
            return $p->doc_no;
        });
    }

    /* The payments received for each invoice: ["sale|12" => [rows]]. */
    public static function history(array $keys): array
    {
        $out = [];
        if (!$keys || !\Illuminate\Support\Facades\Schema::hasTable('invoice_payments')) {
            return $out;
        }
        foreach (DB::table('invoice_payments')->orderBy('paid_on')->orderBy('id')->get() as $p) {
            $k = $p->doc_kind . '|' . $p->doc_id;
            if (in_array($k, $keys, true)) {
                $out[$k][] = $p;
            }
        }
        return $out;
    }

    /* Sends one reminder e-mail and writes it in the log. Throws with a plain message when it cannot be sent. */
    public static function send(object $x): void
    {
        $email = trim((string) $x->email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException($x->customer . ' has no valid e-mail address. Add it under Masters, Customer.');
        }
        $company = (string) DB::table('company_profile')->where('id', 1)->value('name');
        $late = $x->late > 0;
        $contact = trim((string) $x->contact) !== '' ? $x->contact : $x->customer;
        $dateText = date('d/m/Y', strtotime($x->doc_date));
        $dueText = date('d/m/Y', strtotime($x->due));
        $body = 'Dear ' . $contact . ",\n\nThis is a friendly reminder that invoice " . $x->no . ' dated ' . $dateText . ' has a balance of INR ' . Tax::money($x->bal) . ' '
            . ($late ? 'which was due on ' . $dueText . ' (' . $x->late . ' days ago)' : 'due on ' . $dueText)
            . ".\n\nPlease arrange the payment at the earliest. You can view your invoices and challans by signing in to your customer account.\n\nRegards,\n" . $company;
        $subject = 'Payment reminder: invoice ' . $x->no;
        try {
            Mail::raw($body, function ($m) use ($email, $subject) {
                $m->to($email)->subject($subject);
            });
        } catch (\Throwable $e) {
            throw new RuntimeException('The e-mail could not be sent (' . $e->getMessage() . '). Check the mail settings in the .env file.');
        }
        DB::table('reminders')->insert([
            'doc_kind' => $x->kind, 'doc_id' => $x->id, 'doc_no' => $x->no, 'customer_id' => $x->customer_id,
            'to_email' => $email, 'subject' => $subject, 'body' => $body, 'created_at' => now(),
        ]);
    }

    /* Sends every reminder that is due today (used by the daily schedule). Returns [sent, failed messages]. */
    public static function sendDue(): array
    {
        $sent = 0;
        $failed = [];
        if (!self::remindOn()) {
            return [0, []];
        }
        $today = date('Y-m-d');
        foreach (self::all() as $x) {
            if ($x->next > $today) {
                continue;
            }
            try {
                self::send($x);
                $sent++;
            } catch (RuntimeException $e) {
                $failed[] = $x->no . ': ' . $e->getMessage();
            }
        }
        return [$sent, $failed];
    }
}
