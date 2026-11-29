@extends('layouts.app')
@section('title', 'Edit return ' . $r->no)
@section('content')
<div class="pg"><h2>Edit return {{ $r->no }}<small>{{ $r->cname }} · change condition, reason, note or quantity</small></h2><a class="ab" href="{{ route('return.show', $r->id) }}">Back</a></div>
@if ($errors->any())<div class="msg bad">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('return.update', $r->id) }}" autocomplete="off">
    @csrf
    @method('PUT')
    @if ($lines->count())
    <div class="cd"><h3>Items with a barcode</h3>
        <div class="tw"><table class="t">
            <thead><tr><th>Barcode</th><th>Item</th><th>Condition</th><th>Reason</th><th>Note</th><th>Now</th></tr></thead>
            <tbody>
            @foreach ($lines as $l)
                @php($c = old('items.' . $l->code . '.cond', $l->cond))
                <tr><td style="white-space:nowrap"><span class="bc">{{ $prefix . $l->code }}</span></td><td><b>{{ $l->model }}</b><br><small>{{ $l->config ?: '' }}</small></td>
                    <td><select class="ctl" style="min-width:130px" name="items[{{ $l->code }}][cond]"><option value="Good" @selected($c === 'Good')>Good</option><option value="Damaged" @selected($c === 'Damaged')>Damaged/Faulty</option></select></td>
                    <td><select class="ctl" style="min-width:170px" name="items[{{ $l->code }}][reason]">@foreach ($reasons as $rs)<option @selected(old('items.' . $l->code . '.reason', $l->reason) === $rs)>{{ $rs }}</option>@endforeach</select></td>
                    <td><input class="ctl" style="min-width:200px" name="items[{{ $l->code }}][note]" maxlength="255" value="{{ old('items.' . $l->code . '.note', $l->note) }}" placeholder="Required if Damaged/Faulty"></td>
                    <td>{!! \App\Support\Stock::pill($l->status) !!}</td></tr>
            @endforeach
            </tbody>
        </table></div>
        <p class="hint">Changing Good/Damaged moves the item between stock and repair. This works only while the item has not been rented, sold or repaired since it came back.</p>
    </div>
    @endif
    @if ($qlines->count())
    <div class="cd"><h3>Items without a barcode</h3>
        <div class="tw"><table class="t">
            <thead><tr><th>Item</th><th>Qty back</th><th>Condition</th><th>Reason</th><th>Note</th></tr></thead>
            <tbody>
            @foreach ($qlines as $q)
                @php($c = old('qitems.' . $q->id . '.cond', $q->cond))
                <tr><td><b>{{ $q->model }}</b><br><small>{{ $q->line_qty }} on the challan</small></td>
                    <td><input class="ctl" type="number" min="1" max="{{ $q->line_qty - ($q->qty_back - $q->qty) }}" name="qitems[{{ $q->id }}][qty]" value="{{ old('qitems.' . $q->id . '.qty', $q->qty) }}" style="width:90px"></td>
                    <td><select class="ctl" style="min-width:130px" name="qitems[{{ $q->id }}][cond]"><option value="Good" @selected($c === 'Good')>Good</option><option value="Damaged" @selected($c === 'Damaged')>Damaged/Faulty</option></select></td>
                    <td><select class="ctl" style="min-width:170px" name="qitems[{{ $q->id }}][reason]">@foreach ($reasons as $rs)<option @selected(old('qitems.' . $q->id . '.reason', $q->reason) === $rs)>{{ $rs }}</option>@endforeach</select></td>
                    <td><input class="ctl" style="min-width:200px" name="qitems[{{ $q->id }}][note]" maxlength="255" value="{{ old('qitems.' . $q->id . '.note', $q->note) }}" placeholder="Required if Damaged/Faulty"></td></tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
    @endif
    <div class="cd"><label class="f"><span>Notes</span><textarea name="notes" rows="2" maxlength="500">{{ old('notes', $r->notes) }}</textarea></label></div>
    <div class="rowx" style="margin-top:12px"><button class="ab solid">Save changes</button><a class="ab" href="{{ route('return.show', $r->id) }}">Cancel</a></div>
</form>
@endsection
